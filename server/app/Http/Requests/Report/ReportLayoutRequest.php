<?php

namespace App\Http\Requests\Report;

use App\Models\ReportLayout;
use App\Support\Reports\Layouts\LayoutSettings;
use App\Support\Tenancy;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Save a report layout, or change one (ADR 0114).
 *
 * This checks the shape; {@see LayoutSettings::from()} then reads the settings
 * against the report itself, so a column it does not have is dropped rather
 * than stored. A name is unique among the person's own layouts of the report.
 * Sharing with the company takes `reports.share-layouts`; taking one's own
 * layout back does not.
 */
class ReportLayoutRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $layout = $this->route('layout');
        $creating = ! $layout instanceof ReportLayout;

        return [
            'name' => [
                $creating ? 'required' : 'sometimes',
                'string',
                'max:80',
                Rule::unique('report_layouts', 'name')
                    ->where('organization_id', app(Tenancy::class)->id())
                    ->where('user_id', $creating ? $this->user()->id : $layout->user_id)
                    ->where('report_key', (string) $this->route('report'))
                    ->ignore($creating ? null : $layout->id),
            ],
            'shared' => ['sometimes', 'boolean'],
            'make_default' => ['sometimes', 'boolean'],
            'settings' => [$creating ? 'required' : 'sometimes', 'array'],
            'settings.columns' => ['required_with:settings', 'array', 'min:1', 'max:100'],
            'settings.columns.*.key' => ['required', 'string', 'max:60'],
            'settings.columns.*.label' => ['nullable', 'string', 'max:'.LayoutSettings::MAX_LABEL],
            'settings.sort' => ['nullable', 'array'],
            'settings.sort.key' => ['required_with:settings.sort', 'string', 'max:60'],
            'settings.sort.direction' => ['required_with:settings.sort', Rule::in(['asc', 'desc'])],
            'settings.title' => ['nullable', 'string', 'max:'.LayoutSettings::MAX_TITLE],
            'settings.pdf' => ['sometimes', 'array'],
            'settings.pdf.paper' => ['sometimes', Rule::in(array_keys(LayoutSettings::PAPERS))],
            'settings.pdf.orientation' => ['sometimes', Rule::in(LayoutSettings::ORIENTATIONS)],
            'settings.csv' => ['sometimes', 'array'],
            'settings.csv.delimiter' => ['sometimes', Rule::in(array_keys(LayoutSettings::DELIMITERS))],
            'settings.excel' => ['sometimes', 'array'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.unique' => 'You already have a layout of this report with that name.',
            'settings.columns.min' => 'A layout needs at least one column.',
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $layout = $this->route('layout');
                $sharing = $this->boolean('shared') && ! ($layout instanceof ReportLayout && $layout->shared);

                if ($sharing && ! $this->user()->hasPermissionTo('reports.share-layouts')) {
                    $validator->errors()->add('shared', 'You may not share layouts with the company. Keep it to yourself, or ask HR to share it.');
                }
            },
        ];
    }
}
