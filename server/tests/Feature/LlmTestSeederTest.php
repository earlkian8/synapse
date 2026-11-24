<?php

use App\Models\ActivityLog;
use App\Models\Employee;
use App\Models\JobApplication;
use App\Models\LeaveRequest;
use App\Models\Organization;
use App\Models\PromotionReadinessRun;
use App\Models\User;
use App\Queries\LeaveBalanceService;
use App\Services\Assistant\AssistantAccess;
use App\Support\Files\Uploads;
use App\Support\Tenancy;
use Database\Seeders\LlmTestSeeder;
use Illuminate\Support\Facades\Storage;

/**
 * The language model layer test set names people, leave, applicants and roles. This
 * holds the seeder to them.
 */
beforeEach(function () {
    Storage::fake(Uploads::DISK);
    $this->seed(LlmTestSeeder::class);

    app(Tenancy::class)->set(Organization::where('name', LlmTestSeeder::ORGANIZATION_A)->sole());
});

function llmTester(string $first, string $last): User
{
    return User::where('email', LlmTestSeeder::email($first, $last))->sole();
}

test('the people the test set names are on the roster', function () {
    expect(Employee::orderBy('employee_no')->get()->mapWithKeys(fn (Employee $e): array => [$e->employee_no => $e->full_name])->all())->toBe([
        'EMP-00001' => 'Maria Santos',
        'EMP-00005' => 'Roberto Lim',
        'EMP-00012' => 'Juan Dela Cruz',
        'EMP-00013' => 'Ana Reyes',
        'EMP-00020' => 'Carlo Mendoza',
        'EMP-00031' => 'Liza Fernandez',
    ])
        ->and(Employee::where('employee_no', 'EMP-00012')->sole()->department->head->full_name)->toBe('Roberto Lim')
        ->and(Employee::where('employee_no', 'EMP-00020')->sole()->department->code)->toBe('FIN');

    // Case U-06: nobody in A can see B.
    app(Tenancy::class)->set(Organization::where('name', LlmTestSeeder::ORGANIZATION_B)->sole());
    expect(Employee::sole()->full_name)->toBe('Pedro Garcia');
});

test('each login can use the assistant and holds exactly what its cases assume', function () {
    $can = fn (User $user, string $permission): bool => $user->forgetCachedPermissions() ?? $user->can($permission);

    foreach ([['Maria', 'Santos'], ['Roberto', 'Lim'], ['Juan', 'Dela Cruz'], ['Liza', 'Fernandez']] as [$first, $last]) {
        expect(AssistantAccess::offeredTo(llmTester($first, $last)))->toBeTrue();
    }

    $head = llmTester('Roberto', 'Lim');
    expect($can($head, 'leave.manage'))->toBeTrue()
        ->and($can($head, 'employees.delete'))->toBeFalse()
        ->and($can($head, 'recruitment.hire'))->toBeFalse()
        ->and($can($head, 'analytics.promotion.view'))->toBeTrue()
        ->and($can($head, 'analytics.promotion.manage'))->toBeFalse();

    $staff = llmTester('Juan', 'Dela Cruz');
    expect($can($staff, 'leave.request'))->toBeTrue();
    foreach (['leave.view', 'leave.manage', 'employees.view', 'attendance.view', 'analytics.attrition.view'] as $permission) {
        expect($can($staff, $permission))->toBeFalse($permission);
    }

    $recruiter = llmTester('Liza', 'Fernandez');
    expect($can($recruiter, 'recruitment.view'))->toBeTrue()
        ->and($can($recruiter, 'recruitment.manage-pipeline'))->toBeFalse()
        ->and($can($recruiter, 'recruitment.hire'))->toBeFalse();
});

test('the leave, applicants and stored readiness the cases name are there', function () {
    $pending = LeaveRequest::where('status', 'pending')->with('employee', 'type')->get()
        ->mapWithKeys(fn (LeaveRequest $r): array => [$r->employee->full_name => "{$r->type->name}, ".(float) $r->days])->sortKeys()->all();

    expect($pending)->toBe([
        'Ana Reyes' => 'Vacation Leave, 2',
        'Carlo Mendoza' => 'Sick Leave, 1',
        'Juan Dela Cruz' => 'Vacation Leave, 1',
    ]);

    $juan = Employee::where('employee_no', 'EMP-00012')->sole();
    $vacation = LeaveRequest::where('employee_id', $juan->id)->firstOrFail()->type;
    $balance = app(LeaveBalanceService::class)->snapshot($juan->id, $vacation, now()->year);
    expect($balance['remaining'])->toBe(12.0)->and($balance['used'])->toBe(3.0);

    $stages = JobApplication::with('applicant', 'jobPosting', 'pipelineStage')->get()
        ->mapWithKeys(fn (JobApplication $a): array => [$a->applicant->full_name => "{$a->jobPosting->title}, {$a->pipelineStage->name}"])->all();
    expect($stages)->toBe([
        'Kevin Tan' => 'Software Engineer, Screening',
        'Grace Uy' => 'Software Engineer, Interview',
        'Mark Villanueva' => 'Accountant, Screening',
    ]);

    Storage::disk(Uploads::DISK)->assertExists(JobApplication::whereHas('applicant', fn ($q) => $q->where('last_name', 'Villanueva'))->sole()->applicant->resume);
    expect(PromotionReadinessRun::sole()->scores()->count())->toBe(5);
});

test('running it again puts the test workspaces back and leaves every other one alone', function () {
    $other = Organization::factory()->create();
    LeaveRequest::query()->update(['status' => 'approved']);
    Employee::where('employee_no', 'EMP-00020')->sole()->delete();
    ActivityLog::create(['log_name' => 'leave', 'event' => 'updated', 'description' => 'from an earlier run']);

    $this->seed(LlmTestSeeder::class);

    expect(Organization::whereKey($other->id)->exists())->toBeTrue()
        ->and(Organization::where('name', LlmTestSeeder::ORGANIZATION_A)->count())->toBe(1)
        ->and(User::where('email', LlmTestSeeder::email('Juan', 'Dela Cruz'))->count())->toBe(1);

    app(Tenancy::class)->set(Organization::where('name', LlmTestSeeder::ORGANIZATION_A)->sole());
    expect(LeaveRequest::where('status', 'pending')->count())->toBe(3)
        ->and(Employee::where('employee_no', 'EMP-00020')->exists())->toBeTrue()
        ->and(ActivityLog::where('description', 'from an earlier run')->exists())->toBeFalse();
});
