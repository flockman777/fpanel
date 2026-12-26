<?php
declare(strict_types=1);
namespace Fpanel\Service;

/** Custom error pages per domain (cPanel: Advanced > Error Pages). */
final class ErrorPages
{
    public const PAGES = ['400' => '400.html', '401' => '401.html', '403' => '403.html', '404' => '404.html', '500' => '500.html', '50x' => '50x.html'];

    public static function read(string $username, array $domain, string $key): ?string
    {
        $f = self::path($domain, $key);
        if ($f === null) { return null; }
        if (!is_file($f)) {
            return self::defaultHtml((string)$domain['name'], $key);
        }
        $body = @file_get_contents($f);
        return $body === false ? null : (string)$body;
    }

    public static function save(string $username, array $domain, string $key, string $html): array
    {
        $f = self::path($domain, $key);
        if ($f === null) { return ['ok' => false, 'error' => 'Unknown page.']; }
        if (strlen($html) > 200000) { return ['ok' => false, 'error' => 'Page too large (max 200 KB).']; }
        if (@file_put_contents($f, $html) === false) {
            return ['ok' => false, 'error' => 'Cannot write ' . $f];
        }
        @chown($f, 'www-data');
        @chmod($f, 0644);
        return ['ok' => true, 'error' => null];
    }

    private static function path(array $domain, string $key): ?string
    {
        if (!isset(self::PAGES[$key])) { return null; }
        return rtrim((string)$domain['docroot'], '/') . '/' . self::PAGES[$key];
    }

    public static function defaultHtml(string $domain, string $key): string
    {
        $title = in_array($key, ['50x', '500'], true) ? 'Server error' : ('Error ' . $key);
        $msg   = $key === '404' ? 'The page you requested was not found.' : ($key === '403' ? 'You do not have permission to view this page.' : ($key === '400' ? 'Bad request.' : ($key === '401' ? 'Authorization required.' : 'Something went wrong on the server.')));
        $d = htmlspecialchars($domain, ENT_QUOTES);
        return "<!doctype html>\n<html><head><meta charset=\"utf-8\"><title>{$title} — {$d}</title>\n"
             . "<style>body{font-family:system-ui,sans-serif;display:grid;place-items:center;min-height:100vh;margin:0;background:#f6f8fa;color:#22303c}"
             . "main{text-align:center;padding:32px}h1{font-size:56px;margin:0;color:#0d9488}p{color:#5b6b7a}</style></head>\n"
             . "<body><main><h1>{$key}</h1><p>{$msg}</p><p><small>{$d}</small></p></main></body></html>\n";
    }
}
