<?php

declare(strict_types=1);

namespace App\Controllers;

use Core\Controller;
use Core\Database;
use PDOException;

class HomeController extends Controller
{
    public function index(): void
    {
        $this->render('home', [], null);
    }

    /**
     * Dev-only MySQL connection diagnostic endpoint (disabled when APP_DEBUG=false; requires admin role).
     */
    public function dbHealth(): void
    {
        if (empty($this->appConfig['debug'])) {
            http_response_code(404);
            $this->json(['error' => 'Not found.'], 404);
            return;
        }

        $this->requireRole('admin');

        $pdo = Database::connection();

        if ($pdo === null) {
            $this->json([
                'connected' => false,
                'pdo_mysql_loaded' => extension_loaded('pdo_mysql'),
                'ready' => false,
            ], 503);
            return;
        }

        $tables = [];
        try {
            $rows = $pdo->query('SHOW TABLES')->fetchAll(\PDO::FETCH_NUM);
            foreach ($rows as $row) {
                $tables[] = (string) $row[0];
            }
        } catch (PDOException $exception) {
            // Connected to server, failed listing tables
        }

        $expected = [
            'admin_user_account',
            'user_account',
            'owner',
            'driver',
            'turn',
            'vehicle_type',
            'vehicle',
            'payments',
            'billdetail',
            'passenger',
            'activation_log',
            'user_activity_log',
        ];
        $lowerTables = array_map('strtolower', $tables);
        $missing = array_values(array_diff($expected, $lowerTables));

        $this->json([
            'connected' => true,
            'tables_count' => count($tables),
            'missing_core_tables' => $missing,
            'ready' => $missing === [],
        ]);
    }
}
