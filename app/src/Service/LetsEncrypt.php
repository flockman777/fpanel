<?php
declare(strict_types=1);
namespace Fpanel\Service;

/**
 * Per-domain Let's Encrypt certificates through the certbot webroot.
 *
 * certbot runs through sudo because it writes to /etc/letsencrypt. The
 * sudoers rules are written per argv0 so www-data does not get a root shell:
 * only the certbot binary itself is allowed. Every argument still comes from
 * the server (the domain name is validated first), never from the user.
 *
 * Let's Encrypt rate limit: 5 duplicate certificates per week. Daily
 * automatic renewal must therefore be avoided; renewal here only runs when
 * the certificate is genuinely near expiry or the user asked for it.
 */
final class LetsEncrypt
{
    public const LETSENCRYPT_DIR = '/etc/letsencrypt';
    public const LIVE_DIR        = '/etc/letsencrypt/live';
    public const WEBROOT         = '/var/www/acme/challenges';

    /**
     * Registration email for the Let's Encrypt account.
     *
     * Order: config `letsencrypt.email` (can come from the env var
     * FPANEL_LETSENCRYPT_EMAIL) → host of `app.base_url` → the domain being
     * certified. That way a fresh install works without configuration.
     */
    public static function registerEmail(string $forDomain = ''): string
    {
        $email = trim((string)\Fpanel\Support\Config::get('letsencrypt.email', ''));
        if ($email !== '') {
            return $email;
        }
        $host = (string)(parse_url((string)\Fpanel\Support\Config::get('app.base_url', ''), PHP_URL_HOST) ?: '');
        if ($host === '') {
            $host = $forDomain;
        }
        return $host !== '' ? 'admin@' . $host : 'admin@localhost';
    }

    /** Days before expiry when certbot is allowed to renew. */
    private const RENEW_WINDOW_DAYS = 30;

    public static function certName(string $domain): string
    {
        return $domain;
    }

    public static function fullchain(string $domain): string
    {
        return self::LIVE_DIR . '/' . self::certName($domain) . '/fullchain.pem';
    }

    public static function privkey(string $domain): string
    {
        return self::LIVE_DIR . '/' . self::certName($domain) . '/privkey.pem';
    }

    /**
     * Does a certificate for this domain already exist?
     *
     * /etc/letsencrypt/live is owned by root with mode 0700, so the panel
     * running as www-data cannot is_file() into it. Status is therefore read
     * through the certbot CLI, not through the filesystem.
     */
    public static function hasCert(string $domain): bool
    {
        return self::certInfo($domain) !== null;
    }

    /** Host names + validity from certbot. Null when there is no certificate yet. */
    public static function certInfo(string $domain): ?array
    {
        $name = self::certName($domain);
        if (!isset(self::$infoCache)) {
            self::$infoCache = self::readAll();
        }
        return self::$infoCache[$name] ?? null;
    }

    private static ?array $infoCache = null;

    /** @return array<string,array{hosts:array,days:?int,key_type:string,serial:string,expires_at:?string,expires_ts:?int,cert_path:string,key_path:string}> */
    private static function readAll(): array
    {
        $out = [];
        [$rc, $txt] = self::run(['certificates']);
        if ($rc !== 0) {
            return $out;
        }
        $cur = null;
        $blank = [
            'hosts' => [], 'days' => null, 'key_type' => '', 'serial' => '',
            'expires_at' => null, 'expires_ts' => null, 'cert_path' => '', 'key_path' => '',
        ];
        foreach (explode("\n", $txt) as $line) {
            $t = trim($line);
            if (str_starts_with($t, 'Certificate Name:')) {
                $cur = trim(substr($t, 18));
                $out[$cur] = $blank;
                continue;
            }
            if ($cur === null) {
                continue;
            }
            if (str_starts_with($t, 'Domains:')) {
                $out[$cur]['hosts'] = array_values(array_filter(array_map('trim', explode(' ', trim(substr($t, 9))))));
            } elseif (str_starts_with($t, 'Key Type:')) {
                $out[$cur]['key_type'] = trim(substr($t, 9));
            } elseif (str_starts_with($t, 'Serial Number:')) {
                $out[$cur]['serial'] = trim(substr($t, 14));
            } elseif (str_starts_with($t, 'Certificate Path:')) {
                $out[$cur]['cert_path'] = trim(substr($t, 17));
            } elseif (str_starts_with($t, 'Private Key Path:')) {
                $out[$cur]['key_path'] = trim(substr($t, 17));
            } elseif (str_starts_with($t, 'Expiry Date:')) {
                // certbot already computes it: "Expiry Date: 2026-12-27
                // 16:11:49+00:00 (VALID: 89 days)". Use that number; do not
                // re-parse the date (the format changes between versions).
                $raw = trim(substr($t, 12));
                if (preg_match('/\(VALID:\s*(\d+)\s*days?\)/i', $raw, $m)) {
                    $out[$cur]['days'] = (int)$m[1];
                }
                $datePart = trim((string)preg_replace('/\s*\(VALID:.*\)\s*$/i', '', $raw));
                $ts = strtotime($datePart);
                if ($ts !== false) {
                    $out[$cur]['expires_ts'] = $ts;
                    $out[$cur]['expires_at'] = gmdate('Y-m-d H:i:s', $ts);
                    if ($out[$cur]['days'] === null) {
                        $out[$cur]['days'] = (int)floor(($ts - time()) / 86400);
                    }
                }
            }
        }
        foreach ($out as $name => &$entry) {
            if ($entry['cert_path'] === '') {
                $entry['cert_path'] = self::LIVE_DIR . '/' . $name . '/fullchain.pem';
            }
            if ($entry['key_path'] === '') {
                $entry['key_path'] = self::LIVE_DIR . '/' . $name . '/privkey.pem';
            }
        }
        unset($entry);
        return $out;
    }

