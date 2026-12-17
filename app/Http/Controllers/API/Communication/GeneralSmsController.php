<?php

namespace App\Http\Controllers\API\Communication;

use App\Http\Controllers\Concerns\ScopesChurches;
use App\Http\Controllers\Controller;
use App\Models\CellGroup;
use App\Models\Department;
use App\Models\ProgramAuditLog;
use App\Models\SmsBroadcast;
use App\Models\SmsBroadcastRecipient;
use App\Services\ChurchScope;
use App\Services\SmsAudience;
use App\Services\SmsService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Communication > General SMS: one message (optionally with each person's
 * name) to churches, a zone, cells or departments - or N people picked at
 * random among them. Preview the list and the texts first; afterwards see
 * every recipient with the delivery status from Beem.
 */
class GeneralSmsController extends Controller
{
    use ScopesChurches;

    /** Church ids the user may message (null = every church, super admin). */
    private function scope(): ?array
    {
        return Auth::user()->role === 'ADMIN' ? null : app(ChurchScope::class)->ids();
    }

    public function index(SmsService $sms)
    {
        $churches = $this->visibleChurches()->load('church_designation');
        $churchIds = $churches->pluck('id');

        return view('portal.communication.general-sms', [
            'churches' => $churches,
            'cells' => CellGroup::with('church:id,name')->whereIn('church_id', $churchIds)->orderBy('name')->get(['id', 'name', 'church_id']),
            'departments' => Department::with('church:id,name')->whereIn('church_id', $churchIds)->orderBy('name')->get(['id', 'name', 'church_id']),
            'targets' => SmsAudience::TARGETS,
            'peopleOptions' => SmsAudience::PEOPLE,
            'placeholders' => SmsAudience::PLACEHOLDERS,
            'history' => $this->visibleBroadcasts()->with('sender')->latest()->limit(30)->get(),
            'balance' => $sms->balance(),
        ]);
    }

    /**
     * Who will get it and what each person reads (JSON for the form). With
     * "random", the picked people come back as member_ids so exactly they
     * are texted when the sender confirms.
     */
    public function preview(Request $request, SmsAudience $audience)
    {
        $f = SmsAudience::normalise($request->all());
        try {
            $people = $audience->recipients($f, $this->scope());
        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json(['count' => 0, 'error' => collect($e->errors())->flatten()->first()]);
        }
        $message = trim((string) $request->message);
        $rows = $people->map(fn ($p) => ['name' => $p['name'], 'phone' => $p['phone'], 'message' => SmsAudience::render($message, $p)]);
        $credits = $message === '' ? 0 : $rows->sum(fn ($r) => SmsAudience::parts($r['message']));

        return response()->json([
            'count' => $people->count(),
            'label' => $audience->label($f, $this->scope()),
            'credits' => $credits,
            'rows' => $rows->take(1000)->values(),
            'more' => max(0, $people->count() - 1000),
            'member_ids' => $f['random'] ? $people->pluck('member_id')->values() : null,
        ]);
    }

    public function store(Request $request, SmsAudience $audience)
    {
        $request->validate([
            'target' => 'required|in:' . implode(',', array_keys(SmsAudience::TARGETS)),
            'people' => 'required|in:' . implode(',', array_keys(SmsAudience::PEOPLE)),
            'random' => 'nullable|integer|min:1|max:100000',
            'member_ids' => 'nullable|string',
            'message' => 'required|string|max:612',
        ]);
        $f = SmsAudience::normalise($request->all());
        $scope = $this->scope();
        // Random: text exactly the people shown in the preview (still checked
        // against the chosen group and the sender's churches).
        $only = $f['random'] && $request->filled('member_ids')
            ? array_map('intval', explode(',', $request->member_ids)) : null;
        $people = $audience->recipients($f, $scope, $only);
        if ($people->isEmpty()) {
            return back()->withInput()->withErrors(['target' => 'Nobody in this group has a valid phone number.']);
        }

        $message = trim($request->message);
        $churchId = $f['target'] === 'churches' && count($f['church_ids']) === 1 ? $f['church_ids'][0] : null;
        $broadcast = SmsBroadcast::create([
            'user_id' => Auth::id(),
            'church_id' => $churchId,
            'audience' => $f + ['label' => $audience->label($f, $scope)],
            'message' => $message,
            'recipients' => $people->count(),
            'status' => 'sending',
        ]);
        foreach ($people->chunk(500) as $chunk) {
            SmsBroadcastRecipient::insert($chunk->map(fn ($p) => [
                'sms_broadcast_id' => $broadcast->id,
                'member_id' => $p['member_id'],
                'name' => $p['name'],
                'phone' => $p['phone'],
                'message' => SmsAudience::render($message, $p),
                'status' => 'queued',
                'created_at' => now(),
                'updated_at' => now(),
            ])->values()->all());
        }
        ProgramAuditLog::record('sms.general_sent', $broadcast, null, ['recipients' => $people->count(), 'label' => $broadcast->audience['label']]);

        // Send after the page has answered, so big groups don't time out.
        $id = $broadcast->id;
        dispatch(fn () => self::deliver($id))->afterResponse();

        return redirect()->route('general-sms.show', $broadcast)->with('success', 'Your SMS is being sent to ' . $people->count()
            . ' ' . ($people->count() === 1 ? 'person' : 'people') . '. Delivery is checked automatically from about 5 minutes after sending.');
    }

