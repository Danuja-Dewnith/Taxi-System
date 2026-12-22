<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Models\Owner;
use App\Services\MobileUi;
use App\Services\OwnerPortalData;
use Core\Controller;
use Core\Security;
use DateTimeImmutable;
use PDOException;
use RuntimeException;

class OwnerController extends Controller
{
    public function dashboard(): void
    {
        $ctx = $this->portalContext();

        $this->renderForDevice('owner/dashboard', 'owner/mobile/Dashboard', $ctx + [
            'pageTitle' => 'Owner Portal · AASL Taxi Go',
            'activeNav' => 'dashboard',
        ], null, null);
    }

    public function vehicles(): void
    {
        if (!$this->isMobileRequest()) {
            $this->redirect('/owner/dashboard#vehicles');
        }

        $ctx = $this->portalContext();

        $this->render('owner/mobile/Vehicles', $ctx + [
            'pageTitle' => 'My Vehicles · Owner Portal',
            'activeNav' => 'dashboard',
            'status' => isset($_GET['status']) && is_string($_GET['status']) ? $_GET['status'] : '',
        ], null);
    }

    public function drivers(): void
    {
        if (!$this->isMobileRequest()) {
            $this->redirect('/owner/dashboard#drivers');
        }

        $ctx = $this->portalContext();

        $this->render('owner/mobile/Drivers', $ctx + [
            'pageTitle' => 'My Drivers · Owner Portal',
            'activeNav' => 'dashboard',
            'status' => isset($_GET['status']) && is_string($_GET['status']) ? $_GET['status'] : '',
        ], null);
    }

    public function payments(): void
    {
        $ctx = $this->portalContext();

        $this->renderForDevice('owner/payments', 'owner/mobile/Payments', $ctx + [
            'pageTitle' => 'Payment History · Owner Portal',
            'activeNav' => 'payments',
            'status' => isset($_GET['status']) && is_string($_GET['status']) ? $_GET['status'] : '',
        ], null, null);
    }

    public function trips(): void
    {
        $ctx = $this->portalContext();

        $this->renderForDevice('owner/trips', 'owner/mobile/TripHistory', $ctx + [
            'pageTitle' => 'Turn History · Owner Portal',
            'activeNav' => 'trips',
            'status' => isset($_GET['status']) && is_string($_GET['status']) ? $_GET['status'] : '',
        ], null, null);
    }

    public function profile(): void
    {
        $ctx = $this->portalContext();

        $this->renderForDevice('owner/profile', 'owner/mobile/Profile', $ctx + [
            'pageTitle' => 'My Profile · Owner Portal',
            'activeNav' => 'profile',
        ], null, null);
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
        $ownerNic = Security::displayNic($owner['nic_number'] ?? ($sessionUser['nic'] ?? null), '');
        $ownerNicHash = (string) ($owner['nic_number'] ?? $sessionUser['nic_hash'] ?? '');
        $payments = OwnerPortalData::payments($fleet['vehicles'], $fleet['drivers'], $ownerId, $ownerNicHash);
        $trips = OwnerPortalData::trips($fleet['vehicles']);
        $tripStats = OwnerPortalData::tripStats($trips);
        $monthlyIncome = OwnerPortalData::monthlyIncome($fleet['vehicles'], $trips);

        $now = new DateTimeImmutable('now');
        $ownerName = trim((string) ($owner['name'] ?? $sessionUser['name'] ?? $sessionUser['username'] ?? 'Owner'));
        $firstName = explode(' ', $ownerName)[0] ?: $ownerName;
        $quickPayUrl = '/pay';

        return [
            'sessionUser' => $sessionUser,
            'owner' => $owner,
            'ownerName' => $ownerName,
            'firstName' => $firstName,
            'initials' => MobileUi::initials($ownerName),
            'greeting' => MobileUi::greeting((int) $now->format('G')),
            'today' => $now->format('l, d F Y'),
            'time' => $now->format('g:i A'),
            'ownerNic' => $ownerNic,
            'quickPayUrl' => $quickPayUrl,
            'vehicles' => $fleet['vehicles'],
            'drivers' => $fleet['drivers'],
            'vehicleStats' => $fleet['vehicleStats'],
            'driverStats' => $fleet['driverStats'],
            'payments' => $payments,
            'paymentStats' => OwnerPortalData::paymentStats($payments),
            'trips' => $trips,
            'tripStats' => $tripStats,
            'monthlyIncome' => $monthlyIncome,
            'now' => $now,
        ];
    }
}
