<?php

namespace App\Http\Controllers\API\Communication;

use App\Http\Controllers\Concerns\ScopesChurches;
use App\Http\Controllers\Controller;
use App\Models\CellGroup;
use App\Models\Department;
use App\Models\SmsBroadcast;
use App\Services\ChurchScope;
use App\Services\SmsAudience;
use App\Services\SmsBroadcaster;
use App\Services\SmsService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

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
        $broadcast = app(SmsBroadcaster::class)->create(Auth::id(), $churchId, $f + ['label' => $audience->label($f, $scope)], $message, $people);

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
        $n = app(SmsBroadcaster::class)->checkDelivery($broadcast);

        return back()->with('success', $n ? "Delivery status checked for {$n} " . ($n === 1 ? 'message' : 'messages') . '.' : 'Nothing to check yet: Beem reports delivery from about 5 minutes after sending.');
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
