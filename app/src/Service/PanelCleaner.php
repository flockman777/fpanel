<?php
declare(strict_types=1);
namespace Fpanel\Service;

/**
 * Panel Cleaner — on-demand housekeeping plus cache/panel junk cleanup.
 * Wraps Housekeeping (sessions, audit log, login attempts, old nginx logs,
 * temp uploads) and clears panel-side caches (compiled templates, pma tokens,
 * PHP opcache via FPM reload is NOT done here on purpose).
 */
final class PanelCleaner
{
    public static function dryRun(): array
    {
        $r = Housekeeping::make()->run(true);
        return $r;
    }

    public static function clean(): array
    {
        $r = Housekeeping::make()->run(false);
        $extra = ['panel_cache_files' => 0, 'pma_tokens' => 0];
        // Expired one-time phpMyAdmin tokens (files older than 12 hours).
        $pmaDir = '/var/lib/fpanel/pma';
        if (is_dir($pmaDir)) {
            foreach ((array)glob($pmaDir . '/*') as $f) {
                if (is_file($f) && (int)@filemtime($f) < time() - 12 * 3600) {
                    if (@unlink($f)) { $extra['pma_tokens']++; }
                }
            }
        }
        // Panel-side temp files (older than 1 hour).
        $tmp = '/srv/fpanel/var/tmp';
        if (is_dir($tmp)) {
            foreach ((array)glob($tmp . '/*') as $f) {
                if (is_file($f) && (int)@filemtime($f) < time() - 3600) {
                    if (@unlink($f)) { $extra['panel_cache_files']++; }
                }
            }
        }
        $r['extra'] = $extra;
        return $r;
    }
}
