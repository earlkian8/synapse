<?php

namespace App\Http\Requests\Report;

use App\Support\Reports\Exports\ExportFormat;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Download a report run as a file (ADR 0114): `format` is pdf, xlsx or csv —
 * csv when not given, as the export always was. The filters and the layout
 * (`layout`, `view`) travel in the same query string as on screen, and are read
 * by the same code, so the file is the view.
 */
class ExportReportRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'format' => ['sometimes', Rule::enum(ExportFormat::class)],
            'layout' => ['sometimes', 'nullable', 'string', 'max:40'],
            'view' => ['sometimes', 'nullable', 'string', 'max:8000'],
        ];
    }

    public function exportFormat(): ExportFormat
    {
        return ExportFormat::tryFrom((string) $this->query('format', ExportFormat::Csv->value)) ?? ExportFormat::Csv;
    }
}
