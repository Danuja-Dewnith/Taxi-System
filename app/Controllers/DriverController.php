<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Models\Driver;
use App\Models\Owner;
use App\Models\Turn;
use App\Models\Vehicle;
use App\Services\DriverPortalData;
use App\Services\MobileUi;
use Core\Controller;
use DateTimeImmutable;
use PDOException;
use RuntimeException;

class DriverController extends Controller
{
    public function dashboard(): void
    {
        $ctx = $this->portalContext();

        $this->renderForDevice('driver/dashboard', 'driver/mobile/Dashboard', $ctx + [
            'pageTitle' => 'Driver Portal · AASL Taxi Go',
            'activeNav' => 'dashboard',
        ], null, null);
    }

    public function payments(): void
    {
        $this->redirect('/driver/dashboard');
    }

    public function trips(): void
    {
        $ctx = $this->portalContext();

        $this->renderForDevice('driver/trips', 'driver/mobile/TripHistory', $ctx + [
            'pageTitle' => 'Trip History · Driver Portal',
            'activeNav' => 'trips',
            'status' => isset($_GET['status']) && is_string($_GET['status']) ? $_GET['status'] : '',
        ], null, null);
    }

    public function profile(): void
    {
        $ctx = $this->portalContext();

        $this->renderForDevice('driver/profile', 'driver/mobile/Profile', $ctx + [
            'pageTitle' => 'My Profile · Driver Portal',
            'activeNav' => 'profile',
        ], null, null);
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
        $owner = null;

        try {
            if ($driverId !== '') {
                $driver = Driver::findById($driverId);
                try {
                    $vehicle = Vehicle::findByDriverId($driverId);
                    if ($vehicle !== null && !empty($vehicle['turn_id'])) {
                        $turn = Turn::findById((int) $vehicle['turn_id']);
                        if ($turn !== null) {
                            $vehicle['turn_no'] = Turn::formatTurnNo($turn['turn_no'] ?? '');
                            $vehicle['turn_name'] = (string) ($turn['turn_name'] ?? Turn::formatTurnNo($turn['turn_no'] ?? ''));
                        }
                    }
                } catch (PDOException|RuntimeException $vehicleEx) {
                    $vehicle = null;
                }

                $ownerId = (int) ($driver['owner_id'] ?? $vehicle['owner_id'] ?? 0);
                if ($ownerId > 0) {
                    try {
                        $owner = Owner::findById($ownerId);
                    } catch (PDOException|RuntimeException $ownerEx) {
                        $owner = null;
                    }
                }
            }
        } catch (PDOException|RuntimeException $exception) {
            // Fall back to session details
        }

        $trips = DriverPortalData::trips($vehicle);
        $tripStats = DriverPortalData::tripStats($trips);

        $now = new DateTimeImmutable('now');
        $driverName = trim((string) ($driver['name'] ?? $sessionUser['name'] ?? $sessionUser['username'] ?? 'Driver'));
        $firstName = explode(' ', $driverName)[0] ?: $driverName;

        return [
            'sessionUser' => $sessionUser,
            'driver' => $driver,
            'vehicle' => $vehicle,
            'owner' => $owner,
            'driverName' => $driverName,
            'firstName' => $firstName,
            'initials' => MobileUi::initials($driverName),
            'greeting' => MobileUi::greeting((int) $now->format('G')),
            'today' => $now->format('l, d F Y'),
            'time' => $now->format('g:i A'),
            'trips' => $trips,
            'tripStats' => $tripStats,
            'now' => $now,
        ];
    }
}
