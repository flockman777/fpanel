<?php
declare(strict_types=1);
namespace Fpanel\Service;

/** Web Disk (WebDAV, port 2078) — on-demand, account-level basic auth. */
final class WebDisk
{
    private const HELPER = '/usr/local/sbin/fpanel-webdisk';
    public const HTPASSWD = '/etc/fpanel/webdisk.htpasswd';

    public static function available(): bool
    {
        return is_executable(self::HELPER);
    }

    public static function enabled(): bool
    {
        if (!self::available()) { return false; }
        $out = [];
        exec('sudo -n ' . escapeshellarg(self::HELPER) . ' status 2>&1', $out);
        return trim(implode('', $out)) === 'enabled';
    }

    public static function set(bool $on): array
    {
        $out = [];
        exec('sudo -n ' . escapeshellarg(self::HELPER) . ' ' . ($on ? 'enable' : 'disable') . ' 2>&1', $out, $rc);
        return $rc === 0 ? ['ok' => true, 'error' => null]
            : ['ok' => false, 'error' => trim(implode(' ', $out)) ?: 'Failed to change Web Disk state.'];
    }

    /** Add/update one account in the WebDAV htpasswd file (SHA-1, same as nginx). */
    public static function setUser(string $username, string $password): array
    {
        if (!preg_match('/^[a-zA-Z0-9._-]{1,32}$/', $username)) {
            return ['ok' => false, 'error' => 'Invalid username for Web Disk.'];
        }
        if (strlen($password) < 8) {
            return ['ok' => false, 'error' => 'Web Disk password must be at least 8 characters.'];
        }
        $hash = '{SHA}' . base64_encode(sha1($password, true));
        $file = self::HTPASSWD;
        $lines = is_file($file) ? (file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: []) : [];
        $out = [];
        foreach ($lines as $ln) {
            if (str_starts_with($ln, $username . ':')) { continue; }
            $out[] = $ln;
        }
        $out[] = $username . ':' . $hash;
        if (@file_put_contents($file, implode("\n", $out) . "\n") === false) {
            return ['ok' => false, 'error' => 'Cannot write ' . $file];
        }
        @chmod($file, 0640);
        @chgrp($file, 'www-data');
        return ['ok' => true, 'error' => null];
    }
}
