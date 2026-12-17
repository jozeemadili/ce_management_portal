<?php

namespace App\Http\Controllers\API\Communication;

use App\Http\Controllers\Controller;
use App\Models\Program;
use App\Models\ProgramAuditLog;
use App\Models\ProgramOccurrence;
use App\Models\ProgramSmsTemplate;
use App\Models\SmsBroadcast;
use App\Services\ChurchScope;
use Illuminate\Support\Facades\Auth;

/**
 * Communication > SMS Reminders: upcoming (non-service) programs with their reminder
 * status (send from here), which automatic SMS are switched on, and every
 * SMS sent recently (reminders, new-soul follow-ups, general SMS).
 */
class SmsRemindersController extends Controller
{
    public function index()
    {
        $scope = Auth::user()->role === 'ADMIN' ? null : app(ChurchScope::class)->ids();

        $visible = Program::where('is_training', false)
            ->when($scope !== null, fn ($q) => $q->where(function ($q) use ($scope) {
                $q->where('scope', 'global')->orWhereIn('church_id', $scope)
                    ->orWhereHas('churches', fn ($c) => $c->whereIn('churches.id', $scope));
            }));

        $programs = (clone $visible)->with('church')
            ->where('status', 'active')
            // Weekly church services are the "recurring" programs - not for reminders.
            ->where('classification', '!=', 'recurring')
            ->where(fn ($q) => $q->whereNull('end_date')->orWhereDate('end_date', '>=', today()))
            ->withCount(['registrations as registered_count' => fn ($q) => $q->where('registration_status', 'registered')])
            ->orderByRaw('start_date IS NULL')->orderBy('start_date')
            ->limit(100)->get();

        $lastReminders = ProgramAuditLog::with('actor')
            ->where('action', 'sms.reminder_sent')->where('subject_type', Program::class)
            ->whereIn('subject_id', $programs->pluck('id'))
            ->orderByDesc('id')->get()->unique('subject_id')->keyBy('subject_id');

        $templates = collect(ProgramSmsTemplate::TYPES)->map(fn ($label, $type) => [
            'label' => $label,
            'help' => ProgramSmsTemplate::TYPE_HELP[$type] ?? '',
            'active' => ProgramSmsTemplate::where('type', $type)->where('is_active', true)->exists(),
        ]);

        return view('portal.communication.reminders', [
            'programs' => $programs,
            'lastReminders' => $lastReminders,
            'templates' => $templates,
            'activity' => $this->activity($scope, (clone $visible)),
        ]);
    }

    /** The last SMS sends the user may see. */
    private function activity(?array $scope, $visibleProgramsQuery)
    {
        $logs = ProgramAuditLog::with('actor')
            ->whereIn('action', ['sms.reminder_sent', 'sms.new_soul_followup_sent', 'sms.general_sent'])
            ->orderByDesc('id')->limit(200)->get();

        $programIds = $scope === null ? null : $visibleProgramsQuery->pluck('id')->all();
        $occurrences = ProgramOccurrence::with('program')
            ->whereIn('id', $logs->where('subject_type', ProgramOccurrence::class)->pluck('subject_id'))->get()->keyBy('id');
        $programs = Program::whereIn('id', $logs->where('subject_type', Program::class)->pluck('subject_id'))->get()->keyBy('id');
        $broadcasts = SmsBroadcast::whereIn('id', $logs->where('subject_type', SmsBroadcast::class)->pluck('subject_id'))->get()->keyBy('id');

        return $logs->map(function ($log) use ($scope, $programIds, $occurrences, $programs, $broadcasts) {
            $v = $log->new_values ?? [];
            switch ($log->subject_type) {
                case Program::class:
                    $p = $programs->get($log->subject_id);
                    if (!$p || ($programIds !== null && !in_array($p->id, $programIds))) {
                        return null;
                    }
                    return ['when' => $log->created_at, 'by' => $log->actor, 'kind' => 'Program reminder', 'what' => $p->name,
                        'result' => isset($v['skipped_reason']) ? $v['skipped_reason'] : (($v['sent'] ?? 0) . ' sent' . (($v['failed'] ?? 0) ? ', ' . $v['failed'] . ' failed' : '') . (($v['no_phone'] ?? 0) ? ', ' . $v['no_phone'] . ' without phone' : ''))];
                case ProgramOccurrence::class:
                    $o = $occurrences->get($log->subject_id);
                    if (!$o || ($programIds !== null && !in_array($o->program_id, $programIds))) {
                        return null;
                    }
                    return ['when' => $log->created_at, 'by' => $log->actor, 'kind' => 'New soul follow-up',
                        'what' => optional($o->program)->name . ' - ' . optional($o->occurrence_date)->format('d M Y'),
                        'result' => ($v['sent'] ?? 0) . ' sent' . (($v['failed'] ?? 0) ? ', ' . $v['failed'] . ' failed' : '')];
                case SmsBroadcast::class:
                    $b = $broadcasts->get($log->subject_id);
                    if (!$b || ($scope !== null && $b->user_id !== Auth::id() && !in_array($b->church_id, $scope))) {
                        return null;
                    }
                    return ['when' => $log->created_at, 'by' => $log->actor, 'kind' => 'General SMS', 'what' => $b->audience['label'] ?? '',
                        'result' => $b->status === 'sending' ? 'Sending to ' . $b->recipients . '...' : $b->sent . ' of ' . $b->recipients . ' sent'];
            }

            return null;
        })->filter()->take(30)->values();
    }
}
