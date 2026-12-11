<?php

namespace App\Services;

use Illuminate\Support\Str;

/**
 * Local payment simulator used by the internal wallet.
 *
 * The platform never talks to an external payment provider: deposits are
 * simulated locally so the ledger can be exercised end to end. References with
 * the documented failure prefixes are rejected, while every other reference
 * succeeds and receives a local external id.
 */
class PaymentGateway
{
    /**
     * Maximum value in EUR accepted by each payment method (Annex A).
     *
     * @var array<string, int>
     */
    private const LIMITS = [
        'MBWAY' => 5,
        'PAYPAL' => 10,
        'IBAN' => 50,
        'MB' => 20,
        'VISA' => 30,
    ];

    /**
     * @return array{success: bool, external_id: string|null, message: string|null}
     */
    public function process(string $operation, string $type, string $reference, int $value): array
    {
        $limit = self::LIMITS[$type] ?? 99;

        if ($value > $limit) {
            return [
                'success' => false,
                'external_id' => null,
                'message' => "The {$type} gateway only accepts values up to {$limit} EUR.",
            ];
        }

        if ($this->isForcedFailure($type, $reference)) {
            return [
                'success' => false,
                'external_id' => null,
                'message' => 'The payment gateway rejected this reference.',
            ];
        }

        return [
            'success' => true,
            'external_id' => (string) Str::uuid(),
            'message' => null,
        ];
    }

    private function isForcedFailure(string $type, string $reference): bool
    {
        return match ($type) {
            'MBWAY' => str_starts_with($reference, '90'),
            'PAYPAL' => str_starts_with(strtolower($reference), 'xx'),
            'IBAN' => str_starts_with($reference, 'XX'),
            'MB' => str_starts_with($reference, '9'),
            'VISA' => str_starts_with($reference, '40'),
            default => false,
        };
    }
}
