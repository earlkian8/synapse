<?php

use App\Models\Role;
use App\Support\PermissionSyncer;
use App\Support\Reports\Layouts\LayoutSettings;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Report layouts (ADR 0114): how somebody wants a report laid out — which
     * columns, in what order and under what headings, sorted how, and how its
     * PDF, Excel and CSV files are made.
     *
     *  - `report_layouts`: a named layout of one report (`report_key`), kept by
     *    whoever saved it. A shared one is offered to everybody in the company
     *    who may run that report. `settings` is read through
     *    {@see LayoutSettings}, so a column the report no longer has is
     *    dropped, never shown.
     *  - `report_layout_defaults`: the layout a person's report opens on — their
     *    own or a shared one — one per person per report.
     *  - `reports.share-layouts` is new and goes to every company's HR Manager.
     */
    public function up(): void
    {
        Schema::create('report_layouts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('report_key', 60);
            $table->string('name', 80);
            $table->boolean('shared')->default(false);
            $table->json('settings');
            $table->timestamps();

            $table->index(['organization_id', 'report_key']);
        });

        Schema::create('report_layout_defaults', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('report_key', 60);
            $table->foreignId('report_layout_id')->constrained()->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['organization_id', 'user_id', 'report_key']);
        });

        PermissionSyncer::grant(['reports.share-layouts'], [Role::HR_MANAGER]);
    }

    public function down(): void
    {
        Schema::dropIfExists('report_layout_defaults');
        Schema::dropIfExists('report_layouts');
    }
};
