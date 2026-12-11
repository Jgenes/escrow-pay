<?php

declare(strict_types=1);

namespace App\Services\Escrow;

/**
 * Fee calculation. Fees are always computed on the platform side from
 * configuration, never trusted from the frontend.
 */
class FeeService
{
    /**
     * @return array{fee: string, net: string, basis_points: int}
     */
    public function computePlatformFee(string $amount, string $currency, ?int $basisPoints = null): array
    {
        $basisPoints = $basisPoints ?? (int) config('escrow.fees.platform_basis_points');
        $fee = bcdiv(bcmul($amount, (string) $basisPoints, 4), '10000', 2);

        $cap = config('escrow.fees.platform_fee_cap');
        if ($cap !== null && bccomp($fee, (string) $cap, 2) > 0) {
            $fee = number_format((float) $cap, 2, '.', '');
        }

        if (bccomp($fee, $amount, 2) > 0) {
            $fee = $amount;
        }

        return [
            'fee' => $fee,
            'net' => bcsub($amount, $fee, 2),
            'basis_points' => $basisPoints,
        ];
    }
}
