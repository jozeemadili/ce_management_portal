<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Photo (selfie) taken when souls were recorded. Stored privately on the
    // "local" disk (storage/app/soul-photos), shown only through the portal.
    public function up(): void
    {
        Schema::table('members', function (Blueprint $table) {
            $table->string('won_photo')->nullable()->after('won_accuracy');
        });
    }

    public function down(): void
    {
        Schema::table('members', function (Blueprint $table) {
            $table->dropColumn('won_photo');
        });
    }
};
