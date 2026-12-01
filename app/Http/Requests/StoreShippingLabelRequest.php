<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreShippingLabelRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        $states = [
            'AL', 'AK', 'AZ', 'AR', 'CA', 'CO', 'CT', 'DE', 'DC', 'FL', 'GA', 'HI', 'ID', 'IL', 'IN',
            'IA', 'KS', 'KY', 'LA', 'ME', 'MD', 'MA', 'MI', 'MN', 'MS', 'MO', 'MT', 'NE', 'NV', 'NH',
            'NJ', 'NM', 'NY', 'NC', 'ND', 'OH', 'OK', 'OR', 'PA', 'RI', 'SC', 'SD', 'TN', 'TX', 'UT',
            'VT', 'VA', 'WA', 'WV', 'WI', 'WY',
        ];

        $rules = [
            'idempotency_key' => ['required', 'uuid:4'],
            'from' => ['required', 'array'],
            'to' => ['required', 'array'],
            'parcel' => ['required', 'array'],
        ];

        foreach (['from', 'to'] as $address) {
            $rules["{$address}.name"] = ['required', 'string', 'max:255'];
            $rules["{$address}.street1"] = ['required', 'string', 'max:255'];
            $rules["{$address}.street2"] = ['nullable', 'string', 'max:255'];
            $rules["{$address}.city"] = ['required', 'string', 'max:255'];
            $rules["{$address}.state"] = ['required', 'string', Rule::in($states)];
            $rules["{$address}.zip"] = ['required', 'string', 'regex:/\A\d{5}(?:-\d{4})?\z/D'];
        }

        foreach (['weight', 'length', 'width', 'height'] as $measurement) {
            $rules["parcel.{$measurement}"] = ['required', 'numeric', 'gt:0'];
        }

        return $rules;
    }
}
