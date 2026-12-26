<?php
declare(strict_types=1);
namespace Fpanel\Service;

use Fpanel\Database\Connection;

/**
 * Per-domain HTTP security headers. Values are validated against a strict
 * whitelist and written into the domain's nginx vhost (no .htaccess needed;
 * this server runs nginx, which ignores .htaccess).
 */
final class SecurityHeaders
{
    public const DEFS = [
        'x_frame_options' => [
            'label' => 'X-Frame-Options',
            'header' => 'X-Frame-Options',
            'desc' => 'Prevents clickjacking by controlling whether this page can be embedded in frames on other sites.',
            'type' => 'select',
            'options' => ['SAMEORIGIN', 'DENY'],
            'default' => 'SAMEORIGIN',
        ],
        'x_content_type_options' => [
            'label' => 'X-Content-Type-Options',
            'header' => 'X-Content-Type-Options',
            'desc' => 'Stops browsers from MIME-sniffing a response away from the declared content-type.',
            'type' => 'text',
            'default' => 'nosniff',
            'fixed' => true,
            'pattern' => '/^nosniff$/',
        ],
        'x_xss_protection' => [
            'label' => 'X-XSS-Protection',
            'header' => 'X-XSS-Protection',
            'desc' => 'Legacy XSS filter for older browsers. Modern browsers rely on CSP instead.',
            'type' => 'select',
            'options' => ['1; mode=block', '1', '0'],
            'default' => '1; mode=block',
        ],
        'referrer_policy' => [
            'label' => 'Referrer-Policy',
            'header' => 'Referrer-Policy',
            'desc' => 'Controls how much referrer information is included when following links to other sites.',
            'type' => 'select',
            'options' => ['strict-origin-when-cross-origin', 'no-referrer', 'same-origin', 'strict-origin', 'no-referrer-when-downgrade', 'origin'],
            'default' => 'strict-origin-when-cross-origin',
        ],
        'permissions_policy' => [
            'label' => 'Permissions-Policy',
            'header' => 'Permissions-Policy',
            'desc' => 'Restricts browser features (camera, microphone, geolocation, etc.) the page can access.',
            'type' => 'text',
            'default' => 'geolocation=(), microphone=(), camera=()',
            'pattern' => '/^[A-Za-z0-9_=(),: .*\/-]{0,400}$/',
        ],
        'content_security_policy' => [
            'label' => 'Content-Security-Policy',
            'header' => 'Content-Security-Policy',
            'desc' => 'Whitelist of allowed content sources. A strict CSP can break apps that use inline scripts or external CDNs — test carefully.',
            'type' => 'textarea',
            'default' => "default-src 'self'; script-src 'self' 'unsafe-inline'; style-src 'self' 'unsafe-inline'; img-src 'self' data: https:;",
            'pattern' => '/^[A-Za-z0-9 _=(),:.;\'*\/+&?#~%-]{0,1200}$/',
            'warn' => 'May break complex apps',
        ],
        'strict_transport_security' => [
            'label' => 'Strict-Transport-Security (HSTS)',
            'header' => 'Strict-Transport-Security',
            'desc' => 'Forces browsers to use HTTPS for the specified duration. Once set, browsers will refuse HTTP connections. Only enable on domains with a valid SSL certificate.',
            'type' => 'select',
            'options' => ['max-age=31536000; includeSubDomains', 'max-age=31536000', 'max-age=15552000; includeSubDomains', 'max-age=63072000; includeSubDomains; preload'],
            'default' => 'max-age=31536000; includeSubDomains',
            'https_only' => true,
            'warn' => 'Requires active SSL — cannot be undone until max-age expires',
        ],
    ];

    private static bool $ready = false;

