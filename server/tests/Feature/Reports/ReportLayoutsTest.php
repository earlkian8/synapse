<?php

use App\Models\ActivityLog;
use App\Models\Applicant;
use App\Models\Department;
use App\Models\Employee;
use App\Models\JobApplication;
use App\Models\JobPosting;
use App\Models\ReportLayout;
use App\Models\ReportLayoutDefault;
use App\Models\User;
use App\Support\Employees\EmployeeDisclosure;
use App\Support\Reports\Layouts\LayoutSettings;
use App\Support\Reports\Report;
use App\Support\Reports\ReportRegistry;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;

/**
 * Report layouts (ADR 0114): people choose a report's columns — from its own
 * and its optional extras — their order, headings and sort, keep the layout by
 * name (to themselves or for the company), open the report on it, and download
 * it as PDF, Excel or CSV exactly as laid out.
 */

/** Two employees in Finance: Ana (hired 2024) and Ben (hired 2022), with emails. */
function layoutRoster(): array
{
    $finance = Department::factory()->create(['name' => 'Finance']);
    $ana = Employee::factory()->create([
        'first_name' => 'Ana', 'middle_name' => null, 'last_name' => 'Reyes', 'suffix' => null,
        'employee_no' => 'EMP-002', 'email' => 'ana@example.test', 'department_id' => $finance->id,
        'employment_status' => 'active', 'date_hired' => '2024-03-01',
    ]);
    $ben = Employee::factory()->create([
        'first_name' => 'Ben', 'middle_name' => null, 'last_name' => 'Lim', 'suffix' => null,
        'employee_no' => 'EMP-001', 'email' => 'ben@example.test', 'department_id' => $finance->id,
        'employment_status' => 'active', 'date_hired' => '2022-07-15',
    ]);

    return [$finance, $ana, $ben];
}

/** The `view` query value for a layout being tried out. */
function layoutView(array $settings): string
{
    return json_encode($settings, JSON_THROW_ON_ERROR);
}

/** A colleague in the same company with the given permissions (the role first: see makeRole). */
function layoutColleague(array $permissions): User
{
    $role = makeRole('colleague-'.Str::random(6), $permissions);
    $user = User::factory()->create();
    $user->roles()->attach($role);

    return $user;
}

// ── The catalogue ────────────────────────────────────────────────────────────