    /** Days left before expiry; null when there is no certificate. */
    public static function daysLeft(string $domain): ?int
    {
        $i = self::certInfo($domain);
        return $i === null ? null : $i['days'];
    }

    /**
     * Host names to include in the certificate: domain + www when DNS exists.
     * Hosts/www that do not resolve are skipped on purpose so issuance does not
     * fail entirely because of a subdomain that was never pointed here.
     */
    public static function hostsFor(string $domain): array
    {
        // www only joins when it has its own DNS. Otherwise issuance fails
        // entirely because one hostname cannot be verified.
        $hosts = [$domain];
        if (strpos($domain, 'www.') !== 0 && self::hostResolves('www.' . $domain)) {
            $hosts[] = 'www.' . $domain;
        }
        return $hosts;
    }

    public static function hostResolves(string $host): bool
    {
        $ip = @gethostbyname($host);
        return $ip !== $host && filter_var($ip, FILTER_VALIDATE_IP) !== false;
    }

    public static function validHost(string $host): bool
    {
        return (bool)preg_match(
            '/^(?=.{1,253}$)(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/i',
            $host
        );
    }

    /** certbot CLI flags for the panel default key type. */
    private static function keyTypeArgs(string $keyType): array
    {
        return match ($keyType) {
            'rsa-2048'   => ['--key-type', 'rsa', '--rsa-key-size', '2048'],
            'rsa-4096'   => ['--key-type', 'rsa', '--rsa-key-size', '4096'],
            'ecdsa-p384' => ['--key-type', 'ecdsa', '--elliptic-curve', 'secp384r1'],
            'ecdsa-p256' => ['--key-type', 'ecdsa', '--elliptic-curve', 'secp256r1'],
            default      => [],
        };
    }

    /**
     * Issue (or renew) a certificate for one or more host names.
     *
     * @param array<int,string> $hosts
     * @param string|null $keyType rsa-2048|rsa-4096|ecdsa-p384|ecdsa-p256|null
     * @return array{ok:bool,error:?string,msg:?string,days:?int}
     */
    public static function issueDomains(array $hosts, ?string $keyType = null, bool $force = false, ?string $certName = null): array
    {
        $clean = [];
        foreach ($hosts as $h) {
            $h = strtolower(trim((string)$h, " \t\n\r\0\x0B."));
            if (!self::validHost($h)) {
                return ['ok' => false, 'error' => 'Invalid domain name in certificate request.', 'msg' => null, 'days' => null];
            }
            if (!in_array($h, $clean, true)) {
                $clean[] = $h;
            }
        }
        if ($clean === []) {
            return ['ok' => false, 'error' => 'Choose at least one domain.', 'msg' => null, 'days' => null];
        }
        $primary = $clean[0];
        $name = $certName !== null && self::validHost($certName) ? $certName : $primary;
        $existing = self::certInfo($name);
        if ($existing !== null) {
            $days = $existing['days'];
            if (!$force && $days !== null && $days > self::RENEW_WINDOW_DAYS) {
                return [
                    'ok'    => true,
                    'error' => null,
                    'msg'   => 'Certificate is still valid for ' . $days . ' more days.',
                    'days'  => $days,
                ];
            }
        }

        $args = [
            'certonly',
            '--webroot', '--webroot-path', self::WEBROOT,
            '--cert-name', $name,
            '--non-interactive', '--agree-tos',
            '-m', self::registerEmail($primary),
            '--keep-until-expiring',
        ];
        // A new certificate honours the panel default key type. Renewing an
        // existing certificate keeps its current key to avoid certbot refusing
        // a key-type change.
        if ($existing === null && $keyType !== null && $keyType !== '') {
            foreach (self::keyTypeArgs($keyType) as $a) {
                $args[] = $a;
            }
        }
        foreach ($clean as $h) {
            $args[] = '-d';
            $args[] = $h;
        }
        if ($force) {
            $args[] = '--force-renewal';
        }

        [$rc, $out] = self::run($args);

        self::$infoCache = null;
        $info = self::certInfo($name);
        if ($rc === 0 && $info !== null) {
            return [
                'ok'    => true,
                'error' => null,
                'msg'   => 'Certificate issued for ' . implode(', ', $clean)
                    . ($info['days'] !== null ? ' (valid ' . $info['days'] . ' days)' : ''),
                'days'  => $info['days'],
            ];
        }

        return [
            'ok'    => false,
            'error' => self::explain($out),
            'msg'   => null,
            'days'  => null,
        ];
    }

