<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Souls taken off follow-up are kept (Removed souls) and can be restored.
        Schema::table('members', function (Blueprint $table) {
            $table->timestamp('removed_at')->nullable()->index();
            $table->string('removed_reason', 255)->nullable();
            $table->unsignedBigInteger('removed_by')->nullable();
        });

        // Prayer Room: souls put up for intercession.
        Schema::create('prayer_requests', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('member_id')->index();
            $table->unsignedBigInteger('church_id')->nullable()->index();
            $table->text('need');
            $table->string('status', 20)->default('open')->index(); // open / answered / closed
            $table->unsignedInteger('prayed_count')->default(0);
            $table->timestamp('last_prayed_at')->nullable();
            $table->unsignedBigInteger('requested_by')->nullable();
            $table->text('outcome')->nullable();
            $table->unsignedBigInteger('closed_by')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();
        });
        Schema::create('prayer_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('prayer_request_id')->index();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('kind', 20)->default('prayed'); // prayed / answered / closed / reopened
            $table->text('note')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('prayer_logs');
        Schema::dropIfExists('prayer_requests');
        Schema::table('members', function (Blueprint $table) {
            $table->dropIndex(['removed_at']);
            $table->dropColumn(['removed_at', 'removed_reason', 'removed_by']);
        });
    }
};
