<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The quarterly questions (ADR 0115): once a quarter, with the monthly check-in,
     * each person may answer eight questions about how their job feels — the ones the
     * attrition model reads. Unlike the monthly check-in these are **not
     * confidential**: they go into the person's own attrition-risk reading, which HR
     * sees with the answers that moved it, and the person is told so before answering.
     * Every question may be skipped, and so may the whole set.
     *
     *  - **check_in_pulses** — one person's answers for one quarter (`quarter`, the
     *    quarter's first day on the organisation's clock). Each answer is the model's
     *    code, least to most of the thing asked ({@see CheckInPulseQuestions}); null is
     *    "skipped", and a row whose every answer is null is "not this quarter", so
     *    the person is not asked again until the next. `period` is the month whose
     *    check-in it was given with: changing that check-in, in that month, changes
     *    these answers too; nothing else does.
     *  - `organizations.check_in_pulse_enabled` — whether the company asks them.
     */
    public function up(): void
    {
        Schema::table('organizations', function (Blueprint $table) {
            $table->boolean('check_in_pulse_enabled')->default(true);
        });

        Schema::create('check_in_pulses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->date('quarter');
            $table->date('period');
            // 0 No · 1 Yes
            $table->unsignedTinyInteger('job_security')->nullable();
            // 0 Difficult · 1 Medium · 2 Easy
            $table->unsignedTinyInteger('work_life_balance')->nullable();
            // 0 No · 1 Sometimes · 2 Yes
            $table->unsignedTinyInteger('exhaustion')->nullable();
            $table->unsignedTinyInteger('physical_stress')->nullable();
            // 0 Low · 1 Medium · 2 High
            $table->unsignedTinyInteger('commitment')->nullable();
            // 0 No · 1 Yes
            $table->unsignedTinyInteger('deserved_promotion')->nullable();
            // 0 Low · 1 Medium · 2 High
            $table->unsignedTinyInteger('environment_satisfaction')->nullable();
            // 0 No · 1 Yes
            $table->unsignedTinyInteger('training_useful')->nullable();
            $table->timestamp('submitted_at');
            $table->timestamps();

            $table->unique(['employee_id', 'quarter']);
            $table->index(['organization_id', 'quarter']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('check_in_pulses');

        Schema::table('organizations', function (Blueprint $table) {
            $table->dropColumn('check_in_pulse_enabled');
        });
    }
};
