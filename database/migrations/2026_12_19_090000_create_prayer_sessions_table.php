<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Prayer Time: someone starts a timed prayer session (e.g. 30 minutes). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('prayer_sessions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('member_id')->nullable();
            $table->unsignedBigInteger('church_id')->nullable();
            $table->unsignedSmallInteger('minutes');
            $table->dateTime('started_at');
            $table->dateTime('ends_at');
            $table->dateTime('ended_at')->nullable();
            $table->unsignedInteger('seconds_prayed')->default(0);
            $table->boolean('completed')->default(false);
            $table->string('source', 10)->default('app');
            $table->timestamps();

            $table->foreign('member_id')->references('id')->on('members')->nullOnDelete();
            $table->foreign('church_id')->references('id')->on('churches')->nullOnDelete();
            $table->index(['completed', 'ended_at']);
            $table->index(['user_id', 'started_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('prayer_sessions');
    }
};
