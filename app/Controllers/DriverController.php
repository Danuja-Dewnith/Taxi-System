<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Models\Driver;
use App\Models\Vehicle;
use Core\Controller;
use PDOException;
use RuntimeException;

class DriverController extends Controller
{
    public function dashboard(): void
    {
        $sessionUser = $this->requireRole('driver');
        $driverId = (string) ($sessionUser['driver_id'] ?? $sessionUser['username'] ?? '');

        $driver = null;
        $vehicle = null;
        try {
            if ($driverId !== '') {
                $driver = Driver::findById($driverId);
                $vehicle = Vehicle::findByDriverId($driverId);
            }
        } catch (PDOException|RuntimeException $exception) {
            // Fallback to session details
        }

        $this->render('driver/dashboard', [
            'pageTitle' => 'Driver Portal',
            'sessionUser' => $sessionUser,
            'driver' => $driver,
            'vehicle' => $vehicle,
        ]);
    }
}
