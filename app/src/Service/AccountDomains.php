<?php
declare(strict_types=1);
namespace Fpanel\Service;

use Fpanel\Database\Connection;

/**
 * Domain list helpers shared by the Exclusive pages.
 *
 * cPanel shows domains with a type badge: MAIN, ADDON or SUB. FPanel stores
 * the main/addon difference implicitly (the oldest non-subdomain row is the
 * main domain), so it is derived here.
 */
final class AccountDomains
{
    /**
     * @return array<int,array<string,mixed>> rows with: id, name, type, docroot, php_version,
     *   is_subdomain, parent_domain, kind (MAIN|ADDON|SUB), ssl_live, plus feature flags
     */
    public static function forUser(int $userId): array
    {
        $rows = Connection::all(
            'SELECT d.id, d.name, d.type, d.docroot, d.php_version, d.is_subdomain, d.parent_domain,
                    d.ssl_status, d.created_at,
                    CASE WHEN f.domain_id IS NULL THEN 1 ELSE f.force_https END AS force_https,
                    COALESCE(f.csp, 0) AS csp,
                    COALESCE(f.hotlink, 0) AS hotlink,
                    COALESCE(f.xmlrpc_block, 0) AS xmlrpc_block,
                    COALESCE(f.autoindex, 0) AS autoindex,
                    COALESCE(f.page_cache, 0) AS page_cache,
                    COALESCE(f.modsec, 0) AS modsec
               FROM domains d
               LEFT JOIN domain_features f ON f.domain_id = d.id
              WHERE d.user_id = :u
              ORDER BY d.name COLLATE NOCASE',
            ['u' => $userId]
        );
        self::decorate($rows);
        return $rows;
    }

    /** @param array<int,array<string,mixed>> $rows */
    private static function decorate(array &$rows): void
    {
        $primaryId = null;
        foreach ($rows as $r) {
            if ((int)$r['is_subdomain'] === 0 && empty($r['parent_domain'])) {
                $id = (int)$r['id'];
                if ($primaryId === null || $id < $primaryId) {
                    $primaryId = $id;
                }
            }
        }
        foreach ($rows as &$r) {
            $isSub = (int)$r['is_subdomain'] === 1 || !empty($r['parent_domain']);
            if ($isSub) {
                $r['kind'] = 'SUB';
            } elseif ((int)$r['id'] === $primaryId) {
                $r['kind'] = 'MAIN';
            } else {
                $r['kind'] = 'ADDON';
            }
            $r['ssl_live'] = LetsEncrypt::hasCert((string)$r['name']);
        }
        unset($r);
    }

    /** @return array<string,mixed>|null one domain owned by the user */
    public static function find(int $userId, int $domainId): ?array
    {
        $row = Connection::one(
            'SELECT * FROM domains WHERE id = :i AND user_id = :u',
            ['i' => $domainId, 'u' => $userId]
        );
        return $row === null ? null : $row;
    }
}
