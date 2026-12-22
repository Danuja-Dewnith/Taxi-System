<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Setting;

/**
 * Passenger bill price calculation (server side is the single source of truth;
 * the pop-up only shows a live preview using the same numbers).
 *
 *   total = base fare + F3 capacity surcharge + extra drops x rate + extra km x rate
 *
 * Base fare is the destination's `acprice` for an AC taxi, or `price` for a non-AC taxi.
 * Live rates & limits are stored in the `settings` table (`id`, `parameter`, `value`);
 * the constants below serve as safe fallback defaults if a row is missing.
 */
final class BillPricing
{
    public const F3_SURCHARGE = 1000.00;
    public const EXTRA_DROP_RATE = 300.00;
    public const EXTRA_MILE_RATE = 130.00;

    public const CAPACITIES = ['F0', 'F1', 'F2', 'F3'];
    public const AC_TYPES = ['AC', 'NON-AC'];
    public const BILL_TYPES = ['CASH', 'CARD'];

    public const MAX_PASSENGERS = 8;
    public const MAX_EXTRA_DROPS = 20;
    public const MAX_EXTRA_MILES = 500.0;
    public const MAX_BAGS = 20;

    public const PARAM_EXTRA_DROP_RATE = 'extra_drop_rate';
    public const PARAM_EXTRA_KM_RATE   = 'extra_km_rate';
    public const PARAM_F3_SURCHARGE    = 'f3_surcharge';
    public const PARAM_MAX_PASSENGERS  = 'max_passengers';
    public const PARAM_MAX_EXTRA_DROPS = 'max_extra_drops';
    public const PARAM_MAX_EXTRA_KM    = 'max_extra_km';
    public const PARAM_MAX_BAGS        = 'max_bags';

    /**
     * Metadata & validation bounds for all PAX billing parameters stored in `settings`.
     *
     * @return array<string, array{
     *     label: string,
     *     group: string,
     *     unit: string,
     *     type: string,
     *     min: float,
     *     max: float,
     *     default: string,
     *     help: string
     * }>
     */
    public static function settingDefinitions(): array
    {
        return [
            self::PARAM_EXTRA_DROP_RATE => [
                'label'   => 'Extra Drop Rate',
                'group'   => 'rates',
                'unit'    => 'LKR / drop',
                'type'    => 'decimal',
                'min'     => 0.0,
                'max'     => 100000.0,
                'default' => '300.00',
                'help'    => 'Charge added per extra drop-off point on a PAX bill.',
            ],
            self::PARAM_EXTRA_KM_RATE => [
                'label'   => 'Extra KM Rate',
                'group'   => 'rates',
                'unit'    => 'LKR / km',
                'type'    => 'decimal',
                'min'     => 0.0,
                'max'     => 100000.0,
                'default' => '130.00',
                'help'    => 'Charge added per extra kilometer on a PAX bill.',
            ],
            self::PARAM_F3_SURCHARGE => [
                'label'   => 'F3 Special Request Surcharge',
                'group'   => 'rates',
                'unit'    => 'LKR',
                'type'    => 'decimal',
                'min'     => 0.0,
                'max'     => 100000.0,
                'default' => '1000.00',
                'help'    => 'Extra surcharge applied when a passenger requests an F3 vehicle as a Special Request.',
            ],
            self::PARAM_MAX_PASSENGERS => [
                'label'   => 'Max Passengers per Bill',
                'group'   => 'limits',
                'unit'    => 'passengers',
                'type'    => 'int',
                'min'     => 1.0,
                'max'     => 50.0,
                'default' => '8',
                'help'    => 'Maximum number of passengers allowed on a single PAX bill.',
            ],
            self::PARAM_MAX_EXTRA_DROPS => [
                'label'   => 'Max Extra Drops',
                'group'   => 'limits',
                'unit'    => 'drops',
                'type'    => 'int',
                'min'     => 0.0,
                'max'     => 100.0,
                'default' => '20',
                'help'    => 'Maximum extra drops an operator can enter on one PAX bill.',
            ],
            self::PARAM_MAX_EXTRA_KM => [
                'label'   => 'Max Extra KM',
                'group'   => 'limits',
                'unit'    => 'km',
                'type'    => 'decimal',
                'min'     => 0.0,
                'max'     => 5000.0,
                'default' => '500',
                'help'    => 'Maximum extra kilometers allowed on one PAX bill.',
            ],
            self::PARAM_MAX_BAGS => [
                'label'   => 'Max Bags',
                'group'   => 'limits',
                'unit'    => 'bags',
                'type'    => 'int',
                'min'     => 0.0,
                'max'     => 100.0,
                'default' => '20',
                'help'    => 'Maximum number of luggage bags allowed on one PAX bill.',
            ],
        ];
    }

    public static function extraDropRate(): float
    {
        return round(Setting::getFloat(self::PARAM_EXTRA_DROP_RATE, self::EXTRA_DROP_RATE, 0.0, 100000.0), 2);
    }

    public static function extraKmRate(): float
    {
        return round(Setting::getFloat(self::PARAM_EXTRA_KM_RATE, self::EXTRA_MILE_RATE, 0.0, 100000.0), 2);
    }

    public static function f3Surcharge(): float
    {
        return round(Setting::getFloat(self::PARAM_F3_SURCHARGE, self::F3_SURCHARGE, 0.0, 100000.0), 2);
    }

    public static function maxPassengers(): int
    {
        return Setting::getInt(self::PARAM_MAX_PASSENGERS, self::MAX_PASSENGERS, 1, 50);
    }

    public static function maxExtraDrops(): int
    {
        return Setting::getInt(self::PARAM_MAX_EXTRA_DROPS, self::MAX_EXTRA_DROPS, 0, 100);
    }

    public static function maxExtraKm(): float
    {
        return round(Setting::getFloat(self::PARAM_MAX_EXTRA_KM, self::MAX_EXTRA_MILES, 0.0, 5000.0), 2);
    }

    public static function maxBags(): int
    {
        return Setting::getInt(self::PARAM_MAX_BAGS, self::MAX_BAGS, 0, 100);
    }

    /**
     * Live pricing & limit config for the PAX Bill UI and JS live preview.
     *
     * @return array{
     *     f3: float,
     *     drop: float,
     *     mile: float,
     *     maxPassengers: int,
     *     maxExtraDrops: int,
     *     maxExtraKm: float,
     *     maxBags: int
     * }
     */
    public static function config(): array
    {
        return [
            'f3'            => self::f3Surcharge(),
            'drop'          => self::extraDropRate(),
            'mile'          => self::extraKmRate(),
            'maxPassengers' => self::maxPassengers(),
            'maxExtraDrops' => self::maxExtraDrops(),
            'maxExtraKm'    => self::maxExtraKm(),
            'maxBags'       => self::maxBags(),
        ];
    }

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
        $capacityCharge = ($specialRequest && $capacity === 'F3') ? self::f3Surcharge() : 0.0;
        $dropsCharge = max(0, $extDrops) * self::extraDropRate();
        $milesCharge = max(0.0, $extMiles) * self::extraKmRate();

        return [
            'base' => round($base, 2),
            'capacity_charge' => round($capacityCharge, 2),
            'drops_charge' => round($dropsCharge, 2),
            'miles_charge' => round($milesCharge, 2),
            'total' => round($base + $capacityCharge + $dropsCharge + $milesCharge, 2),
        ];
    }
}
