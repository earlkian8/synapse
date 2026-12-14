<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Check-ins on the company's own rhythm (ADR 0120): every day, week, two weeks,
     * month or quarter, instead of only once a month.
     *
     *  - `organizations.check_in_rhythm` — how often the company asks. Monthly, as
     *    before, unless HR chooses otherwise.
     *  - `check_ins.rhythm` — the rhythm a check-in was answered under, so a period
     *    is read the same way after the company changes its rhythm. `period` stays
     *    the period's first day.
     *  - `check_ins.full` — whether it asked all six questions. Under a rhythm shorter
     *    than a month, only a person's first check-in of the month does; the rest
     *    ask the mood alone, so the five other answers are nullable.
     *  - One check-in per person per period of a rhythm: the unique key gains
     *    `rhythm`, so a weekly check-in and a monthly one that happen to start on the
     *    same day never overwrite each other.
     *
     * Every existing row was a monthly check-in with all six answers, which the
     * column defaults say.
     */
    public function up(): void
    {
        Schema::table('organizations', function (Blueprint $table) {
            $table->string('check_in_rhythm', 12)->default('monthly');
        });

        Schema::table('check_ins', function (Blueprint $table) {
            $table->string('rhythm', 12)->default('monthly')->after('period');
            $table->boolean('full')->default(true)->after('rhythm');
            $table->unsignedTinyInteger('satisfaction')->nullable()->change();
            $table->unsignedTinyInteger('energy')->nullable()->change();
            $table->unsignedTinyInteger('enthusiasm')->nullable()->change();
            $table->unsignedTinyInteger('immersion')->nullable()->change();
            $table->unsignedTinyInteger('leave_thoughts')->nullable()->change();
        });

        Schema::table('check_ins', function (Blueprint $table) {
            $table->dropUnique(['employee_id', 'period']);
            $table->unique(['employee_id', 'rhythm', 'period']);
        });
    }

    public function down(): void
    {
        // Only the rows the old shape can hold: one full monthly check-in per month.
        DB::table('check_ins')->where('rhythm', '!=', 'monthly')->orWhere('full', false)->delete();

        Schema::table('check_ins', function (Blueprint $table) {
            $table->dropUnique(['employee_id', 'rhythm', 'period']);
            $table->unique(['employee_id', 'period']);
        });

        Schema::table('check_ins', function (Blueprint $table) {
            $table->dropColumn(['rhythm', 'full']);
            $table->unsignedTinyInteger('satisfaction')->nullable(false)->change();
            $table->unsignedTinyInteger('energy')->nullable(false)->change();
            $table->unsignedTinyInteger('enthusiasm')->nullable(false)->change();
            $table->unsignedTinyInteger('immersion')->nullable(false)->change();
            $table->unsignedTinyInteger('leave_thoughts')->nullable(false)->change();
        });

        Schema::table('organizations', function (Blueprint $table) {
            $table->dropColumn('check_in_rhythm');
        });
    }
};