    public static function ensureTable(): void
    {
        if (self::$ready) {
            return;
        }
        Connection::run(
            "CREATE TABLE IF NOT EXISTS domain_security_headers (
                domain_id    INTEGER PRIMARY KEY REFERENCES domains(id) ON DELETE CASCADE,
                enabled_json TEXT NOT NULL DEFAULT '[]',
                values_json  TEXT NOT NULL DEFAULT '{}',
                updated_at   TEXT NOT NULL DEFAULT (datetime('now'))
            )"
        );
        self::$ready = true;
    }

    /** @return array{enabled:array<string,bool>,values:array<string,string>} */
    public static function defaults(): array
    {
        $enabled = [];
        $values = [];
        foreach (self::DEFS as $key => $def) {
            $enabled[$key] = false;
            $values[$key] = $def['default'];
        }
        return ['enabled' => $enabled, 'values' => $values];
    }

    /** @return array{enabled:array<string,bool>,values:array<string,string>} */
    private static function decode(?string $enabledJson, ?string $valuesJson): array
    {
        $cfg = self::defaults();
        $en = json_decode((string)$enabledJson, true);
        if (is_array($en)) {
            foreach ($en as $k) {
                if (isset($cfg['enabled'][$k])) {
                    $cfg['enabled'][$k] = true;
                }
            }
        }
        $vals = json_decode((string)$valuesJson, true);
        if (is_array($vals)) {
            foreach ($cfg['values'] as $k => $v) {
                if (isset($vals[$k]) && is_string($vals[$k])) {
                    $cfg['values'][$k] = $vals[$k];
                }
            }
        }
        return $cfg;
    }

    /** @return array{enabled:array<string,bool>,values:array<string,string>} */
    public static function forDomain(int $domainId): array
    {
        self::ensureTable();
        $row = Connection::one('SELECT enabled_json, values_json FROM domain_security_headers WHERE domain_id = :d', ['d' => $domainId]);
        return $row === null ? self::defaults() : self::decode((string)$row['enabled_json'], (string)$row['values_json']);
    }

    /** @return array{enabled:array<string,bool>,values:array<string,string>} */
    public static function forDomainName(string $domain): array
    {
        self::ensureTable();
        $row = Connection::one(
            'SELECT h.enabled_json, h.values_json FROM domain_security_headers h
               JOIN domains d ON d.id = h.domain_id WHERE d.name = :n LIMIT 1',
            ['n' => $domain]
        );
        return $row === null ? self::defaults() : self::decode((string)$row['enabled_json'], (string)$row['values_json']);
    }

    public static function cleanValue(string $key, string $value): string
    {
        $def = self::DEFS[$key] ?? null;
        if ($def === null) {
            return '';
        }
        $value = trim(str_replace(["\r", "\n", "\0"], ' ', $value));
        if (($def['type'] ?? 'text') === 'select') {
            return in_array($value, (array)$def['options'], true) ? $value : (string)$def['default'];
        }
        if (!empty($def['fixed'])) {
            return (string)$def['default'];
        }
        if (isset($def['pattern']) && preg_match((string)$def['pattern'], $value) !== 1) {
            return '';
        }
        return $value === '' ? (string)$def['default'] : $value;
    }

    /**
     * @param array<string,mixed> $input  expected: enabled[key]=1, value[key]=string
     * @return array{ok:bool,error:?string}
     */
    public static function save(int $userId, int $domainId, array $input): array
    {
        self::ensureTable();
        $d = Connection::one('SELECT * FROM domains WHERE id = :i AND user_id = :u', ['i' => $domainId, 'u' => $userId]);
        if ($d === null) {
            return ['ok' => false, 'error' => 'Domain not found.'];
        }
        $enabled = [];
        $values = [];
        foreach (self::DEFS as $key => $def) {
            $raw = (string)($input['value'][$key] ?? $def['default']);
            $clean = self::cleanValue($key, $raw);
            if ($raw !== '' && $clean === '') {
                return ['ok' => false, 'error' => $def['label'] . ': the value contains characters that are not allowed.'];
            }
            $values[$key] = $clean;
            if (!empty($input['enabled'][$key])) {
                $enabled[] = $key;
            }
        }
        $enabledJson = json_encode($enabled);
        $valuesJson  = json_encode($values);
        Connection::run(
            "INSERT INTO domain_security_headers (domain_id, enabled_json, values_json, updated_at)
             VALUES (:d, :e, :v, datetime('now'))
             ON CONFLICT(domain_id) DO UPDATE SET enabled_json = excluded.enabled_json,
                values_json = excluded.values_json, updated_at = excluded.updated_at",
            ['d' => $domainId, 'e' => $enabledJson, 'v' => $valuesJson]
        );
        try {
            $user = Connection::one('SELECT username FROM users WHERE id = :i', ['i' => $userId]);
            DomainManager::rebuildFor((string)($user['username'] ?? ''), $d);
        } catch (\Throwable $e) {
            return ['ok' => false, 'error' => $e->getMessage()];
        }
        return ['ok' => true, 'error' => null];
    }

    /** @return array{ok:bool,error:?string} */
    public static function remove(int $userId, int $domainId): array
    {
        self::ensureTable();
        $d = Connection::one('SELECT * FROM domains WHERE id = :i AND user_id = :u', ['i' => $domainId, 'u' => $userId]);
        if ($d === null) {
            return ['ok' => false, 'error' => 'Domain not found.'];
        }
        Connection::run('DELETE FROM domain_security_headers WHERE domain_id = :d', ['d' => $domainId]);
        try {
            $user = Connection::one('SELECT username FROM users WHERE id = :i', ['i' => $userId]);
            DomainManager::rebuildFor((string)($user['username'] ?? ''), $d);
        } catch (\Throwable $e) {
            return ['ok' => false, 'error' => $e->getMessage()];
        }
        return ['ok' => true, 'error' => null];
    }

    /**
     * Enabled headers with their validated values.
     * @return array<string,array{label:string,header:string,value:string}>
     */
    public static function enabledHeaders(array $cfg): array
    {
        $out = [];
        foreach (self::DEFS as $key => $def) {
            if (empty($cfg['enabled'][$key])) {
                continue;
            }
            $val = self::cleanValue($key, (string)($cfg['values'][$key] ?? $def['default']));
            if ($val === '') {
                continue;
            }
            $out[$key] = ['label' => $def['label'], 'header' => $def['header'], 'value' => $val];
        }
        return $out;
    }

    public static function activeCount(array $cfg): int
    {
        return count(self::enabledHeaders($cfg));
    }

    public static function nginxLine(string $header, string $value): string
    {
        // The header name comes from DEFS and the value is whitelisted above.
        return 'add_header ' . $header . ' "' . $value . '" always;';
    }
}
