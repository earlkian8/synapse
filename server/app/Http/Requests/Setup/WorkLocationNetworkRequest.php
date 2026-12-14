<?php

namespace App\Http\Requests\Setup;

use App\Models\WorkLocationNetwork;
use App\Support\Attendance\OfficeNetworks;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

/**
 * A site's office network (ADR 0119), whole: the addresses and dynamic DNS
 * names it is given by hand, the learned addresses to forget, and whether it
 * learns its address from its own devices and from agreeing punches.
 *
 * Each entry is read as an address, a range no wider than one office's, or a
 * DNS name ({@see OfficeNetworks::parse()}); what was typed is stored the way
 * it was read.
 */
class WorkLocationNetworkRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'networks' => ['present', 'array', 'max:'.WorkLocationNetwork::MAX_ENTERED],
            'networks.*' => ['array:value,label'],
            'networks.*.value' => ['required', 'string', 'max:255', self::networkRule()],
            'networks.*.label' => ['nullable', 'string', 'max:120'],
            'forget' => ['present', 'array'],
            'forget.*' => ['integer', 'distinct'],
            'learn_network_from_devices' => ['required', 'boolean'],
            'learn_network_from_punches' => ['required', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'networks.max' => 'A site can be given at most :max addresses and names.',
            'networks.*.value.required' => 'Enter an address or a name, or remove the row.',
        ];
    }

    /**
     * An address, a range or a DNS name — and when it is none, why.
     */
    private static function networkRule(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            $value = trim((string) $value);

            if (OfficeNetworks::parse($value) !== null) {
                return;
            }

            [$address, $bits] = array_pad(explode('/', $value, 2), 2, null);

            $v6 = str_contains((string) $address, ':');

            if ($bits !== null && filter_var($address, FILTER_VALIDATE_IP) !== false && ctype_digit($bits)
                && (int) $bits < ($v6 ? OfficeNetworks::MIN_PREFIX_V6 : OfficeNetworks::MIN_PREFIX_V4)) {
                $fail('A range that wide covers far more than one office. Use /'.($v6 ? OfficeNetworks::MIN_PREFIX_V6 : OfficeNetworks::MIN_PREFIX_V4).' or narrower.');

                return;
            }

            $fail('Enter an address such as 203.0.113.10, a range such as 203.0.113.0/28, or a name such as office.example.net.');
        };
    }

    /**
     * What the site is given by hand, each read as the network it names, once.
     *
     * @return list<array{kind: 'address'|'hostname', value: string, label: ?string}>
     */
    public function entered(): array
    {
        $out = [];

        foreach ((array) $this->validated('networks') as $row) {
            $network = OfficeNetworks::parse((string) $row['value']);

            if ($network === null || isset($out[$network['kind'].'|'.$network['value']])) {
                continue;
            }

            $label = trim((string) ($row['label'] ?? ''));

            $out[$network['kind'].'|'.$network['value']] = [...$network, 'label' => $label === '' ? null : $label];
        }

        return array_values($out);
    }
}