test('a report opens on its standard columns and offers its extras separately', function () {
    actingAsUserWith(['employees.view']);
    layoutRoster();

    $this->get(route('reports.index', ['report' => 'employee-masterlist']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('active.layout.id', null)
            ->where('active.layout.modified', false)
            ->where('active.columns.1.key', 'full_name')
            ->has('active.columns', 7)
            ->where('active.available_columns', fn ($columns) => collect($columns)->firstWhere('key', 'email')['optional'] === true)
            ->where('active.rows.0', fn ($row) => ! collect($row)->has('email') && collect($row)->get('employee_no') === 'EMP-001')
            ->where('active.can_share_layouts', false));
});

test('no report ever offers what is withheld for safety or pay', function () {
    $reports = app(ReportRegistry::class)->all();

    foreach ($reports as $report) {
        /** @var Report $report */
        $keys = array_column($report->columns(), 'key');

        expect(array_intersect($keys, EmployeeDisclosure::WITHHELD))->toBe([], $report->key());
    }
});

test('the assistant and the AI read only a report’s own columns, never a layout’s extras', function () {
    actingAsSuperAdmin();
    layoutRoster();

    $model = fakeAssistantModel();

    $this->postJson(route('reports.insights', 'employee-masterlist'))->assertOk();
    $digest = $model->sent[0]['contents'][0]['parts'][0]['text'];

    expect($digest)->toContain('Ana Reyes')->not->toContain('ana@example.test')
        ->and(array_column(LayoutSettings::standardColumns(app(ReportRegistry::class)->find('employee-masterlist')), 'key'))
        ->not->toContain('email');
});

// ── Trying a layout out ─────────────────────────────────────────────────────

test('a layout picks, orders, renames and sorts the columns on screen, and keeps the totals', function () {
    actingAsUserWith(['employees.view']);
    layoutRoster();

    $view = layoutView([
        'columns' => [['key' => 'full_name', 'label' => 'Employee'], ['key' => 'email'], ['key' => 'date_hired']],
        'sort' => ['key' => 'date_hired', 'direction' => 'desc'],
    ]);

    $this->get(route('reports.index', ['report' => 'employee-masterlist', 'view' => $view]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('active.layout.modified', true)
            ->has('active.columns', 3)
            ->where('active.columns.0.label', 'Employee')
            ->where('active.columns.1.key', 'email')
            ->where('active.rows.0', ['full_name' => 'Ana Reyes', 'email' => 'ana@example.test', 'date_hired' => '2024-03-01'])
            ->where('active.rows.1.full_name', 'Ben Lim')
            ->where('active.summary.0', ['label' => 'Employees', 'value' => '2']));
});

test('a layout cannot reach a column the report does not declare', function () {
    actingAsUserWith(['employees.view']);
    layoutRoster();

    $view = layoutView(['columns' => [['key' => 'basic_salary'], ['key' => 'tin'], ['key' => 'full_name']]]);

    $this->get(route('reports.index', ['report' => 'employee-masterlist', 'view' => $view]))
        ->assertInertia(fn (Assert $page) => $page
            ->has('active.columns', 1)
            ->where('active.rows.0', fn ($row) => collect($row)->keys()->all() === ['full_name']));

    // Nothing usable at all is the standard layout.
    $this->get(route('reports.index', ['report' => 'employee-masterlist', 'view' => layoutView(['columns' => [['key' => 'bank_account_no']]])]))
        ->assertInertia(fn (Assert $page) => $page->has('active.columns', 7));
});

test('blanks sort last whichever way a column runs', function () {
    actingAsUserWith(['recruitment.view']);
    $posting = JobPosting::factory()->create();

    foreach ([['Cara', '2026-11-03'], ['Dan', null], ['Eve', '2026-11-01']] as [$name, $decided]) {
        JobApplication::factory()->create([
            'job_posting_id' => $posting->id,
            'applicant_id' => Applicant::factory()->create(['first_name' => $name, 'last_name' => 'Test'])->id,
            'applied_at' => now()->subDays(3), 'decided_at' => $decided,
        ]);
    }

    foreach (['asc' => ['Eve Test', 'Cara Test', 'Dan Test'], 'desc' => ['Cara Test', 'Eve Test', 'Dan Test']] as $direction => $order) {
        $view = layoutView(['columns' => [['key' => 'applicant'], ['key' => 'decided_at']], 'sort' => ['key' => 'decided_at', 'direction' => $direction]]);

        $this->get(route('reports.index', ['report' => 'recruitment-pipeline', 'view' => $view]))
            ->assertInertia(fn (Assert $page) => $page->where('active.rows', fn ($rows) => collect($rows)->pluck('applicant')->all() === $order));
    }
});

// ── Saved layouts ───────────────────────────────────────────────────────────

test('a saved layout is opened by name, can be the default, and is logged', function () {
    $user = actingAsUserWith(['employees.view']);
    layoutRoster();

    $response = $this->from(route('reports.index', ['report' => 'employee-masterlist', 'status' => 'active']))
        ->post(route('reports.layouts.store', 'employee-masterlist'), [
            'name' => 'Contacts',
            'settings' => ['columns' => [['key' => 'full_name'], ['key' => 'email']], 'title' => 'Finance contacts'],
            'make_default' => true,
        ]);

    $layout = ReportLayout::sole();

    $response->assertRedirect(route('reports.index', ['report' => 'employee-masterlist', 'status' => 'active', 'layout' => $layout->hashid]));
    assertToast('success', 'Saved “Contacts”');

    expect($layout->user_id)->toBe($user->id)
        ->and($layout->shared)->toBeFalse()
        ->and($layout->settings['title'])->toBe('Finance contacts')
        ->and(ActivityLog::query()->where('log_name', 'reports')->where('event', 'created')->exists())->toBeTrue();

    // The default: no `layout` in the URL opens on it; `standard` opts out.
    $this->get(route('reports.index', ['report' => 'employee-masterlist']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('active.layout.id', $layout->hashid)
            ->where('active.default_layout', $layout->hashid)
            ->has('active.columns', 2));

    $this->get(route('reports.index', ['report' => 'employee-masterlist', 'layout' => 'standard']))
        ->assertInertia(fn (Assert $page) => $page->where('active.layout.id', null)->has('active.columns', 7));

    $this->put(route('reports.layouts.default', 'employee-masterlist'), ['layout' => null])->assertRedirect();

    expect(ReportLayoutDefault::query()->count())->toBe(0);
});

test('a name is unique among one’s own layouts of a report', function () {
    actingAsUserWith(['employees.view']);
    $settings = ['columns' => [['key' => 'full_name']]];

    $this->post(route('reports.layouts.store', 'employee-masterlist'), ['name' => 'Mine', 'settings' => $settings])->assertSessionHasNoErrors();
    $this->post(route('reports.layouts.store', 'employee-masterlist'), ['name' => 'Mine', 'settings' => $settings])->assertSessionHasErrors('name');
    $this->post(route('reports.layouts.store', 'headcount-summary'), ['name' => 'Mine', 'settings' => ['columns' => [['key' => 'department']]]])->assertSessionHasNoErrors();
});

test('a layout is only for people who may run its report', function () {
    actingAsUserWith(['leave.view']);

    $this->post(route('reports.layouts.store', 'employee-masterlist'), ['name' => 'X', 'settings' => ['columns' => [['key' => 'full_name']]]])
        ->assertForbidden();
});

test('sharing with the company takes the permission, and a shared layout is offered to colleagues', function () {
    $owner = actingAsUserWith(['employees.view']);
    $settings = ['columns' => [['key' => 'full_name'], ['key' => 'email']]];

    $this->post(route('reports.layouts.store', 'employee-masterlist'), ['name' => 'Team', 'shared' => true, 'settings' => $settings])
        ->assertSessionHasErrors('shared');

    expect(ReportLayout::query()->where('user_id', $owner->id)->exists())->toBeFalse();

    $sharer = actingAsUserWith(['employees.view', 'reports.share-layouts']);
    $this->post(route('reports.layouts.store', 'employee-masterlist'), ['name' => 'Team', 'shared' => true, 'settings' => $settings])
        ->assertSessionHasNoErrors();
    $shared = ReportLayout::query()->where('user_id', $sharer->id)->sole();

    // A private one of the sharer's is not offered to anybody else.
    $this->post(route('reports.layouts.store', 'employee-masterlist'), ['name' => 'Private', 'settings' => $settings]);
    $private = ReportLayout::query()->where('name', 'Private')->sole();

    $colleague = layoutColleague(['employees.view']);
    $this->actingAs($colleague);

    $this->get(route('reports.index', ['report' => 'employee-masterlist']))
        ->assertInertia(fn (Assert $page) => $page
            ->has('active.layouts', 1)
            ->where('active.layouts.0.name', 'Team')
            ->where('active.layouts.0.mine', false)
            ->where('active.layouts.0.can_edit', false));

    $this->get(route('reports.index', ['report' => 'employee-masterlist', 'layout' => $private->hashid]))
        ->assertInertia(fn (Assert $page) => $page->where('active.layout.id', null));

    // They may open on it, but not change or remove it.
    $this->put(route('reports.layouts.default', 'employee-masterlist'), ['layout' => $shared->hashid])->assertRedirect();
    $this->put(route('reports.layouts.update', ['employee-masterlist', $shared]), ['name' => 'Mine now'])->assertForbidden();
    $this->delete(route('reports.layouts.destroy', ['employee-masterlist', $shared]))->assertForbidden();
    $this->put(route('reports.layouts.default', 'employee-masterlist'), ['layout' => $private->hashid])->assertNotFound();

    // Taken back from the company, it stops being their default.
    $this->actingAs($sharer);
    $this->put(route('reports.layouts.update', ['employee-masterlist', $shared]), ['shared' => false])->assertRedirect();

    expect(ReportLayoutDefault::query()->where('user_id', $colleague->id)->exists())->toBeFalse();
});

test('a layout of one report cannot be changed through another', function () {
    actingAsUserWith(['employees.view']);
    $this->post(route('reports.layouts.store', 'employee-masterlist'), ['name' => 'Mine', 'settings' => ['columns' => [['key' => 'full_name']]]]);
    $layout = ReportLayout::sole();

    $this->put(route('reports.layouts.update', ['headcount-summary', $layout]), ['name' => 'Moved'])->assertNotFound();
    $this->delete(route('reports.layouts.destroy', ['employee-masterlist', $layout]))->assertRedirect();

    expect(ReportLayout::query()->count())->toBe(0);
});

// ── Files ───────────────────────────────────────────────────────────────────

test('the CSV is the layout: its columns, headings, sort, separator and byte-order mark', function () {
    actingAsUserWith(['employees.view']);
    layoutRoster();
    Employee::factory()->create(['first_name' => '=HYPERLINK("x")', 'last_name' => 'Z', 'middle_name' => null, 'suffix' => null, 'email' => 'z@example.test', 'employee_no' => 'EMP-003']);

    $view = layoutView([
        'columns' => [['key' => 'email', 'label' => 'E-mail'], ['key' => 'full_name']],
        'sort' => ['key' => 'full_name', 'direction' => 'asc'],
        'csv' => ['delimiter' => 'semicolon', 'bom' => true],
    ]);

    $csv = $this->get(route('reports.export', ['employee-masterlist', 'format' => 'csv', 'view' => $view]))
        ->assertOk()
        ->assertHeader('content-type', 'text/csv; charset=UTF-8')
        ->streamedContent();

    $lines = explode("\n", trim($csv));

    expect($csv)->toStartWith("\u{FEFF}")
        ->and(substr($lines[0], 3))->toBe('E-mail;Name')
        ->and($lines[1])->toBe("z@example.test;\"'=HYPERLINK(\"\"x\"\") Z\"")
        ->and($lines[2])->toBe('ana@example.test;"Ana Reyes"')
        ->and(count($lines))->toBe(4);

    $log = ActivityLog::query()->where('event', 'exported')->sole();

    expect($log->properties['format'])->toBe('csv')
        ->and($log->properties['columns'])->toBe(['email', 'full_name'])
        ->and($log->description)->toBe('Exported Employee Masterlist as CSV (3 rows)');
});

test('the export still defaults to a CSV of the standard columns', function () {
    actingAsUserWith(['employees.view']);
    layoutRoster();

    $csv = $this->get(route('reports.export', 'employee-masterlist'))->assertOk()->streamedContent();

    expect($csv)->toContain('"Employee No",Name,Department,Position,Type,Status,"Date Hired"')
        ->not->toContain('ana@example.test');
});

test('the Excel workbook types its cells and says what it is', function () {
    actingAsUserWith(['employees.view']);
    layoutRoster();

    $view = layoutView([
        'columns' => [['key' => 'full_name'], ['key' => 'date_hired'], ['key' => 'years_of_service']],
        'title' => 'Finance: tenure [2026]',
    ]);

    $response = $this->get(route('reports.export', ['employee-masterlist', 'format' => 'xlsx', 'view' => $view, 'department' => Department::sole()->id]))
        ->assertOk()
        ->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');

    expect($response->headers->get('content-disposition'))->toContain('finance-tenure-2026-');

    $path = tempnam(sys_get_temp_dir(), 'xlsx');
    file_put_contents($path, $response->streamedContent());
    $workbook = IOFactory::load($path);
    unlink($path);

    $sheet = $workbook->getSheet(0);

    expect($sheet->getTitle())->toBe('Finance  tenure  2026')
        ->and($sheet->getCell('A1')->getValue())->toBe('Name')
        ->and($sheet->getCell('A2')->getValue())->toBe('Ben Lim')
        ->and($sheet->getCell('B2')->getDataType())->toBe(DataType::TYPE_NUMERIC)
        ->and($sheet->getCell('B2')->getFormattedValue())->toBe('2022-07-15')
        ->and($sheet->getCell('C2')->getDataType())->toBe(DataType::TYPE_NUMERIC)
        ->and($sheet->getFreezePane())->toBe('A2')
        ->and($sheet->getAutoFilter()->getRange())->toBe('A1:C3');

    $about = $workbook->getSheetByName('About');

    expect($about)->not->toBeNull()
        ->and($about->getCell('A1')->getValue())->toBe('Finance: tenure [2026]')
        ->and(collect($about->toArray())->flatten()->all())->toContain('Department', 'Finance', 'Employees');
});

test('the PDF is drawn from the layout', function () {
    actingAsUserWith(['employees.view']);
    layoutRoster();

    $view = layoutView([
        'columns' => [['key' => 'full_name'], ['key' => 'email']],
        'pdf' => ['paper' => 'letter', 'orientation' => 'landscape', 'charts' => true, 'signature' => true],
    ]);

    $response = $this->get(route('reports.export', ['employee-masterlist', 'format' => 'pdf', 'view' => $view]))
        ->assertOk()
        ->assertHeader('content-type', 'application/pdf');

    expect($response->getContent())->toStartWith('%PDF')
        ->and($response->headers->get('content-disposition'))->toContain('employee-masterlist-');
});
