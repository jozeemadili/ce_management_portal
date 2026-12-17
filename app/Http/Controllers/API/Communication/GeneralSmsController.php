<?php

namespace App\Http\Controllers\API\Communication;

use App\Http\Controllers\Concerns\ScopesChurches;
use App\Http\Controllers\Controller;
use App\Models\CellGroup;
use App\Models\Department;
use App\Models\ProgramAuditLog;
use App\Models\SmsBroadcast;
use App\Services\ChurchScope;
use App\Services\SmsAudience;
use App\Services\SmsService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Communication > General SMS: one message to a group of members. */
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
        $scope = $this->scope();
        $churches = $this->visibleChurches();
        $churchIds = $churches->pluck('id');

        $history = SmsBroadcast::with(['sender', 'church'])
            ->when($scope !== null, fn ($q) => $q->where(fn ($q) => $q->where('user_id', Auth::id())->orWhereIn('church_id', $scope)))
            ->latest()->limit(30)->get();

        return view('portal.communication.general-sms', [
            'churches' => $churches,
            'cells' => CellGroup::whereIn('church_id', $churchIds)->orderBy('name')->get(['id', 'name', 'church_id']),
            'departments' => Department::whereIn('church_id', $churchIds)->orderBy('name')->get(['id', 'name', 'church_id']),
            'groups' => SmsAudience::GROUPS,
            'history' => $history,
            'balance' => $sms->balance(),
        ]);
    }

    /** How many people the chosen group reaches (for the form, as you choose). */
    public function count(Request $request, SmsAudience $audience)
    {
        try {
            $n = count($audience->phones($this->filters($request), $this->scope()));
        } catch (\Illuminate\Validation\ValidationException $e) {
            $n = 0;
        }

        return response()->json(['count' => $n]);
    }

    public function store(Request $request, SmsAudience $audience)
    {
        $request->validate([
            'church' => 'nullable|integer',
            'group' => 'required|in:' . implode(',', array_keys(SmsAudience::GROUPS)),
            'cell_id' => 'nullable|integer',
            'department_id' => 'nullable|integer',
            'message' => 'required|string|max:612',
        ]);
        $filters = $this->filters($request);
        $scope = $this->scope();
        $phones = $audience->phones($filters, $scope);
        if (!$phones) {
            return back()->withInput()->withErrors(['group' => 'Nobody in this group has a valid phone number.']);
        }

        $church = $filters['church'] ? \App\Models\Church::find($filters['church']) : null;
        $message = trim($request->message);
        $broadcast = SmsBroadcast::create([
            'user_id' => Auth::id(),
            'church_id' => $church?->id,
            'audience' => $filters + ['label' => $audience->label($filters, $church?->name)],
            'message' => $message,
            'recipients' => count($phones),
            'status' => 'sending',
        ]);
        ProgramAuditLog::record('sms.general_sent', $broadcast, null, ['recipients' => count($phones), 'label' => $broadcast->audience['label']]);

        // Send after the page has answered, so big groups don't time out.
        $id = $broadcast->id;
        dispatch(function () use ($id, $phones, $message) {
            self::deliver($id, $phones, $message);
        })->afterResponse();

        return redirect()->route('general-sms.index')->with('success', 'Your SMS is being sent to ' . count($phones)
            . ' ' . (count($phones) === 1 ? 'person' : 'people') . '. The result appears in the list below in a minute or two.');
    }

    public static function deliver(int $id, array $phones, string $message): void
    {
        $broadcast = SmsBroadcast::find($id);
        try {
            $result = app(SmsService::class)->send($phones, $message);
            $sent = (int) $result['sent'];
            $broadcast->update([
                'sent' => $sent,
                'failed' => max(0, count($phones) - $sent),
                'status' => $sent === 0 ? 'failed' : ($sent < count($phones) ? 'partial' : 'sent'),
                'result' => mb_substr($result['message'], 0, 250),
            ]);
        } catch (Throwable $e) {
            Log::channel('sms')->error('General SMS failed', ['broadcast' => $id, 'error' => $e->getMessage()]);
            $broadcast?->update(['status' => 'failed', 'failed' => count($phones), 'result' => 'Could not send: ' . mb_substr($e->getMessage(), 0, 200)]);
        }
    }

    private function filters(Request $request): array
    {
        return [
            'church' => $request->filled('church') ? (int) $request->church : null,
            'group' => $request->input('group', 'all'),
            'cell_id' => $request->filled('cell_id') ? (int) $request->cell_id : null,
            'department_id' => $request->filled('department_id') ? (int) $request->department_id : null,
        ];
    }
}
