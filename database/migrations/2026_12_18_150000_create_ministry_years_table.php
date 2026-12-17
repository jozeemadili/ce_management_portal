<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Ministry years: dashboards and reports show the current one; closing it
    // archives it (still viewable) and starts the next.
    public function up(): void
    {
        Schema::create('ministry_years', function (Blueprint $table) {
            $table->id();
            $table->string('name', 50);
            $table->date('starts_on');
            $table->date('ends_on');
            $table->string('status', 20)->default('upcoming')->index(); // upcoming / current / archived
            $table->timestamp('closed_at')->nullable();
            $table->unsignedBigInteger('closed_by')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ministry_years');
    }
};
