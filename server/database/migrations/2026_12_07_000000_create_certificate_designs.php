<?php

use App\Models\Role;
use App\Support\PermissionSyncer;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Certificate designs (ADR 0111): each company designs the certificates the
     * system prints — for completing training, for an award, and the Certificate
     * of Employment — and every printed one can be checked by anybody.
     *
     *  - `certificate_templates`: a design for one kind of certificate — its
     *    layout, colours, fonts, page and extras (`design`), and its words and
     *    signatories (`content`). One design of each kind can be the default.
     *  - `certificate_verifications`: the code printed on a certificate (and in
     *    its QR code) and the record it stands for. Kept when the record goes, so
     *    a withdrawn certificate is reported as withdrawn rather than unknown.
     *  - `training_programs.certificate_template_id` and
     *    `award_types.certificate_template_id`: the design a program or an award
     *    prints with, when not the default.
     *  - `award_types.issues_certificate`: whether an award of the type comes with
     *    a certificate — every type does, until the company says otherwise.
     *  - `employee_awards.certificate_no` / `certificate_issued_at`: numbered the
     *    first time the certificate is issued, as the Certificate of Employment is.
     *  - `setup.certificates.view` and `setup.certificates.manage` are new and go
     *    to every company's HR Manager.
     */
    public function up(): void
    {
        Schema::create('certificate_templates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 20);
            $table->string('name', 120);
            $table->json('design');
            $table->json('content');
            $table->boolean('is_default')->default(false);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['organization_id', 'kind', 'deleted_at']);
        });

        Schema::create('certificate_verifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->string('code', 16)->unique();
            $table->string('kind', 20);
            $table->unsignedBigInteger('subject_id');
            $table->timestamp('created_at')->nullable();

            $table->unique(['kind', 'subject_id']);
        });

        Schema::table('training_programs', function (Blueprint $table) {
            $table->foreignId('certificate_template_id')->nullable()->after('certificate_validity_months')->constrained()->nullOnDelete();
        });

        Schema::table('award_types', function (Blueprint $table) {
            $table->boolean('issues_certificate')->default(true)->after('accepts_nominations');
            $table->foreignId('certificate_template_id')->nullable()->after('issues_certificate')->constrained()->nullOnDelete();
        });

        Schema::table('employee_awards', function (Blueprint $table) {
            $table->string('certificate_no', 40)->nullable()->after('awarded_by');
            $table->timestamp('certificate_issued_at')->nullable()->after('certificate_no');
        });

        PermissionSyncer::grant(['setup.certificates.view', 'setup.certificates.manage'], [Role::HR_MANAGER]);
    }

    public function down(): void
    {
        Schema::table('employee_awards', function (Blueprint $table) {
            $table->dropColumn(['certificate_no', 'certificate_issued_at']);
        });

        Schema::table('award_types', function (Blueprint $table) {
            $table->dropConstrainedForeignId('certificate_template_id');
            $table->dropColumn('issues_certificate');
        });

        Schema::table('training_programs', function (Blueprint $table) {
            $table->dropConstrainedForeignId('certificate_template_id');
        });

        Schema::dropIfExists('certificate_verifications');
        Schema::dropIfExists('certificate_templates');
    }
};
