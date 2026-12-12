<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Where a soul was won (GPS from the phone or browser when recording
 * evangelism), for the Souls Map. Additive only.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('members', function (Blueprint $table) {
            if (!Schema::hasColumn('members', 'won_lat')) {
                $table->decimal('won_lat', 10, 7)->nullable()->after('won_source');
                $table->decimal('won_lng', 10, 7)->nullable()->after('won_lat');
                $table->unsignedInteger('won_accuracy')->nullable()->after('won_lng'); // metres
            }
        });
    }

    public function down(): void
    {
        Schema::table('members', function (Blueprint $table) {
            foreach (['won_accuracy', 'won_lng', 'won_lat'] as $column) {
                if (Schema::hasColumn('members', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
