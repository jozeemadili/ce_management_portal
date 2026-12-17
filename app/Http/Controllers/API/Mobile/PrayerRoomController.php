<?php

namespace App\Http\Controllers\API\Mobile;

use App\Http\Controllers\Concerns\ScopesChurches;
use App\Http\Controllers\Controller;
use App\Models\Member;
use App\Models\PrayerLog;
use App\Models\PrayerRequest;
use App\Services\PrayerRoom;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/** App: Evangelism > Prayer Room (same rules as the portal). */
class PrayerRoomController extends Controller
{
    use ScopesChurches;

    public function __construct(private PrayerRoom $room)
    {
    }

    public function index(Request $request)
    {
        $status = array_key_exists($request->get('status'), PrayerRequest::STATUSES) ? $request->get('status') : 'open';
        $page = PrayerRequest::whereIn('church_id', $this->visibleChurches()->pluck('id'))
            ->where('status', $status)
            ->with(['member:id,first_name,last_name,phone,location,member_type', 'church:id,name', 'logs' => fn ($q) => $q->with('user:id,first_name,last_name')->limit(10)])
            ->orderByRaw('CASE WHEN last_prayed_at IS NULL THEN 0 ELSE 1 END')->orderBy('last_prayed_at')->orderByDesc('id')
            ->paginate(30);
        $mine = PrayerLog::whereIn('prayer_request_id', $page->pluck('id'))->where('kind', 'prayed')
            ->where('user_id', Auth::id())->whereDate('created_at', today())->pluck('prayer_request_id')->all();

        return response()->json([
            'statuses' => PrayerRequest::STATUSES,
            'data' => $page->getCollection()->map(fn (PrayerRequest $p) => [
                'id' => $p->id,
                'member_id' => $p->member_id,
                'name' => $p->member ? trim($p->member->first_name . ' ' . $p->member->last_name) : null,
                'phone' => optional($p->member)->phone,
                'location' => optional($p->member)->location,
                'is_new_soul' => optional($p->member)->member_type === 'new_soul',
                'church' => optional($p->church)->name,
                'need' => $p->need,
                'status' => $p->status,
                'outcome' => $p->outcome,
                'prayed_count' => $p->prayed_count,
                'last_prayed_at' => optional($p->last_prayed_at)->toIso8601String(),
                'prayed_by_me_today' => in_array($p->id, $mine, true),
                'created_at' => $p->created_at->toIso8601String(),
                'history' => $p->logs->where('kind', '!=', 'added')->values()->map(fn ($l) => [
                    'kind' => PrayerLog::KINDS[$l->kind] ?? $l->kind,
                    'note' => $l->note,
                    'by' => trim(optional($l->user)->first_name . ' ' . optional($l->user)->last_name),
                    'at' => $l->created_at->toIso8601String(),
                ]),
            ]),
            'current_page' => $page->currentPage(),
            'last_page' => $page->lastPage(),
            'total' => $page->total(),
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate(['member_id' => 'required|integer|exists:members,id', 'need' => 'required|string|max:1000']);
        $member = Member::findOrFail($data['member_id']);
        abort_unless($this->visibleChurches()->contains('id', $member->church_id), 403, 'This person is not at one of your churches.');
        $p = $this->room->add($member, trim($data['need']), Auth::id());

        return response()->json(['message' => trim($member->first_name . ' ' . $member->last_name) . ' is in the Prayer Room.', 'id' => $p->id], 201);
    }

    public function prayed(Request $request, PrayerRequest $prayer)
    {
        $this->assertMine($prayer);
        abort_unless($prayer->status === 'open', 422, 'This prayer is no longer open.');
        $data = $request->validate(['note' => 'nullable|string|max:1000']);
        $this->room->prayed($prayer, isset($data['note']) ? trim($data['note']) : null, Auth::id());

        return response()->json(['message' => 'Thank you for praying.']);
    }

    public function status(Request $request, PrayerRequest $prayer)
    {
        $this->assertMine($prayer);
        $data = $request->validate(['status' => 'required|in:open,answered,closed', 'note' => 'nullable|string|max:1000']);
        $this->room->setStatus($prayer, $data['status'], isset($data['note']) ? trim($data['note']) : null, Auth::id());

        return response()->json(['message' => 'Saved.']);
    }

    private function assertMine(PrayerRequest $prayer): void
    {
        abort_unless($this->visibleChurches()->contains('id', $prayer->church_id), 403, 'This prayer is not for one of your churches.');
    }
}
