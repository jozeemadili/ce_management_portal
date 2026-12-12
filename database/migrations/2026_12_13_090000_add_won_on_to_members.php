<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Souls won through evangelism (Summary > Record Souls Won): the day the
 * soul was won and how (evangelism / visit / event). Additive only.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('members', function (Blueprint $table) {
            if (!Schema::hasColumn('members', 'won_on')) {
                $table->date('won_on')->nullable()->after('first_visit_date');
            }
            if (!Schema::hasColumn('members', 'won_source')) {
                $table->string('won_source', 20)->nullable()->after('won_on');
            }
        });
    }

    public function down(): void
    {
        Schema::table('members', function (Blueprint $table) {
            foreach (['won_source', 'won_on'] as $column) {
                if (Schema::hasColumn('members', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
