<?php

namespace App\Http\Requests\Payroll;

use App\Models\PayItemType;
use App\Support\TenantRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * A kind of allowance or deduction (ADR 0118). The code is unique in the
 * company among the kinds not archived.
 */
class PayItemTypeRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        if ($this->has('code')) {
            $this->merge(['code' => mb_strtoupper(trim((string) $this->input('code')))]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var PayItemType|null $type */
        $type = $this->route('payItemType');

        return [
            'name' => ['required', 'string', 'max:80'],
            'code' => ['required', 'string', 'max:20', 'regex:/^[A-Z0-9_-]+$/', TenantRule::unique('pay_item_types', 'code')->ignore($type?->id)->whereNull('deleted_at')],
            'kind' => [$type ? 'sometimes' : 'required', Rule::in(PayItemType::KINDS)],
            'is_taxable' => ['boolean'],
            'description' => ['nullable', 'string', 'max:255'],
            'is_active' => ['boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'code.unique' => 'Another pay item already has this code.',
            'code.regex' => 'Use letters, numbers, dashes and underscores.',
        ];
    }
}
