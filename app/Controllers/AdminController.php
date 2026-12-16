<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Models\BillDetail;
use App\Models\Driver;
use App\Models\Vehicle;
use Core\Controller;
use PDOException;
use RuntimeException;

class AdminController extends Controller
{
    public function dashboard(): void
    {
        $admin = $this->requireRole('admin');

        $stats = [
            'drivers' => 0,
            'vehicles' => 0,
            'active_vehicles' => 0,
            'bills' => 0,
        ];
        $recentBills = [];

        try {
            $stats['drivers'] = Driver::countAll();
            $stats['vehicles'] = Vehicle::countAll();
            $stats['active_vehicles'] = Vehicle::countActive();
            $stats['bills'] = BillDetail::countAll();
            $recentBills = BillDetail::recent(5);
<<<<<<< Updated upstream
=======

            $turnMap = [];
            foreach (Turn::allTurns() as $t) {
                $tId = (int) ($t['turn_id'] ?? 0);
                if ($tId > 0) {
                    $turnMap[$tId] = (string) ($t['turn_name'] ?? Turn::formatTurnNo($t['turn_no'] ?? 0));
                }
            }
            foreach ($recentBills as $idx => $bill) {
                $tId = (int) ($bill['turn_id'] ?? 0);
                $recentBills[$idx]['turn_label'] = $tId > 0 ? ($turnMap[$tId] ?? ('#' . $tId)) : '—';
            }
>>>>>>> Stashed changes
        } catch (PDOException|RuntimeException $exception) {
            // Dashboard still renders cleanly even if optional operational tables are empty.
        }

        $this->render('admin/dashboard', [
            'pageTitle' => 'Admin Dashboard',
            'admin' => $admin,
            'stats' => $stats,
            'recentBills' => $recentBills,
        ]);
    }
}
