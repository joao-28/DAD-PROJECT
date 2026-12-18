<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Shared payload validation for the internal payment simulator (Annex A).
 *
 * The simulator rejects references that the platform cannot pre-validate by
 * design (MBWAY numbers starting with 90, PayPal emails starting with xx,
 * IBANs starting with XX, MB entities starting with 9 and Visa numbers starting
 * with 40). Those references must pass validation here so the platform can
 * exercise the simulator error handling.
 */
abstract class GatewayTransactionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'type' => ['required', 'string', Rule::in(['MBWAY', 'PAYPAL', 'IBAN', 'MB', 'VISA'])],
            'reference' => ['required', 'string', ...$this->referenceRules()],
            'value' => ['required', 'integer', 'min:1', 'max:99'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'type.required' => 'Escolhe um método de pagamento.',
            'type.in' => 'O método de pagamento escolhido não é suportado.',
            'reference.required' => 'Introduz a referência do pagamento.',
            'reference.string' => 'A referência tem de ser texto.',
            'reference.regex' => 'A referência não tem o formato correto para o método escolhido.',
            'reference.email' => 'Introduz um email válido para o PayPal.',
            'value.required' => 'Introduz o valor do pagamento.',
            'value.integer' => 'O valor tem de ser um número inteiro.',
            'value.min' => 'O valor mínimo é 1 Ð.',
            'value.max' => 'O valor máximo é 99 Ð.',
        ];
    }

    /**
     * @return array<int, mixed>
     */
    private function referenceRules(): array
    {
        return match ($this->input('type')) {
            'MBWAY' => ['regex:/^9\d{8}$/'],
            'PAYPAL' => ['email'],
            'IBAN' => ['regex:/^[A-Z]{2}\d{23}$/'],
            'MB' => ['regex:/^\d{5}-\d{9}$/'],
            'VISA' => ['regex:/^4\d{15}$/'],
            default => [],
        };
    }
}
