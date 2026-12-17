<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Cell meeting reports filled by cell leaders (portal and app).
    public function up(): void
    {
        Schema::create('cell_reports', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('cell_group_id')->index();
            $table->unsignedBigInteger('church_id')->nullable()->index();
            $table->string('meeting_type', 30); // prayer_planning / bible_study_1 / bible_study_2 / outreach / other
            $table->string('meeting_type_other', 100)->nullable();
            $table->date('meeting_date')->index();
            $table->time('meeting_time')->nullable();
            foreach (['attendance', 'first_timers', 'new_converts', 'holy_ghost'] as $k) {
                $table->unsignedInteger($k . '_female')->default(0);
                $table->unsignedInteger($k . '_male')->default(0);
                $table->unsignedInteger($k . '_children')->default(0);
            }
            $table->unsignedInteger('midweek_attendance')->default(0);
            $table->unsignedInteger('sunday_attendance')->nullable();
            $table->text('testimonies')->nullable();
            $table->decimal('offering', 14, 2)->default(0);
            $table->string('attachment_path')->nullable();
            $table->string('attachment_name')->nullable();
            $table->unsignedBigInteger('submitted_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
            $table->unique(['cell_group_id', 'meeting_date', 'meeting_type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cell_reports');
    }
};
