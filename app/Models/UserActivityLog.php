<?php

declare(strict_types=1);

namespace App\Models;

use Core\Model;
use Core\Security;
use PDOException;
use RuntimeException;

/**
 * Maps to the `user_activity_log` table in the `taxi_f` database (zero raw SQL).
 */
class UserActivityLog extends Model
{
    protected static string $table = 'user_activity_log';
    protected static string $primaryKey = 'log_id';

    /** @var array<int, string> */
    protected static array $fillable = [
        'actor_type',
        'actor_user_id',
        'actor_username',
        'actor_name',
        'action_type',
        'module',
        'target_table',
        'target_record_id',
        'description',
        'old_values',
        'new_values',
        'ip_address',
        'user_agent',
        'action_status',
    ];

    /**
     * Latest log entries, optionally filtered by module, target table, and/or action type.
     *
     * @param array<int, string>|null $modules
     * @return array<int, array<string, mixed>>
     */
    public static function recent(
        int $limit = 5,
        ?array $modules = null,
        ?string $targetTable = null,
        ?string $actionType = null
    ): array {
        $q = self::query()
            ->select(['log_id', 'actor_username', 'action_type', 'module', 'target_table', 'description', 'created_at']);
        if ($modules !== null && $modules !== []) {
            $q->whereIn('module', $modules);
        }
        if ($targetTable !== null) {
            $q->where('target_table', $targetTable);
        }
        if ($actionType !== null && $actionType !== '') {
            $q->where('action_type', strtoupper($actionType));
        }

        return $q->orderBy('log_id', 'DESC')->limit(max(1, $limit))->get();
    }

    /**
     * Persist an activity log entry safely (non-fatal if DB is offline).
     *
     * @param array{
     *     actor_type?: string,
     *     actor_user_id?: int|null,
     *     actor_username?: string|null,
     *     actor_name?: string|null,
     *     action_type: string,
     *     module: string,
     *     target_table?: string|null,
     *     target_record_id?: int|string|null,
     *     description?: string|null,
     *     old_values?: array<string, mixed>|null,
     *     new_values?: array<string, mixed>|null,
     *     action_status?: string
     * } $entry
     */
    public static function record(array $entry): void
    {
        if (!self::isAvailable()) {
            return;
        }

        try {
            $oldJson = null;
            if (isset($entry['old_values']) && is_array($entry['old_values']) && $entry['old_values'] !== []) {
                $encoded = json_encode($entry['old_values'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                $oldJson = $encoded !== false ? $encoded : null;
            }

            $newJson = null;
            if (isset($entry['new_values']) && is_array($entry['new_values']) && $entry['new_values'] !== []) {
                $encoded = json_encode($entry['new_values'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                $newJson = $encoded !== false ? $encoded : null;
            }

            $targetId = isset($entry['target_record_id']) && $entry['target_record_id'] !== ''
                ? substr((string) $entry['target_record_id'], 0, 100)
                : null;

            $userAgent = isset($_SERVER['HTTP_USER_AGENT']) && is_string($_SERVER['HTTP_USER_AGENT'])
                ? substr($_SERVER['HTTP_USER_AGENT'], 0, 500)
                : null;

            self::create([
                'actor_type'       => substr(strtoupper(trim((string) ($entry['actor_type'] ?? 'SYSTEM'))), 0, 30),
                'actor_user_id'    => isset($entry['actor_user_id']) && (int) $entry['actor_user_id'] > 0
                    ? (int) $entry['actor_user_id']
                    : null,
                'actor_username'   => !empty($entry['actor_username'])
                    ? substr((string) $entry['actor_username'], 0, 100)
                    : null,
                'actor_name'       => !empty($entry['actor_name'])
                    ? substr((string) $entry['actor_name'], 0, 150)
                    : null,
                'action_type'      => substr(strtoupper(trim((string) $entry['action_type'])), 0, 50),
                'module'           => substr(strtolower(trim((string) $entry['module'])), 0, 80),
                'target_table'     => !empty($entry['target_table'])
                    ? substr((string) $entry['target_table'], 0, 64)
                    : null,
                'target_record_id' => $targetId,
                'description'      => isset($entry['description']) && $entry['description'] !== ''
                    ? (string) $entry['description']
                    : null,
                'old_values'       => $oldJson,
                'new_values'       => $newJson,
                'ip_address'       => substr(Security::clientIp(), 0, 45),
                'user_agent'       => $userAgent,
                'action_status'    => substr(strtoupper(trim((string) ($entry['action_status'] ?? 'SUCCESS'))), 0, 20),
            ]);
        } catch (PDOException|RuntimeException $exception) {
            // Never interrupt operational workflows if audit logging fails
        }
    }
}
