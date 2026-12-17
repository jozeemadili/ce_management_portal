<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A Bible (Foundation School) class of a church, with teachers and students. */
class BibleClass extends Model
{
    public const TEACHER_ROLES = ['TEACHER', 'ASSISTANT_TEACHER'];

    protected $fillable = ['church_id', 'name', 'description', 'status', 'created_by'];

    protected $casts = ['church_id' => 'int'];

    public function church()
    {
        return $this->belongsTo(Church::class);
    }

    public function members()
    {
        return $this->belongsToMany(Member::class, 'bible_class_members')->withPivot('id', 'role')->withTimestamps();
    }

    public function teachers()
    {
        return $this->members()->wherePivotIn('role', self::TEACHER_ROLES);
    }

    public function students()
    {
        return $this->members()->wherePivot('role', 'STUDENT');
    }
}