    /**
     * Issue (or renew) a certificate for one domain (+ www when it resolves).
     *
     * @return array{ok:bool,error:?string,msg:?string,days:?int}
     */
    public static function issue(string $domain, bool $force = false, array $extraHosts = [], ?string $keyType = null): array
    {
        $hosts = self::hostsFor($domain);
        foreach ($extraHosts as $h) {
            if (is_string($h) && trim($h) !== '' && !in_array($h, $hosts, true)) {
                $hosts[] = $h;
            }
        }
        return self::issueDomains($hosts, $keyType, $force, self::certName($domain));
    }

    public static function remove(string $domain): array
    {
        // Do not use is_dir() on /etc/letsencrypt/live: that directory is mode
        // 0700 owned by root, so www-data always sees it as missing and the cert
        // would never be deleted. Status is read through the certbot listing.
        $name = self::certName($domain);
        if (self::certInfo($name) === null) {
            return ['ok' => true, 'error' => null];
        }
        [$rc, $out] = self::run([
            'delete', '--cert-name', $name, '--non-interactive',
        ]);
        self::$infoCache = null;
        return [
            'ok'    => $rc === 0,
            'error' => $rc === 0 ? null : 'certbot delete failed: ' . self::tail($out),
        ];
    }

    /**
     * Revoke + delete a domain certificate.
     * true means nothing is left for this domain in /etc/letsencrypt.
     */
    public static function revoke(string $domain): bool
    {
        $r = self::remove($domain);
        self::$infoCache = null; // status changed, do not use the old cache
        return ($r['ok'] ?? false) === true && self::certInfo($domain) === null;
    }

    /** Detailed certificate listing for the SSL/TLS Certificates page. */
    public static function issuedDetailed(): array
    {
        $out = [];
        foreach (self::readAll() as $name => $i) {
            $out[] = [
                'name'       => $name,
                'hosts'      => $i['hosts'],
                'days'       => $i['days'],
                'key_type'   => $i['key_type'],
                'serial'     => $i['serial'],
                'expires_at' => $i['expires_at'],
                'expires_ts' => $i['expires_ts'],
                'cert_path'  => $i['cert_path'],
                'key_path'   => $i['key_path'],
            ];
        }
        usort($out, static fn (array $a, array $b): int => strcmp($a['name'], $b['name']));
        return $out;
    }

    public static function issued(): array
    {
        $out = [];
        foreach (self::issuedDetailed() as $i) {
            $out[] = ['name' => $i['name'], 'days' => $i['days'], 'hosts' => $i['hosts']];
        }
        return $out;
    }

    /** Drop the cached certbot listing (used after a mutation in tests/actions). */
    public static function flushCache(): void
    {
        self::$infoCache = null;
    }

    /**
     * Run certbot through sudo and return [exitCode, output].
     */
    private static function run(array $args): array
    {
        $cmd = ['sudo', '-n', '/usr/bin/certbot'];
        foreach ($args as $a) {
            // The host name is already validated as a DNS label before it
            // gets here, but each argument is still quoted so no
            // option can collide with another file name.
            $cmd[] = $a;
        }
        $line = implode(' ', array_map(
            static fn (string $a): string => escapeshellarg($a),
            $cmd
        ));
        $out   = [];
        $rc    = 0;
        exec($line . ' 2>&1', $out, $rc);
        return [$rc, implode("\n", $out)];
    }

    /** Turn certbot output into a message the user can read. */
    private static function explain(string $out): string
    {
        if (str_contains($out, 'rate limit') || str_contains($out, 'too many certificates')) {
            return "Let's Encrypt rate limit reached for this domain. Try again in a few hours.";
        }
        if (str_contains($out, 'NXDOMAIN') || str_contains($out, 'Could not resolve') || str_contains($out, 'does not resolve')) {
            return 'This domain does not resolve to the server yet. Point the A record here first, then try again.';
        }
        if (str_contains($out, 'Timeout') || str_contains($out, 'timed out')) {
            return "The server did not answer Let's Encrypt. Make sure port 80 is open to the internet.";
        }
        if (str_contains($out, 'unauthorized') || str_contains($out, 'Invalid response')) {
            return "Let's Encrypt rejected the challenge for this domain. Make sure .well-known/acme-challenge is not blocked.";
        }
        if (str_contains($out, 'sudo')) {
            return 'The panel is not allowed to run certbot. Check /etc/sudoers.d/fpanel-certbot.';
        }
        return 'Issuance failed: ' . self::tail($out);
    }

    private static function tail(string $out, int $lines = 2): string
    {
        $l = array_values(array_filter(array_map('trim', explode("\n", $out))));
        return $l === [] ? 'no output' : implode(' / ', array_slice($l, -$lines));
    }
}