    /** Every recipient of one SMS: name, number, the text they got, status. */
    public function show(Request $request, SmsBroadcast $broadcast)
    {
        abort_unless($this->canSee($broadcast), 403);
        $status = $request->get('status');
        $people = $broadcast->people()
            ->when($status, fn ($q) => $q->where('status', $status))
            ->when($request->filled('q'), fn ($q) => $q->where(fn ($q) => $q->where('name', 'like', '%' . $request->q . '%')->orWhere('phone', 'like', '%' . ltrim(preg_replace('/\D/', '', $request->q), '0') . '%')))
            ->orderBy('name')->paginate(50)->withQueryString();

        return view('portal.communication.general-sms-show', [
            'broadcast' => $broadcast->load('sender'),
            'people' => $people,
            'counts' => $broadcast->people()->selectRaw('status, COUNT(*) as n')->groupBy('status')->pluck('n', 'status'),
            'status' => $status,
        ]);
    }

    /** "Check delivery now". */
    public function check(SmsBroadcast $broadcast)
    {
        abort_unless($this->canSee($broadcast), 403);
        $n = self::checkDelivery($broadcast);

        return back()->with('success', $n ? "Delivery status checked for {$n} " . ($n === 1 ? 'message' : 'messages') . '.' : 'Nothing to check yet: Beem reports delivery from about 5 minutes after sending.');
    }

    /** Sends the queued messages of a broadcast (people with the same text go together). */
    public static function deliver(int $id): void
    {
        $broadcast = SmsBroadcast::find($id);
        if (!$broadcast) {
            return;
        }
        $sms = app(SmsService::class);
        $errors = [];
        try {
            $broadcast->people()->where('status', 'queued')->get()
                ->groupBy('message')
                ->each(function ($group, $message) use ($sms, &$errors) {
                    foreach ($group->chunk(100) as $chunk) {
                        $result = $sms->send($chunk->pluck('phone')->all(), $message);
                        $ok = $result['sent'] > 0;
                        if (!$ok) {
                            $errors[] = $result['message'];
                        }
                        SmsBroadcastRecipient::whereIn('id', $chunk->pluck('id'))->update([
                            'status' => $ok ? 'sent' : 'failed',
                            'request_id' => $result['request_ids'][0] ?? null,
                            'error' => $ok ? null : mb_substr($result['message'], 0, 250),
                            'updated_at' => now(),
                        ]);
                    }
                });
        } catch (Throwable $e) {
            Log::channel('sms')->error('General SMS failed', ['broadcast' => $id, 'error' => $e->getMessage()]);
            $broadcast->people()->where('status', 'queued')->update(['status' => 'failed', 'error' => 'Could not send.']);
            $errors[] = 'Could not send: ' . mb_substr($e->getMessage(), 0, 150);
        }
        self::recount($broadcast, $errors ? implode('; ', array_unique($errors)) : null);
    }

    /**
     * Asks Beem for the delivery status of messages sent 5+ minutes ago that
     * are not final yet. Returns how many were checked.
     */
    public static function checkDelivery(SmsBroadcast $broadcast, int $limit = 300): int
    {
        $sms = app(SmsService::class);
        $people = $broadcast->people()
            ->whereIn('status', ['sent', 'pending'])->whereNotNull('request_id')
            ->where('updated_at', '<=', now()->subMinutes(5))
            ->orderByRaw('checked_at IS NOT NULL')->orderBy('checked_at')
            ->limit($limit)->get();
        foreach ($people as $p) {
            $status = $sms->deliveryStatus($p->phone, $p->request_id);
            $p->forceFill([
                'status' => $status ? strtolower($status) : $p->status,
                'checked_at' => now(),
            ])->save();
        }
        self::recount($broadcast);

        return $people->count();
    }

    private static function recount(SmsBroadcast $broadcast, ?string $result = null): void
    {
        $c = $broadcast->people()->selectRaw('status, COUNT(*) as n')->groupBy('status')->pluck('n', 'status');
        $sent = (int) (($c['sent'] ?? 0) + ($c['pending'] ?? 0) + ($c['delivered'] ?? 0) + ($c['undelivered'] ?? 0));
        $failed = (int) (($c['failed'] ?? 0) + ($c['undelivered'] ?? 0));
        $queued = (int) ($c['queued'] ?? 0);
        $broadcast->update(array_filter([
            'sent' => $sent,
            'delivered' => (int) ($c['delivered'] ?? 0),
            'failed' => $failed,
            'status' => $queued ? 'sending' : ($sent === 0 ? 'failed' : (($c['failed'] ?? 0) ? 'partial' : 'sent')),
            'result' => $result ? mb_substr($result, 0, 250) : null,
        ], fn ($v) => $v !== null));
    }

    private function visibleBroadcasts()
    {
        $scope = $this->scope();

        return SmsBroadcast::query()
            ->when($scope !== null, fn ($q) => $q->where(fn ($q) => $q->where('user_id', Auth::id())->orWhereIn('church_id', $scope)));
    }

    private function canSee(SmsBroadcast $broadcast): bool
    {
        return $this->visibleBroadcasts()->whereKey($broadcast->id)->exists();
    }
}
