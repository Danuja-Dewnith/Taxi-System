<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Models\Owner;
use App\Services\OwnerPortalData;
use Core\Controller;
use DateTimeImmutable;
use PDOException;
use RuntimeException;

class OwnerController extends Controller
{
    public function dashboard(): void
    {
        $ctx = $this->portalContext();

        $this->renderForDevice('owner/dashboard', 'owner/mobile/Dashboard', $ctx + [
            'pageTitle' => 'Owner Portal',
        ], 'main', null);
    }

    public function vehicles(): void
    {
        $ctx = $this->portalContext();

        $this->render('owner/mobile/Vehicles', $ctx + [
            'status' => isset($_GET['status']) && is_string($_GET['status']) ? $_GET['status'] : '',
        ], null);
    }

    public function drivers(): void
    {
        $ctx = $this->portalContext();

        $this->render('owner/mobile/Drivers', $ctx + [
            'status' => isset($_GET['status']) && is_string($_GET['status']) ? $_GET['status'] : '',
        ], null);
    }

    public function payments(): void
    {
        $ctx = $this->portalContext();

        $this->render('owner/mobile/Payments', $ctx + [
            'status' => isset($_GET['status']) && is_string($_GET['status']) ? $_GET['status'] : '',
        ], null);
    }

    public function profile(): void
    {
        $this->render('owner/mobile/Profile', $this->portalContext(), null);
    }

    /**
     * @return array<string, mixed>
     */
    private function portalContext(): array
    {
        $sessionUser = $this->requireRole('owner');
        $ownerId = (int) ($sessionUser['owner_id'] ?? 0);

        $owner = null;
        try {
            if ($ownerId > 0) {
                $owner = Owner::findById($ownerId);
            }
        } catch (PDOException|RuntimeException $exception) {
            // Fall back to session details
        }

        $fleet = OwnerPortalData::fleet($ownerId);
        $ownerNic = (string) ($owner['nic_number'] ?? $sessionUser['nic'] ?? '');
        $payments = OwnerPortalData::payments($fleet['vehicles'], $fleet['drivers'], $ownerId, $ownerNic);

        return [
            'sessionUser' => $sessionUser,
            'owner' => $owner,
            'vehicles' => $fleet['vehicles'],
            'drivers' => $fleet['drivers'],
            'vehicleStats' => $fleet['vehicleStats'],
            'driverStats' => $fleet['driverStats'],
            'payments' => $payments,
            'paymentStats' => OwnerPortalData::paymentStats($payments),
            'now' => new DateTimeImmutable('now'),
        ];
    }
}
