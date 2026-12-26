<?php
declare(strict_types=1);
namespace Fpanel\Service;

use Fpanel\Database\Connection;
use Fpanel\Support\Audit;

/**
 * Billing overview + plan-change / invoice requests.
 *
 * The panel does not process payments itself; requests are stored for the
 * administrator and shown back to the user with their status.
 */
final class Billing
{
    public const KINDS = [
        'upgrade'   => 'Plan upgrade',
        'downgrade' => 'Plan downgrade',
        'invoice'   => 'Billing / invoice question',
        'other'     => 'Other',
    ];

    private static bool $ready = false;

    public static function ensureTables(): void
    {
        if (self::$ready) {
            return;
        }
        Connection::run(
            'CREATE TABLE IF NOT EXISTS billing_requests (
                id         INTEGER PRIMARY KEY,
                user_id    INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
                kind       TEXT NOT NULL DEFAULT \'other\',
                message    TEXT NOT NULL,
                status     TEXT NOT NULL DEFAULT \'open\',
                created_at TEXT NOT NULL DEFAULT (datetime(\'now\'))
            )'
        );
        Connection::run('CREATE INDEX IF NOT EXISTS ix_billing_requests_user ON billing_requests(user_id, id DESC)');
        self::$ready = true;
    }

    /** Current hosting package attached to the user, or null when unmanaged. */
    public static function packageFor(int $userId): ?array
    {
        $row = Connection::one(
            'SELECT p.* FROM users u JOIN packages p ON p.id = u.package_id WHERE u.id = :u',
            ['u' => $userId]
        );
        return $row === null ? null : $row;
    }

    /**
     * Resource allowances vs real current usage.
     *
     * @return array<int, array{label:string, used:string, max:string, pct:?int}>
     */
    public static function allowances(int $userId, ?array $package): array
    {
        $p = $package ?? [];
        $count = static function (string $sql) use ($userId): int {
            return (int)Connection::value($sql, ['u' => $userId]);
        };
        $disk = Stats::diskBytes($userId);
        $bw   = Stats::bandwidthBytes($userId);
        $maxDisk = isset($p['max_disk_mb']) ? (int)$p['max_disk_mb'] * 1048576 : null;
        $maxBw   = isset($p['max_bandwidth_mb']) ? (int)$p['max_bandwidth_mb'] * 1048576 : null;

        $num = static function (string $label, int $used, ?int $max): array {
            return [
                'label' => $label,
                'used'  => (string)$used,
                'max'   => $max === null ? 'Not set' : (string)$max,
                'pct'   => $max !== null && $max > 0 ? (int)min(100, round($used / $max * 100)) : null,
            ];
        };
        $bytes = static function (string $label, int $used, ?int $max): array {
            return [
                'label' => $label,
                'used'  => Stats::bytes($used),
                'max'   => $max === null ? 'Not set' : Stats::bytes($max),
                'pct'   => $max !== null && $max > 0 ? (int)min(100, round($used / $max * 100)) : null,
            ];
        };

        return [
            $num('Domains', Stats::usedDomains($userId), isset($p['max_domains']) ? (int)$p['max_domains'] : null),
            $num('Subdomains', $count('SELECT COUNT(*) FROM domains WHERE user_id = :u AND is_subdomain = 1'), isset($p['max_subdomains']) ? (int)$p['max_subdomains'] : null),
            $num('Databases', Stats::usedDatabases($userId), isset($p['max_databases']) ? (int)$p['max_databases'] : null),
            $num('Applications', Stats::usedApps($userId), isset($p['max_apps']) ? (int)$p['max_apps'] : null),
            $num('WordPress sites', Stats::usedWpSites($userId), isset($p['max_wp_sites']) ? (int)$p['max_wp_sites'] : null),
            $num('Cron jobs', $count('SELECT COUNT(*) FROM cron_jobs WHERE user_id = :u'), isset($p['max_cron']) ? (int)$p['max_cron'] : null),
            $bytes('Disk', $disk, $maxDisk),
            $bytes('Bandwidth', $bw, $maxBw),
        ];
    }

    /** @return array<int, array<string, mixed>> */
    public static function requestsFor(int $userId): array
    {
        self::ensureTables();
        return Connection::all(
            'SELECT id, kind, message, status, created_at FROM billing_requests WHERE user_id = :u ORDER BY id DESC',
            ['u' => $userId]
        );
    }

    /** @return array{ok:bool, message:string} */
    public static function createRequest(int $userId, string $username, string $kind, string $message, string $ip = ''): array
    {
        self::ensureTables();
        if (!isset(self::KINDS[$kind])) {
            return ['ok' => false, 'message' => 'Choose a valid request type.'];
        }
        $message = trim($message);
        if (mb_strlen($message) < 5) {
            return ['ok' => false, 'message' => 'Write a short message (at least 5 characters).'];
        }
        if (mb_strlen($message) > 2000) {
            return ['ok' => false, 'message' => 'The message is too long (maximum 2,000 characters).'];
        }
        $id = Connection::insert('billing_requests', [
            'user_id'    => $userId,
            'kind'       => $kind,
            'message'    => $message,
            'status'     => 'open',
            'created_at' => gmdate('Y-m-d H:i:s'),
        ]);
        Audit::log('billing.request.create', $userId, $username, 'billing_request', $id, $ip, 'ok', ['kind' => $kind]);
        return ['ok' => true, 'message' => 'Request sent. The administrator will review it shortly.'];
    }
}
