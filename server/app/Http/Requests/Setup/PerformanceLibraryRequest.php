<?php

namespace App\Http\Requests\Setup;

use App\Http\Controllers\Setup\PerformanceLibraryController;
use App\Support\Performance\RatingScales;
use App\Support\Setup\SetupBlueprints;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Taking something from the performance starter library (ADR 0110): ready-made
 * rating scales by name, criteria by key, or one framework by key with an
 * optional new name. What can be taken is resolved from {@see RatingScales} and
 * {@see SetupBlueprints} only, so a client can only ever choose from the library.
 *
 * One request for the three {@see PerformanceLibraryController} actions, told
 * apart by the route they arrived on.
 */
class PerformanceLibraryRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return match ($this->route()?->getName()) {
            'setup.kpi.library.scales' => [
                'names' => ['required', 'array', 'min:1', 'max:20'],
                'names.*' => ['required', 'string', 'distinct', Rule::in(array_column(RatingScales::library(), 'name'))],
            ],
            'setup.kpi.library.criteria' => [
                'keys' => ['required', 'array', 'min:1', 'max:50'],
                'keys.*' => ['required', 'string', 'distinct', Rule::in(array_keys(SetupBlueprints::criteria()))],
            ],
            default => [
                'blueprint' => ['required', 'string', Rule::in(array_column(SetupBlueprints::frameworks(), 'key'))],
                'name' => ['nullable', 'string', 'max:120'],
            ],
        };
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'names.*.in' => 'That rating scale is not in the starter library.',
            'keys.*.in' => 'That criterion is not in the starter library.',
            'blueprint.in' => 'That ready-made framework does not exist.',
        ];
    }
}
