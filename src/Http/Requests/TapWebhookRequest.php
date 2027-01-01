<?php

namespace Asciisd\Cashier\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Class TapWebhookRequest
 *
 * @property string $id
 * @property string $object
 * @property string $amount
 * @property string $currency
 * @property string $status
 *
 * @package Asciisd\Cashier\Http\Requests
 */
class TapWebhookRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     *
     * Authenticity is established by the hashstring signature middleware, not
     * here.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     */
    public function rules(): array
    {
        // Refunds and invoices carry their creation date at the top level.
        $created = in_array($this->input('object'), ['invoice', 'refund'], true)
            ? 'created'
            : 'transaction.created';

        return [
            'object' => ['required', 'string'],
            'id' => ['required'],
            'amount' => ['required', 'numeric'],
            'currency' => ['required', 'string'],
            'status' => ['required', 'string'],
            $created => ['required'],

            // Tap omits the gateway reference for some payment methods, and
            // omits both references entirely on invoice notifications.
            'reference' => ['sometimes', 'nullable', 'array'],
            'reference.gateway' => ['nullable'],
            'reference.payment' => [Rule::requiredIf(fn () => $this->input('object') !== 'invoice')],
        ];
    }
}
