<?php
declare(strict_types=1);
namespace Fpanel\Service;

/** FerretDB (MongoDB-compatible, SQLite backend) — status only. */
final class Ferret
{
    public static function running(): bool
    {
        $out = [];
        exec('systemctl is-active fpanel-ferretdb 2>/dev/null', $out);
        return trim(implode('', $out)) === 'active';
    }

    public static function version(): string
    {
        $out = [];
        @exec('/usr/local/bin/ferretdb1 --version 2>&1', $out);
        foreach ($out as $line) {
            if (preg_match('/version:\s*(\S+)/', $line, $m)) {
                return $m[1];
            }
        }
        return '';
    }
}
