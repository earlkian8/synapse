<?php

use App\Models\Role;
use App\Support\PermissionSyncer;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Payroll (ADR 0118, superseding ADR 0019): pay worked out from the daily
     * time records, Philippine statutory contributions and withholding tax, and
     * the run that carries it from a one-click draft to released payslips.
     *
     *  - `payroll_settings`: one row per company — the pay schedule, the rate
     *    factors, the premium rates and the contribution and tax tables.
     *  - `pay_item_types`: the company's kinds of allowance and deduction.
     *  - `employee_pay_items`: what one person is paid or charged every run.
     *  - `employee_loans`: SSS, Pag-IBIG and company loans, drawn down each run.
     *  - `payroll_runs`: one run over a date range — regular, 13th month or final
     *    pay — with the rules it was worked out under, frozen.
     *  - `payslips` and `payslip_lines`: each person's pay in a run, line by line.
     *  - `employees.pay_basis`: whether `basic_salary` is a month or a day.
     *  - Every `payroll.*` and `setup.payroll.*` permission goes to HR Managers;
     *    everyone sees their own payslips (`payroll.view-own`).
     */
    public function up(): void
    {
        Schema::table('employees', function (Blueprint $table) {
            $table->string('pay_basis', 8)->default('monthly')->after('basic_salary');
        });

        Schema::create('payroll_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('pay_frequency', 16)->default('semi_monthly');
            $table->unsignedTinyInteger('first_cutoff_day')->default(15);
            $table->unsignedTinyInteger('week_ends_on')->default(7);
            $table->unsignedTinyInteger('pay_day_lag')->default(0);
            $table->string('contribution_timing', 8)->default('split');
            $table->unsignedSmallInteger('days_per_year')->default(261);
            $table->decimal('hours_per_day', 4, 2)->default(8);
            $table->json('premiums')->nullable();
            $table->json('statutory')->nullable();
            $table->json('tax_table')->nullable();
            $table->decimal('thirteenth_month_exempt', 12, 2)->default(90000);
            $table->json('convertible_leave')->nullable();
            $table->timestamps();
        });

        Schema::create('pay_item_types', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->string('name', 80);
            $table->string('code', 20);
            $table->string('kind', 10);
            $table->boolean('is_taxable')->default(true);
            $table->string('description', 255)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['organization_id', 'deleted_at']);
        });

        Schema::create('employee_pay_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->foreignId('pay_item_type_id')->constrained()->cascadeOnDelete();
            $table->decimal('amount', 12, 2);
            $table->date('starts_on')->nullable();
            $table->date('ends_on')->nullable();
            $table->string('note', 255)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['organization_id', 'employee_id']);
        });

        Schema::create('employee_loans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->string('type', 24);
            $table->string('reference_no', 40)->nullable();
            $table->decimal('principal', 12, 2);
            $table->decimal('amortization', 12, 2);
            $table->date('starts_on');
            $table->string('status', 10)->default('active');
            $table->string('note', 255)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['organization_id', 'status']);
            $table->index('employee_id');
        });

        Schema::create('payroll_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->string('reference', 24);
            $table->string('kind', 20)->default('regular');
            $table->date('period_start');
            $table->date('period_end');
            $table->date('pay_date');
            $table->string('status', 10)->default('draft');
            $table->json('options');
            $table->json('rules');
            $table->unsignedInteger('employee_count')->default(0);
            $table->decimal('gross', 14, 2)->default(0);
            $table->decimal('deductions', 14, 2)->default(0);
            $table->decimal('net', 14, 2)->default(0);
            $table->decimal('employer_cost', 14, 2)->default(0);
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('computed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('computed_at')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->foreignId('released_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('released_at')->nullable();
            $table->foreignId('voided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('voided_at')->nullable();
            $table->text('void_reason')->nullable();
            $table->timestamps();

            $table->unique(['organization_id', 'reference']);
            $table->index(['organization_id', 'status']);
            $table->index(['organization_id', 'period_end']);
        });

        Schema::create('payslips', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('payroll_run_id')->constrained()->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->json('employee');
            $table->date('period_start');
            $table->date('period_end');
            $table->string('pay_basis', 8);
            $table->decimal('rate', 12, 2);
            $table->decimal('daily_rate', 12, 4);
            $table->decimal('hourly_rate', 12, 4);
            $table->json('attendance')->nullable();
            $table->json('contributions')->nullable();
            $table->decimal('gross', 12, 2)->default(0);
            $table->decimal('taxable', 12, 2)->default(0);
            $table->decimal('deductions', 12, 2)->default(0);
            $table->decimal('net', 12, 2)->default(0);
            $table->decimal('employer_cost', 12, 2)->default(0);
            $table->json('warnings')->nullable();
            $table->timestamp('viewed_at')->nullable();
            $table->timestamps();

            $table->unique(['payroll_run_id', 'employee_id']);
            $table->index(['organization_id', 'employee_id']);
        });

        Schema::create('payslip_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('payslip_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 10);
            $table->string('category', 24);
            $table->string('label', 120);
            $table->decimal('quantity', 10, 2)->nullable();
            $table->string('unit', 8)->nullable();
            $table->decimal('rate', 12, 4)->nullable();
            $table->decimal('amount', 12, 2);
            $table->boolean('is_taxable')->default(false);
            $table->boolean('is_manual')->default(false);
            $table->foreignId('pay_item_type_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('employee_loan_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();

            $table->index('payslip_id');
            $table->index('employee_loan_id');
        });

        PermissionSyncer::grant([
            'payroll.view', 'payroll.manage', 'payroll.approve', 'payroll.view-own',
            'setup.payroll.view', 'setup.payroll.manage',
        ], [Role::HR_MANAGER]);
        PermissionSyncer::grant(['payroll.view-own'], [Role::DEPARTMENT_HEAD, Role::STAFF]);
    }

    public function down(): void
    {
        Schema::dropIfExists('payslip_lines');
        Schema::dropIfExists('payslips');
        Schema::dropIfExists('payroll_runs');
        Schema::dropIfExists('employee_loans');
        Schema::dropIfExists('employee_pay_items');
        Schema::dropIfExists('pay_item_types');
        Schema::dropIfExists('payroll_settings');

        Schema::table('employees', function (Blueprint $table) {
            $table->dropColumn('pay_basis');
        });
    }
};
