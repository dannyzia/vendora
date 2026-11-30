<?php

namespace Botble\McpVendorApi\Http\Requests;

use Botble\Base\Facades\BaseHelper;
use Botble\Marketplace\Enums\PayoutPaymentMethodsEnum;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator as ValidatorFactory;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Payout details are per method: bank transfer needs name/code/full_name/number,
 * PayPal needs paypal_id, cash needs a pickup location. The platform decides
 * which methods exist and which are enabled, so the rules are read from it
 * rather than restated here.
 *
 * `bank_info` is accepted flat (the fields of the chosen method) instead of the
 * dashboard's nested array, which keeps the tool schema simple for a model.
 */
class UpdatePayoutInformationRequest extends McpVendorWriteRequest
{
    public function rules(): array
    {
        return [
            'payout_payment_method' => [
                'required',
                'string',
                Rule::in(array_keys(PayoutPaymentMethodsEnum::payoutMethodsEnabled())),
            ],
            'bank_info' => ['required', 'array'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $fields = $this->fields();

            if ($fields === []) {
                return;
            }

            $supplied = (array) $this->input('bank_info', []);
            $unknown = array_values(array_diff(array_map('strval', array_keys($supplied)), array_keys($fields)));

            if ($unknown !== []) {
                $validator->errors()->add('bank_info', sprintf(
                    'Unknown field(s) for %s: %s. Allowed fields: %s.',
                    $this->method(),
                    implode(', ', $unknown),
                    implode(', ', array_keys($fields))
                ));

                return;
            }

            if ($this->bankInfo() === []) {
                $validator->errors()->add(
                    'bank_info',
                    'Provide at least one value for the chosen payout method.'
                );

                return;
            }

            $rules = [];

            foreach ($fields as $key => $field) {
                $rules['bank_info.'.$key] = (string) Arr::get($field, 'rules', 'nullable');
            }

            foreach (ValidatorFactory::make($this->all(), $rules)->errors()->all() as $message) {
                $validator->errors()->add('bank_info', $message);
            }
        });
    }

    public function method(): string
    {
        return (string) $this->input('payout_payment_method');
    }

    /**
     * The chosen method's fields only, so a value for another method is never stored.
     *
     * @return array<string, string|null>
     */
    public function bankInfo(): array
    {
        $supplied = (array) $this->input('bank_info', []);
        $info = [];

        foreach (array_keys($this->fields()) as $key) {
            if (! array_key_exists($key, $supplied)) {
                continue;
            }

            $value = $supplied[$key];

            $info[$key] = $value === null
                ? null
                : BaseHelper::sanitizeUtf8(trim((string) $value));
        }

        return array_filter($info, fn (?string $value): bool => $value !== null && $value !== '');
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    protected function fields(): array
    {
        $fields = Arr::get(PayoutPaymentMethodsEnum::payoutMethodsEnabled(), $this->method().'.fields', []);

        return is_array($fields) ? $fields : [];
    }
}
