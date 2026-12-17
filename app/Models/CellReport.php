<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A cell meeting report (fields of the Kingsforms cell report). */
class CellReport extends Model
{
    public const TYPES = [
        'prayer_planning' => 'Prayer and Planning',
        'bible_study_1' => 'Bible Study 1',
        'bible_study_2' => 'Bible Study 2',
        'outreach' => 'Cell Outreach',
        'other' => 'Others',
    ];

    /** Counted groups, each with Females / Males / Children. */
    public const GROUPS = [
        'attendance' => 'Attendance',
        'first_timers' => 'First Timers',
        'new_converts' => 'New Converts',
        'holy_ghost' => 'Received infilling of the Holy Spirit',
    ];

    public const PARTS = ['female' => 'Females', 'male' => 'Males', 'children' => 'Children'];

    public const ATTACHMENT_TYPES = 'csv,txt,pdf,xls,xlsx,zip,jpg,jpeg,png,gif,docx';

    protected $guarded = ['id'];

    protected $casts = ['meeting_date' => 'date', 'offering' => 'decimal:2'];

    public function cell()
    {
        return $this->belongsTo(CellGroup::class, 'cell_group_id');
    }

    public function church()
    {
        return $this->belongsTo(Church::class);
    }

    public function submitter()
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }

    public function total(string $group): int
    {
        return (int) $this->{$group . '_female'} + (int) $this->{$group . '_male'} + (int) $this->{$group . '_children'};
    }

    public function typeLabel(): string
    {
        return $this->meeting_type === 'other' && $this->meeting_type_other
            ? 'Other: ' . $this->meeting_type_other
            : (self::TYPES[$this->meeting_type] ?? $this->meeting_type);
    }

    /** For the app / JSON. */
    public function toPayload(): array
    {
        $groups = [];
        foreach (self::GROUPS as $k => $label) {
            $groups[$k] = ['label' => $label, 'female' => (int) $this->{$k . '_female'}, 'male' => (int) $this->{$k . '_male'}, 'children' => (int) $this->{$k . '_children'}, 'total' => $this->total($k)];
        }

        return [
            'id' => $this->id,
            'cell_group_id' => $this->cell_group_id,
            'cell' => optional($this->cell)->name,
            'church' => optional($this->church)->name,
            'meeting_type' => $this->meeting_type,
            'meeting_type_label' => $this->typeLabel(),
            'meeting_type_other' => $this->meeting_type_other,
            'meeting_date' => $this->meeting_date->toDateString(),
            'meeting_time' => $this->meeting_time ? substr($this->meeting_time, 0, 5) : null,
            'groups' => $groups,
            'midweek_attendance' => (int) $this->midweek_attendance,
            'sunday_attendance' => $this->sunday_attendance,
            'testimonies' => $this->testimonies,
            'offering' => (float) $this->offering,
            'attachment_name' => $this->attachment_name,
            'has_attachment' => (bool) $this->attachment_path,
            'submitted_by' => trim(optional($this->submitter)->first_name . ' ' . optional($this->submitter)->last_name),
            'submitted_at' => optional($this->created_at)->toIso8601String(),
            'updated_at' => optional($this->updated_at)->toIso8601String(),
        ];
    }
}
