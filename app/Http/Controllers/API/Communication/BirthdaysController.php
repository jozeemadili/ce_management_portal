<?php

namespace App\Http\Controllers\API\Communication;

use App\Http\Controllers\Concerns\ScopesChurches;
use App\Http\Controllers\Controller;
use App\Models\AppSetting;
use App\Models\Member;
use App\Services\Birthdays;
use App\Services\ChurchScope;
use App\Services\SmsAudience;
use App\Services\SmsBroadcaster;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/** Communication > Birthdays: who has a birthday, and birthday SMS. */
class BirthdaysController extends Controller
{
    use ScopesChurches;

    public const RANGES = ['today' => 'Today', 'tomorrow' => 'Tomorrow', 'week' => 'Next 7 days', 'month' => 'This month', 'pick' => 'Choose a month'];

    private function scope(): ?array
    {
        return Auth::user()->role === 'ADMIN' ? null : app(ChurchScope::class)->ids();
    }

    public function index(Request $request, Birthdays $birthdays)
    {
        $churches = $this->visibleChurches();
        $range = array_key_exists($request->get('range'), self::RANGES) ? $request->get('range') : 'today';
        $month = min(12, max(1, (int) $request->get('month', now()->month)));
        [$from, $to] = match ($range) {
            'tomorrow' => [now()->addDay(), now()->addDay()],
            'week' => [now(), now()->addDays(6)],
            'month' => [now()->startOfMonth(), now()->endOfMonth()],
            'pick' => [Carbon::create(now()->year, $month, 1), Carbon::create(now()->year, $month, 1)->endOfMonth()],
            default => [now(), now()],
        };

        $churchIds = $this->scope();
        $selected = $request->filled('church') ? $churches->firstWhere('id', (int) $request->church) : null;
        if ($selected) {
            $churchIds = [$selected->id];
        }

        $rows = $birthdays->between($from, $to, $churchIds);
        $scopeQuery = Member::where('is_training', false)->whereIn('member_type', ['member', 'new_soul'])
            ->when($churchIds !== null, fn ($q) => $q->whereIn('church_id', $churchIds));

        return view('portal.communication.birthdays', [
            'churches' => $churches,
            'selected' => $selected,
            'range' => $range,
            'month' => $month,
            'ranges' => self::RANGES,
            'from' => $from,
            'to' => $to,
            'rows' => $rows,
            'textedToday' => Birthdays::textedOn(now(), $rows->pluck('member.id')->all()),
            'missing' => (clone $scopeQuery)->whereNull('date_of_birth')->count(),
            'total' => (clone $scopeQuery)->count(),
            'settings' => Birthdays::settings(),
            'canSetAuto' => Auth::user()->role === 'ADMIN',
            'placeholders' => SmsAudience::PLACEHOLDERS,
        ]);
    }

    /** Birthday SMS to the people ticked on the page. */
    public function send(Request $request, SmsBroadcaster $broadcaster)
    {
        $data = $request->validate([
            'member_ids' => 'required|array|min:1',
            'member_ids.*' => 'integer',
            'message' => 'required|string|max:612',
        ], ['member_ids.required' => 'Tick at least one person.']);

        $scope = $this->scope();
        $members = Member::whereIn('id', $data['member_ids'])->where('is_training', false)
            ->when($scope !== null, fn ($q) => $q->whereIn('church_id', $scope ?: [0]))
            ->orderBy('first_name')->get();
        $people = Birthdays::people($members);
        if ($people->isEmpty()) {
            return back()->withErrors(['member_ids' => 'None of them has a valid phone number.']);
        }

        $churchIds = $members->pluck('church_id')->unique();
        $broadcast = $broadcaster->create(Auth::id(), $churchIds->count() === 1 ? (int) $churchIds->first() : null, [
            'kind' => 'birthday',
            'label' => 'Birthday SMS - ' . now()->format('d M Y') . ' (' . $people->count() . ' ' . ($people->count() === 1 ? 'person' : 'people') . ')',
        ], trim($data['message']), $people);

        return redirect()->route('general-sms.show', $broadcast)->with('success', 'Birthday SMS is being sent to ' . $people->count() . ' ' . ($people->count() === 1 ? 'person' : 'people') . '.');
    }

    /** Automatic birthday SMS every morning (super admin: it covers every church). */
    public function settings(Request $request)
    {
        abort_unless(Auth::user()->role === 'ADMIN', 403, 'Only the super admin can change the automatic birthday SMS.');
        $data = $request->validate([
            'auto' => 'nullable|boolean',
            'time' => ['required', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/'],
            'message' => 'required|string|max:612',
        ]);
        $current = Birthdays::settings();
        AppSetting::put(Birthdays::SETTING, [
            'auto' => (bool) ($data['auto'] ?? false),
            'time' => $data['time'],
            'message' => trim($data['message']),
            'last_sent' => $current['last_sent'] ?? null,
        ], Auth::id());

        return back()->with('success', ($data['auto'] ?? false)
            ? 'Automatic birthday SMS is ON: every day at ' . $data['time'] . ' to everyone with a birthday that day.'
            : 'Automatic birthday SMS is OFF. Birthday SMS are sent only from this page.');
    }
}
