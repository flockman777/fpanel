<?php
declare(strict_types=1);
namespace Fpanel\Service;

/**
 * Advanced tools: Track DNS (lookup), MIME types, custom error pages,
 * Apache-handler equivalents for nginx. All small text files / lookups,
 * no daemons.
 */
final class Advanced
{
    public const MIME_CONF = '/var/lib/fpanel/mime-types.conf';
    public const ERROR_DIR = '/etc/nginx/fpanel-error-pages';

    /** DNS lookup for Track DNS: A/AAAA/MX/NS/CNAME/TXT + whois-lite. */
    public static function lookup(string $host): array
    {
        $host = strtolower(trim($host));
        $host = rtrim($host, '.');
        if ($host === '' || !preg_match('/^[a-z0-9]([a-z0-9.-]*[a-z0-9])?$/', $host)) {
            return ['ok' => false, 'error' => 'Enter a valid hostname.'];
        }
        $out = ['ok' => true, 'host' => $host, 'A' => [], 'AAAA' => [], 'MX' => [], 'NS' => [], 'CNAME' => [], 'TXT' => [], 'error' => null];
        $a = @gethostbynamel($host);
        $out['A'] = is_array($a) ? $a : [];
        $rec = @dns_get_record($host, DNS_AAAA | DNS_MX | DNS_NS | DNS_CNAME | DNS_TXT);
        if (is_array($rec)) {
            foreach ($rec as $r) {
                $t = (string)($r['type'] ?? '');
                if ($t === 'AAAA') { $out['AAAA'][] = (string)$r['ipv6']; }
                elseif ($t === 'MX') { $out['MX'][] = (int)$r['pri'] . ' ' . (string)$r['target']; }
                elseif ($t === 'NS') { $out['NS'][] = (string)$r['target']; }
                elseif ($t === 'CNAME') { $out['CNAME'][] = (string)$r['target']; }
                elseif ($t === 'TXT') { $out['TXT'][] = implode('', (array)($r['txt'] ?? [$r['txt'] ?? ''])); }
            }
        }
        $out['ptr'] = @gethostbyaddr($out['A'][0] ?? '') ?: '';
        return $out;
    }

    /** Default nginx MIME types (a small, readable subset stored by the panel). */
    public static function mimeTypes(): array
    {
        $base = [
            'text/html' => 'html htm shtml', 'text/css' => 'css', 'text/plain' => 'txt',
            'text/xml' => 'xml', 'application/json' => 'json', 'application/javascript' => 'js mjs',
            'application/pdf' => 'pdf', 'application/zip' => 'zip', 'application/gzip' => 'gz',
            'application/x-tar' => 'tar', 'image/png' => 'png', 'image/jpeg' => 'jpg jpeg',
            'image/gif' => 'gif', 'image/webp' => 'webp', 'image/svg+xml' => 'svg',
            'image/x-icon' => 'ico', 'font/woff2' => 'woff2', 'font/woff' => 'woff',
            'font/ttf' => 'ttf', 'application/wasm' => 'wasm', 'audio/mpeg' => 'mp3',
            'video/mp4' => 'mp4', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 'docx',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' => 'xlsx',
        ];
        if (is_file(self::MIME_CONF)) {
            foreach (file(self::MIME_CONF, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
                $line = trim($line);
                if ($line === '' || $line[0] === '#' || !preg_match('/^(\S+)\s+(.+)$/', $line, $m)) { continue; }
                $base[$m[1]] = trim($m[2]);
            }
        }
        ksort($base);
        return $base;
    }

    public static function saveMimeTypes(array $map): array
    {
        $out = "# Managed by FPanel — MIME types (nginx types block)\n";
        foreach ($map as $type => $ext) {
            $type = trim((string)$type);
            $ext  = trim((string)$ext);
            if (!preg_match('#^[A-Za-z0-9.+-]+/[A-Za-z0-9.+-]+$#', $type)) { continue; }
            if (!preg_match('/^[a-z0-9 ]+$/', $ext)) { continue; }
            $out .= $type . ' ' . $ext . ";\n";
        }
        if (@file_put_contents(self::MIME_CONF, $out) === false) {
            return ['ok' => false, 'error' => 'Cannot write ' . self::MIME_CONF];
        }
        @chmod(self::MIME_CONF, 0644);
        return ['ok' => true, 'error' => null];
    }
}
