<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Candidates are emailed as they move through a pipeline (ADR 0109).
     *
     *  - **notify_applicant** on a stage: whether reaching it emails the candidate,
     *    and **applicant_message**, the stage's own wording in place of the
     *    standard one.
     *  - **notify_applicants** on a posting: the posting's own off switch.
     *
     * Existing stages start on, except a pipeline's second and later lost stages
     * ("Withdrawn", "Not Selected" after "Rejected"): the standard rejection
     * wording would be wrong for a candidate who withdrew, so those stay quiet
     * until HR writes words for them.
     */
    public function up(): void
    {
        Schema::table('recruitment_pipeline_stages', function (Blueprint $table) {
            $table->boolean('notify_applicant')->default(true)->after('position');
            $table->text('applicant_message')->nullable()->after('notify_applicant');
        });

        Schema::table('job_postings', function (Blueprint $table) {
            $table->boolean('notify_applicants')->default(true)->after('use_fit_scoring');
        });

        DB::table('recruitment_pipeline_stages')
            ->where('kind', 'lost')
            ->orderBy('recruitment_pipeline_id')
            ->orderBy('position')
            ->orderBy('id')
            ->get(['id', 'recruitment_pipeline_id'])
            ->groupBy('recruitment_pipeline_id')
            ->each(function ($stages): void {
                $later = $stages->slice(1)->pluck('id');

                if ($later->isNotEmpty()) {
                    DB::table('recruitment_pipeline_stages')->whereIn('id', $later)->update(['notify_applicant' => false]);
                }
            });
    }

    public function down(): void
    {
        Schema::table('job_postings', function (Blueprint $table) {
            $table->dropColumn('notify_applicants');
        });

        Schema::table('recruitment_pipeline_stages', function (Blueprint $table) {
            $table->dropColumn(['notify_applicant', 'applicant_message']);
        });
    }
};
