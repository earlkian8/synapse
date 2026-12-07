<?php

namespace App\Http\Requests\Report;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Choose the layout a report opens on for the signed-in person (ADR 0114): a
 * layout they may use, by its id, or none for the standard layout.
 */
class DefaultReportLayoutRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'layout' => ['present', 'nullable', 'string', 'max:40'],
        ];
    }
}
