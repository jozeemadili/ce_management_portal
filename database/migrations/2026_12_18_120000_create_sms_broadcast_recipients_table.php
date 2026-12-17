<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Every person a General SMS went to: name, number, the exact text they
    // got (it can include their name) and the delivery status from Beem.
    public function up(): void
    {
        Schema::create('sms_broadcast_recipients', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('sms_broadcast_id')->index();
            $table->unsignedBigInteger('member_id')->nullable();
            $table->string('name')->nullable();
            $table->string('phone', 20);
            $table->text('message');
            // queued | sent | delivered | pending | undelivered | failed
            $table->string('status', 20)->default('queued')->index();
            $table->string('request_id', 50)->nullable();
            $table->string('error')->nullable();
            $table->timestamp('checked_at')->nullable();
            $table->timestamps();
        });

        Schema::table('sms_broadcasts', function (Blueprint $table) {
            $table->unsignedInteger('delivered')->default(0)->after('sent');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sms_broadcast_recipients');
        Schema::table('sms_broadcasts', function (Blueprint $table) {
            $table->dropColumn('delivered');
        });
    }
};
