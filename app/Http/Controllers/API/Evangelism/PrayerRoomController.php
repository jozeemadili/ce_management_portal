<?php

namespace App\Http\Controllers\API\Evangelism;

use App\Http\Controllers\Concerns\ScopesChurches;
use App\Http\Controllers\Controller;
use App\Models\Member;
use App\Models\PrayerRequest;
use App\Services\PrayerRoom;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Evangelism > Prayer Room. Souls are put here (from Follow-up or here) with
 * a prayer need; intercessors mark "prayed" with notes, and mark the need
 * answered or close it. Church scope applies.
 */
class PrayerRoomController extends Controller
{
    use ScopesChurches;

    public function __construct(private PrayerRoom $room)
    {
    }

    public function index(Request $request)
    {
        $churches = $this->visibleChurches();
        $status = array_key_exists($request->get('status'), PrayerRequest::STATUSES) ? $request->get('status') : 'open';

        $base = PrayerRequest::whereIn('church_id', $churches->pluck('id'))
            ->when($request->filled('church'), fn ($q) => $q->where('church_id', (int) $request->church));
        $counts = (clone $base)->selectRaw('status, COUNT(*) AS n')->groupBy('status')->pluck('n', 'status');

        $prayers = (clone $base)->where('status', $status)
            ->with(['member:id,first_name,last_name,phone,location,member_type,church_id', 'church:id,name', 'requester:id,first_name,last_name', 'logs' => fn ($q) => $q->with('user:id,first_name,last_name')->limit(30)])
            ->when($request->filled('q'), function ($q) use ($request) {
                $like = '%' . mb_strtolower($request->q) . '%';
                $q->where(fn ($w) => $w->whereRaw('LOWER(need) LIKE ?', [$like])
                    ->orWhereHas('member', fn ($m) => $m->whereRaw('LOWER(first_name) LIKE ?', [$like])->orWhereRaw('LOWER(last_name) LIKE ?', [$like])));
            })
            // Least prayed-for first, so nobody is forgotten.
            ->orderByRaw('CASE WHEN last_prayed_at IS NULL THEN 0 ELSE 1 END')->orderBy('last_prayed_at')->orderByDesc('id')
            ->paginate(20)->withQueryString();

        $prayedToday = \App\Models\PrayerLog::whereIn('prayer_request_id', $prayers->pluck('id'))
            ->where('kind', 'prayed')->where('user_id', Auth::id())->whereDate('created_at', today())
            ->pluck('prayer_request_id')->all();

        return view('portal.evangelism.prayer-room', compact('prayers', 'churches', 'status', 'counts', 'prayedToday'));
    }

    /** Souls to pick from (new souls and members of my churches). */
    public function candidates(Request $request)
    {
        $q = trim((string) $request->get('q'));
        if (mb_strlen($q) < 2) {
            return response()->json(['results' => []]);
        }
        $like = '%' . mb_strtolower($q) . '%';
        $digits = preg_replace('/\D/', '', $q);
        $people = Member::with('church:id,name')
            ->whereIn('church_id', $this->visibleChurches()->pluck('id'))
            ->where('is_training', false)->whereNull('removed_at')
            ->where(function ($w) use ($like, $digits) {
                $w->whereRaw('LOWER(first_name) LIKE ?', [$like])->orWhereRaw('LOWER(last_name) LIKE ?', [$like])
                    ->orWhereRaw("LOWER(CONCAT(first_name, ' ', COALESCE(last_name, ''))) LIKE ?", [$like]);
                if (strlen($digits) >= 3) {
                    $w->orWhere('phone', 'like', '%' . $digits . '%');
                }
            })
            ->orderBy('first_name')->limit(30)->get();

        return response()->json(['results' => $people->map(fn ($m) => [
            'id' => $m->id,
            'text' => trim($m->first_name . ' ' . $m->last_name) . ($m->phone ? ' - ' . $m->phone : '') . ' - ' . optional($m->church)->name . ($m->member_type === 'new_soul' ? ' (new soul)' : ''),
        ])]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'member_id' => 'required|integer|exists:members,id',
            'need' => 'required|string|max:1000',
        ], ['need.required' => 'Write what to pray for.']);
        $member = Member::findOrFail($data['member_id']);
        abort_unless($this->visibleChurches()->contains('id', $member->church_id), 403, 'This person is not at one of your churches.');

        $this->room->add($member, trim($data['need']), Auth::id());

        return back()->with('success', trim($member->first_name . ' ' . $member->last_name) . ' is in the Prayer Room.');
    }

    public function prayed(Request $request, PrayerRequest $prayer)
    {
        $this->assertMine($prayer);
        $data = $request->validate(['note' => 'nullable|string|max:1000']);
        abort_unless($prayer->status === 'open', 422, 'This prayer is no longer open.');
        $this->room->prayed($prayer, isset($data['note']) ? trim($data['note']) : null, Auth::id());

        return back()->with('success', 'Thank you for praying for ' . optional($prayer->member)->first_name . '.');
    }

    public function status(Request $request, PrayerRequest $prayer)
    {
        $this->assertMine($prayer);
        $data = $request->validate(['status' => 'required|in:open,answered,closed', 'note' => 'nullable|string|max:1000']);
        $this->room->setStatus($prayer, $data['status'], isset($data['note']) ? trim($data['note']) : null, Auth::id());

        return back()->with('success', ['open' => 'Reopened.', 'answered' => 'Praise God! Marked as answered.', 'closed' => 'Closed.'][$data['status']]);
    }

    private function assertMine(PrayerRequest $prayer): void
    {
        abort_unless($this->visibleChurches()->contains('id', $prayer->church_id), 403, 'This prayer is not for one of your churches.');
    }
}
