<?php

namespace App\Support\Reports\Reports;

use App\Models\Employee;
use App\Support\Reports\Concerns\BuildsReport;
use App\Support\Reports\Report;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * The employee masterlist: the authoritative roster snapshot, filterable by
 * department, status and employment type. The system of record for "who is on the
 * books right now".
 */
class EmployeeMasterlistReport implements Report
{
    use BuildsReport;

    public const STATUS_LABELS = [
        'active' => 'Active',
        'on_leave' => 'On leave',
        'suspended' => 'Suspended',
        'resigned' => 'Resigned',
        'terminated' => 'Terminated',
    ];

    public const TYPE_LABELS = [
        'regular' => 'Regular',
        'probationary' => 'Probationary',
        'contractual' => 'Contractual',
        'part_time' => 'Part-time',
    ];

    public function key(): string
    {
        return 'employee-masterlist';
    }

    public function name(): string
    {
        return 'Employee Masterlist';
    }

    public function description(): string
    {
        return 'The full roster of employees with department, position and employment standing.';
    }

    public function group(): string
    {
        return 'Workforce';
    }

    public function permission(): string
    {
        return 'employees.view';
    }

    public function filters(): array
    {
        return [
            $this->departmentFilter(),
            $this->selectFilter('status', 'Status', self::STATUS_LABELS, 'All statuses'),
            $this->selectFilter('type', 'Type', self::TYPE_LABELS, 'All types'),
            $this->searchFilter('Name, employee no, email…'),
        ];
    }

    public function columns(): array
    {
        return [
            ['key' => 'employee_no', 'label' => 'Employee No', 'align' => 'left', 'type' => 'text'],
            ['key' => 'full_name', 'label' => 'Name', 'align' => 'left', 'type' => 'text'],
            ['key' => 'department', 'label' => 'Department', 'align' => 'left', 'type' => 'text'],
            ['key' => 'position', 'label' => 'Position', 'align' => 'left', 'type' => 'text'],
            ['key' => 'employment_type', 'label' => 'Type', 'align' => 'left', 'type' => 'badge'],
            ['key' => 'employment_status', 'label' => 'Status', 'align' => 'left', 'type' => 'badge'],
            ['key' => 'date_hired', 'label' => 'Date Hired', 'align' => 'left', 'type' => 'date'],
            // Extras a layout may add (ADR 0114). Never statutory numbers, bank,
            // pay, home address or birth date: see EmployeeDisclosure::WITHHELD.
            ['key' => 'first_name', 'label' => 'First Name', 'align' => 'left', 'type' => 'text', 'optional' => true],
            ['key' => 'middle_name', 'label' => 'Middle Name', 'align' => 'left', 'type' => 'text', 'optional' => true],
            ['key' => 'last_name', 'label' => 'Last Name', 'align' => 'left', 'type' => 'text', 'optional' => true],
            ['key' => 'email', 'label' => 'Email', 'align' => 'left', 'type' => 'text', 'optional' => true],
            ['key' => 'phone', 'label' => 'Phone', 'align' => 'left', 'type' => 'text', 'optional' => true],
            ['key' => 'gender', 'label' => 'Gender', 'align' => 'left', 'type' => 'text', 'optional' => true],
            ['key' => 'civil_status', 'label' => 'Civil Status', 'align' => 'left', 'type' => 'text', 'optional' => true],
            ['key' => 'manager', 'label' => 'Manager', 'align' => 'left', 'type' => 'text', 'optional' => true],
            ['key' => 'date_regularized', 'label' => 'Date Regularized', 'align' => 'left', 'type' => 'date', 'optional' => true],
            ['key' => 'years_of_service', 'label' => 'Years of Service', 'align' => 'right', 'type' => 'number', 'optional' => true],
        ];
    }

    public function rows(array $params): Collection
    {
        $query = Employee::query()->with([
            'department:id,name',
            'position:id,title',
            'manager:id,first_name,middle_name,last_name,suffix',
        ]);

        if ($params['department'] !== 'all') {
            $query->where('department_id', (int) $params['department']);
        }

        if ($params['status'] !== 'all') {
            $query->where('employment_status', $params['status']);
        }

        if ($params['type'] !== 'all') {
            $query->where('employment_type', $params['type']);
        }

        if ($params['search'] !== '') {
            $query->search($params['search']);
        }

        return $query
            ->orderBy('employee_no')
            ->get()
            ->map(fn (Employee $employee): array => [
                'employee_no' => $employee->employee_no ?? '—',
                'full_name' => $employee->full_name,
                'department' => $employee->department?->name ?? '—',
                'position' => $employee->position?->title ?? '—',
                'employment_type' => self::TYPE_LABELS[$employee->employment_type] ?? $employee->employment_type,
                'employment_status' => self::STATUS_LABELS[$employee->employment_status] ?? $employee->employment_status,
                'date_hired' => $employee->date_hired?->toDateString() ?? '',
                'first_name' => $employee->first_name,
                'middle_name' => $employee->middle_name ?? '—',
                'last_name' => $employee->last_name,
                'email' => $employee->email ?? '—',
                'phone' => $employee->phone ?? '—',
                'gender' => $employee->gender ? Str::headline($employee->gender) : '—',
                'civil_status' => $employee->civil_status ? Str::headline($employee->civil_status) : '—',
                'manager' => $employee->manager?->full_name ?? '—',
                'date_regularized' => $employee->date_regularized?->toDateString() ?? '',
                'years_of_service' => $employee->date_hired ? round($employee->date_hired->diffInYears(now()), 1) : '—',
            ])
            ->values();
    }

    public function summary(Collection $rows, array $params): array
    {
        $active = $rows->where('employment_status', self::STATUS_LABELS['active'])->count();

        return [
            ['label' => 'Employees', 'value' => number_format($rows->count())],
            ['label' => 'Active', 'value' => number_format($active)],
        ];
    }

    public function charts(Collection $rows, array $params): array
    {
        return [
            $this->donut('By status', $rows->groupBy('employment_status')->map->count()->all()),
            $this->donut('By employment type', $rows->groupBy('employment_type')->map->count()->all()),
        ];
    }
}
