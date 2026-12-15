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
     * Dev-only MySQL connection diagnostic endpoint (disabled when APP_DEBUG=false).
     */
    public function dbHealth(): void
    {
        if (empty($this->appConfig['debug'])) {
            http_response_code(404);
            $this->json(['error' => 'Not found.'], 404);
            return;
        }

        $config = require dirname(__DIR__, 2) . '/config/database.php';
        $pdo = Database::connection();

        if ($pdo === null) {
            $this->json([
                'connected' => false,
                'host' => $config['host'],
                'port' => $config['port'],
                'database' => $config['database'],
                'username' => $config['username'],
                'pdo_mysql_loaded' => extension_loaded('pdo_mysql'),
                'error' => Database::lastError(),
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
            'host' => $config['host'],
            'port' => $config['port'],
            'database' => $config['database'],
            'username' => $config['username'],
            'tables_count' => count($tables),
            'tables' => $tables,
            'missing_core_tables' => $missing,
            'ready' => $missing === [],
        ]);
    }
}
