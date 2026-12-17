<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Bible (Foundation School) classes per church: teachers and students.
    public function up(): void
    {
        Schema::create('bible_classes', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('church_id')->index();
            $table->string('name');
            $table->string('description')->nullable();
            $table->string('status', 20)->default('active'); // active / finished
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
        });
        Schema::create('bible_class_members', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('bible_class_id')->index();
            $table->unsignedBigInteger('member_id')->index();
            $table->string('role', 30)->default('STUDENT'); // TEACHER / ASSISTANT_TEACHER / STUDENT
            $table->timestamps();
            $table->unique(['bible_class_id', 'member_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bible_class_members');
        Schema::dropIfExists('bible_classes');
    }
};
