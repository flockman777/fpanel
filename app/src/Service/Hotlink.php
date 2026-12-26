<?php
declare(strict_types=1);
namespace Fpanel\Service;

use Fpanel\Database\Connection;
use Fpanel\Support\Audit;

/** Hotlink Protection per-domain settings. */
final class Hotlink
{
    public const DEFAULT_EXT = 'jpg,jpeg,gif,png,bmp';

    public static function forDomain(int $domainId): array
    {
        try {
            $row = Connection::one('SELECT * FROM hotlink_settings WHERE domain_id = :d', ['d' => $domainId]);
        } catch (\Throwable $e) {
            $row = null;
        }
        return [
            'urls'         => (string)($row['urls'] ?? ''),
            'extensions'   => (string)($row['extensions'] ?? self::DEFAULT_EXT),
            'allow_direct' => (int)($row['allow_direct'] ?? 0),
            'redirect_url' => (string)($row['redirect_url'] ?? ''),
        ];
    }

    /** @return array{ok:bool,error?:?string} */
    public static function save(int $userId, int $domainId, string $urls, string $extensions,
                                bool $allowDirect, string $redirectUrl): array
    {
        $d = Connection::one('SELECT * FROM domains WHERE id = :i AND user_id = :u', ['i' => $domainId, 'u' => $userId]);
        if ($d === null) {
            return ['ok' => false, 'error' => 'Domain not found.'];
        }
        $cleanUrls = [];
        foreach (preg_split('/\r\n|\r|\n/', $urls) ?: [] as $line) {
            $line = trim($line);
            if ($line === '') { continue; }
            if (!preg_match('#^https?://[A-Za-z0-9.-]+(?::[0-9]{1,5})?(?:/[A-Za-z0-9._~%!$&\'()*+,;=:@/-]*)?$#i', $line)
                && !preg_match('/^[A-Za-z0-9.-]+\.[A-Za-z]{2,}$/', $line)) {
                return ['ok' => false, 'error' => 'Allowed URLs must be domain names or http(s) URLs: ' . $line];
            }
            $cleanUrls[] = $line;
            if (count($cleanUrls) >= 60) { break; }
        }
        $exts = [];
        foreach (preg_split('/[\s,]+/', strtolower($extensions)) ?: [] as $ext) {
            $ext = ltrim(trim($ext), '.');
            if ($ext === '') { continue; }
            if (!preg_match('/^[a-z0-9]{1,12}$/', $ext)) {
                return ['ok' => false, 'error' => 'Extensions may only contain letters and digits (e.g. jpg,png,gif).'];
            }
            $exts[$ext] = true;
        }
        if ($exts === []) {
            $exts = array_fill_keys(explode(',', self::DEFAULT_EXT), true);
        }
        $extStr = implode(',', array_keys($exts));
        $redirectUrl = trim($redirectUrl);
        if ($redirectUrl !== '' && !filter_var($redirectUrl, FILTER_VALIDATE_URL)) {
            return ['ok' => false, 'error' => 'Redirect URL must be a full http:// or https:// URL.'];
        }
        if (strlen($redirectUrl) > 500) {
            return ['ok' => false, 'error' => 'Redirect URL is too long.'];
        }
        Connection::run(
            'INSERT INTO hotlink_settings (domain_id, urls, extensions, allow_direct, redirect_url, updated_at)
             VALUES (:d, :u, :e, :a, :r, datetime(\'now\'))
             ON CONFLICT(domain_id) DO UPDATE SET urls = excluded.urls, extensions = excluded.extensions,
               allow_direct = excluded.allow_direct, redirect_url = excluded.redirect_url, updated_at = excluded.updated_at',
            ['d' => $domainId, 'u' => implode("\n", $cleanUrls), 'e' => $extStr,
             'a' => $allowDirect ? 1 : 0, 'r' => $redirectUrl]
        );
        try {
            $username = (string)Connection::value('SELECT username FROM users WHERE id = :i', ['i' => $userId]);
            DomainManager::rebuildFor($username, $d);
        } catch (\Throwable $e) {
            return ['ok' => false, 'error' => 'Settings saved, but nginx reload failed: ' . $e->getMessage()];
        }
        Audit::log('hotlink.save', $userId, '', 'domain', $domainId, '', 'ok', ['ext' => $extStr]);
        return ['ok' => true, 'error' => null];
    }

    /** Build the valid_referers list from configured URLs. */
    public static function refererHosts(string $urls): array
    {
        $hosts = [];
        foreach (preg_split('/\r\n|\r|\n/', $urls) ?: [] as $line) {
            $line = trim($line);
            if ($line === '') { continue; }
            $h = parse_url(str_contains($line, '://') ? $line : 'http://' . $line, PHP_URL_HOST);
            if (is_string($h) && preg_match('/^[A-Za-z0-9.*-]+$/', $h)) {
                $hosts[$h] = true;
            }
        }
        return array_keys($hosts);
    }
}
