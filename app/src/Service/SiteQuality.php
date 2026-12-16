<?php
declare(strict_types=1);
namespace Fpanel\Service;

/** Site Quality Monitoring (on-demand): HTTP status, latency, TLS, redirects. */
final class SiteQuality
{
    /** @return array{domain:string,https:int,ms:int,http:int,tls_days:?int,error:?string,checked_at:string} */
    public static function check(string $domain): array
    {
        $start = microtime(true);
        $ctx = stream_context_create(['http' => ['timeout' => 8, 'ignore_errors' => true, 'follow_location' => 0],
                                      'ssl' => ['verify_peer' => true, 'verify_peer_name' => true, 'SNI_enabled' => true]]);
        $code = 0;
        $err  = null;
        $body = @file_get_contents('https://' . $domain . '/', false, $ctx);
        $ms = (int)round((microtime(true) - $start) * 1000);
        $lines = function_exists('http_get_last_response_headers') ? (http_get_last_response_headers() ?? []) : ($http_response_header ?? []);
        if (is_array($lines) && $lines !== []) {
            if (preg_match('#HTTP/\S+\s+(\d{3})#', (string)$lines[0], $m)) { $code = (int)$m[1]; }
        } elseif ($body === false) {
            $err = 'TLS/HTTP connection failed';
        }
        $http = 0;
        $ctx2 = stream_context_create(['http' => ['timeout' => 6, 'ignore_errors' => true, 'follow_location' => 0]]);
        @file_get_contents('http://' . $domain . '/', false, $ctx2);
        $l2 = function_exists('http_get_last_response_headers') ? (http_get_last_response_headers() ?? []) : ($http_response_header ?? []);
        if (is_array($l2) && $l2 !== [] && preg_match('#HTTP/\S+\s+(\d{3})#', (string)$l2[0], $m2)) { $http = (int)$m2[1]; }

        $tlsDays = null;
        foreach (['/etc/letsencrypt/live/' . $domain . '/cert.pem'] as $cert) {
            if (is_file($cert)) {
                $info = @openssl_x509_parse((string)file_get_contents($cert));
                $end  = is_array($info) ? (int)($info['validTo_time_t'] ?? 0) : 0;
                if ($end > 0) { $tlsDays = (int)floor(($end - time()) / 86400); }
            }
        }
        return ['domain' => $domain, 'https' => $code, 'http' => $http, 'ms' => $ms, 'tls_days' => $tlsDays,
                'error' => $err, 'checked_at' => gmdate('Y-m-d H:i:s')];
    }
}
