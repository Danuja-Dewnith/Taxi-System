<?php

declare(strict_types=1);

namespace App\Services;

/**
 * Passenger bill price calculation (server side is the single source of truth;
 * the pop-up only shows a live preview using the same numbers).
 *
 *   total = base fare + F3 capacity surcharge + extra drops x rate + extra miles x rate
 *
 * Base fare is the destination's `acprice` for an AC taxi, or `price` for a non-AC taxi.
 * The three constants below come from the price-calculation flowchart; if the supervisor
 * changes a rate, this is the only place that needs editing.
 */
final class BillPricing
{
    public const F3_SURCHARGE = 1000.00;
    public const EXTRA_DROP_RATE = 300.00;
    public const EXTRA_MILE_RATE = 130.00;

    public const CAPACITIES = ['F0', 'F1', 'F2', 'F3'];
    public const AC_TYPES = ['AC', 'NON-AC'];
    public const BILL_TYPES = ['CASH', 'CARD', 'VOUCHER'];

    public const MAX_PASSENGERS = 8;
    public const MAX_EXTRA_DROPS = 20;
    public const MAX_EXTRA_MILES = 500.0;
    public const MAX_BAGS = 20;

    /**
     * @param array<string, mixed>|null $destination Row from the `Destination` table
     * @return array{base: float, capacity_charge: float, drops_charge: float, miles_charge: float, total: float}
     */
    public static function calculate(?array $destination, string $actype, string $capacity, int $extDrops, float $extMiles, bool $specialRequest = false): array
    {
        $price = (float) ($destination['price'] ?? 0);
        $acPrice = (float) ($destination['acprice'] ?? 0);

        $base = $actype === 'AC' ? ($acPrice > 0 ? $acPrice : $price) : $price;
        // The F3 surcharge applies only when the passenger asked for an F3 (Special Request).
        $capacityCharge = ($specialRequest && $capacity === 'F3') ? self::F3_SURCHARGE : 0.0;
        $dropsCharge = max(0, $extDrops) * self::EXTRA_DROP_RATE;
        $milesCharge = max(0.0, $extMiles) * self::EXTRA_MILE_RATE;

        return [
            'base' => round($base, 2),
            'capacity_charge' => round($capacityCharge, 2),
            'drops_charge' => round($dropsCharge, 2),
            'miles_charge' => round($milesCharge, 2),
            'total' => round($base + $capacityCharge + $dropsCharge + $milesCharge, 2),
        ];
    }
}
