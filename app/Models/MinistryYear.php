<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

/**
 * A ministry year (e.g. "2026/2027", Sep 1 - Aug 31). Dashboards, souls
 * counts and cell reports show the current one by default; archived years
 * stay viewable by choosing them.
 */
class MinistryYear extends Model
{
    public const STATUSES = ['upcoming' => 'Upcoming', 'current' => 'Current', 'archived' => 'Archived (closed)'];

    protected $fillable = ['name', 'starts_on', 'ends_on', 'status', 'closed_at', 'closed_by', 'created_by'];

    protected $casts = ['starts_on' => 'date', 'ends_on' => 'date', 'closed_at' => 'datetime'];

    protected static function booted(): void
    {
        static::saved(fn () => Cache::forget('ministry_years'));
        static::deleted(fn () => Cache::forget('ministry_years'));
    }

    /** All years, newest first (cached). */
    public static function list()
    {
        return Cache::remember('ministry_years', 600, fn () => static::orderByDesc('starts_on')->get());
    }

    /**
     * The current ministry year: the one marked current, else the one that
     * contains today. Null when none is set up (then "This year" is used).
     */
    public static function current(): ?self
    {
        $all = static::list();

        return $all->firstWhere('status', 'current')
            ?? $all->first(fn ($y) => $y->status !== 'archived' && Carbon::today()->betweenIncluded($y->starts_on, $y->ends_on));
    }

    public function label(): string
    {
        return 'Ministry year ' . $this->name;
    }

    /** "1 Sep 2026 - 31 Aug 2027" */
    public function dates(): string
    {
        return $this->starts_on->format('j M Y') . ' - ' . $this->ends_on->format('j M Y');
    }
}
