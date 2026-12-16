<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Models\Driver;
use App\Models\Turn;
use App\Models\Vehicle;
use App\Services\DriverPortalData;
use Core\Controller;
use DateTimeImmutable;
use PDOException;
use RuntimeException;

class DriverController extends Controller
{
    public function dashboard(): void
    {
        $ctx = $this->portalContext();
        $payments = DriverPortalData::payments($ctx['sessionUser'], $ctx['vehicle']);
        $trips = DriverPortalData::trips();

        $this->renderForDevice('driver/dashboard', 'driver/mobile/Dashboard', $ctx + [
            'pageTitle' => 'Driver Portal',
            'payments' => $payments,
            'stats' => DriverPortalData::paymentStats($payments),
            'trips' => $trips,
        ], 'main', null);
    }

    public function payments(): void
    {
        $ctx = $this->portalContext();
        $payments = DriverPortalData::payments($ctx['sessionUser'], $ctx['vehicle']);

        $this->render('driver/mobile/PaymentHistory', $ctx + [
            'payments' => $payments,
            'stats' => DriverPortalData::paymentStats($payments),
            'status' => isset($_GET['status']) && is_string($_GET['status']) ? $_GET['status'] : '',
        ], null);
    }

    public function trips(): void
    {
        $ctx = $this->portalContext();
        $trips = DriverPortalData::trips();

        $this->render('driver/mobile/TripHistory', $ctx + [
            'trips' => $trips,
            'stats' => DriverPortalData::tripStats($trips),
        ], null);
    }

    public function profile(): void
    {
        $this->render('driver/mobile/Profile', $this->portalContext(), null);
    }

    /**
     * @return array<string, mixed>
     */
    private function portalContext(): array
    {
        $sessionUser = $this->requireRole('driver');
        $driverId = (string) ($sessionUser['driver_id'] ?? $sessionUser['username'] ?? '');

        $driver = null;
        $vehicle = null;
        try {
            if ($driverId !== '') {
                $driver = Driver::findById($driverId);
                try {
                    $vehicle = Vehicle::findByDriverId($driverId);
                    if ($vehicle !== null && !empty($vehicle['turn_id'])) {
                        $turn = Turn::findById((int) $vehicle['turn_id']);
                        if ($turn !== null) {
<<<<<<< Updated upstream
                            $vehicle['turn_name'] = (string) ($turn['turn_name'] ?? ('T-' . (int) ($turn['turn_no'] ?? 0)));
=======
                            $vehicle['turn_no'] = Turn::formatTurnNo($turn['turn_no'] ?? '');
                            $vehicle['turn_name'] = (string) ($turn['turn_name'] ?? Turn::formatTurnNo($turn['turn_no'] ?? ''));
>>>>>>> Stashed changes
                        }
                    }
                } catch (PDOException|RuntimeException $vehicleEx) {
                    $vehicle = null;
                }
            }
        } catch (PDOException|RuntimeException $exception) {
            // Fall back to session details
        }

        return [
            'sessionUser' => $sessionUser,
            'driver' => $driver,
            'vehicle' => $vehicle,
            'now' => new DateTimeImmutable('now'),
        ];
    }
}
