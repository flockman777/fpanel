<?php
declare(strict_types=1);
namespace Fpanel\Service;

/**
 * Homepage feature catalog, arranged like the reference cPanel layout.
 *
 * `href`   = REAL route. '#' means the feature is on the roadmap and not
 *            implemented yet; the dashboard renders those with a Segera badge.
 * `soon`   = true when the tile has no working page behind it yet.
 * `oss`    = the OSS product/stack that powers the tile (documentation only).
 * `requires` = package resource key; null = always available.
 */
final class Catalog
{
    public const CATEGORIES = [
        // ---- 1. Exclusive For FPanel Customers --------------------------
        ['key' => 'cat.exclusive', 'icon' => 'badge-check', 'tiles' => [
            ['tile' => 'tile.letsEncrypt',     'icon' => 'lock',              'href' => '/domains',         'requires' => 'domain'],
            ['tile' => 'tile.speedBooster',    'icon' => 'gauge',             'href' => '#',                'requires' => null, 'soon' => true,  'oss' => 'nginx fastcgi/proxy cache'],
            ['tile' => 'tile.wpAccelerator',   'icon' => 'rocket',            'href' => '#',                'requires' => null, 'soon' => true,  'oss' => 'object cache (redis) + nginx'],
            ['tile' => 'tile.redis',           'icon' => 'database-zap',      'href' => '#',                'requires' => null, 'soon' => true,  'oss' => 'redis / valkey'],
            ['tile' => 'tile.valkey',          'icon' => 'database-zap',      'href' => '#',                'requires' => null, 'soon' => true,  'oss' => 'valkey (BSD)'],
            ['tile' => 'tile.memcached',       'icon' => 'memory-stick',      'href' => '#',                'requires' => null, 'soon' => true,  'oss' => 'memcached'],
            ['tile' => 'tile.mongodb',         'icon' => 'leaf',              'href' => '#',                'requires' => null, 'soon' => true,  'oss' => 'mongodb (SSPL) / ferretdb'],
            ['tile' => 'tile.postgresql',      'icon' => 'database',          'href' => '#',                'requires' => null, 'soon' => true,  'oss' => 'postgresql'],
            ['tile' => 'tile.nginxCache',      'icon' => 'zap',               'href' => '#',                'requires' => null, 'soon' => true,  'oss' => 'nginx proxy_cache'],
            ['tile' => 'tile.panelCleaner',    'icon' => 'brush',             'href' => '#',                'requires' => null, 'soon' => true,  'oss' => 'housekeeping job'],
            ['tile' => 'tile.xmlrpc',          'icon' => 'code-xml',          'href' => '#',                'requires' => null, 'soon' => true,  'oss' => 'wp-config filter'],
            ['tile' => 'tile.csp',             'icon' => 'shield-check',      'href' => '#',                'requires' => null, 'soon' => true,  'oss' => 'nginx CSP header'],
            ['tile' => 'tile.forceHttps',      'icon' => 'lock-keyhole',      'href' => '#',                'requires' => null, 'soon' => true,  'oss' => 'vhost 301'],
            ['tile' => 'tile.gitDeploy',       'icon' => 'git-branch',        'href' => '#',                'requires' => null, 'soon' => true,  'oss' => 'git post-receive hook'],
            ['tile' => 'tile.howToSsh',        'icon' => 'terminal',          'href' => '/security',        'requires' => null],
            ['tile' => 'tile.documentation',   'icon' => 'book-open',         'href' => '/security',        'requires' => null],
            ['tile' => 'tile.serverStatus',    'icon' => 'activity',          'href' => '/usage',           'requires' => null],
        ]],

        // ---- 2. Software ------------------------------------------------
        ['key' => 'cat.software2', 'icon' => 'package', 'tiles' => [
            ['tile' => 'tile.wpManager',  'icon' => 'panels-top-left', 'href' => '/wordpress', 'requires' => null],
            ['tile' => 'tile.fpanelApps', 'icon' => 'boxes',           'href' => '#',          'requires' => null, 'soon' => true],
        ]],

        // ---- 3. Programming Language ------------------------------------
        ['key' => 'cat.lang', 'icon' => 'code', 'tiles' => [
            ['tile' => 'tile.runtimeManager', 'icon' => 'container',    'href' => '#',          'requires' => null, 'soon' => true,  'oss' => 'systemd units per app'],
            ['tile' => 'tile.nodejs',         'icon' => 'hexagon',      'href' => '/apps',      'requires' => null],
            ['tile' => 'tile.bun',            'icon' => 'hexagon',      'href' => '#',          'requires' => null, 'soon' => true],
            ['tile' => 'tile.deno',           'icon' => 'hexagon',      'href' => '#',          'requires' => null, 'soon' => true],
            ['tile' => 'tile.python',         'icon' => 'hexagon',      'href' => '/apps',      'requires' => null],
            ['tile' => 'tile.ruby',           'icon' => 'hexagon',      'href' => '#',          'requires' => null, 'soon' => true],
            ['tile' => 'tile.go',             'icon' => 'hexagon',      'href' => '#',          'requires' => null, 'soon' => true],
            ['tile' => 'tile.rust',           'icon' => 'hexagon',      'href' => '#',          'requires' => null, 'soon' => true],
            ['tile' => 'tile.multiphp',       'icon' => 'layers',       'href' => '/multiphp',  'requires' => 'php'],
            ['tile' => 'tile.pear',           'icon' => 'package-open', 'href' => '#',          'requires' => 'php', 'soon' => true],
            ['tile' => 'tile.phpSelector',    'icon' => 'file-code',    'href' => '/php-extensions', 'requires' => 'php'],
            ['tile' => 'tile.nodeSetup',      'icon' => 'box',          'href' => '/apps',      'requires' => null],
            ['tile' => 'tile.rubySetup',      'icon' => 'box',          'href' => '#',          'requires' => null, 'soon' => true],
            ['tile' => 'tile.pythonSetup',    'icon' => 'box',          'href' => '/apps',      'requires' => null],
        ]],

        // ---- 4. Domains -------------------------------------------------
        ['key' => 'cat.domains', 'icon' => 'globe', 'tiles' => [
            ['tile' => 'tile.domains',     'icon' => 'globe',       'href' => '/domains',   'requires' => 'domain'],
            ['tile' => 'tile.redirects',   'icon' => 'shuffle',     'href' => '/domains',   'requires' => 'domain'],
            ['tile' => 'tile.zoneEditor',  'icon' => 'list',        'href' => '#',          'requires' => 'domain', 'soon' => true],
            ['tile' => 'tile.dynamicDns',  'icon' => 'refresh-cw',  'href' => '#',          'requires' => 'domain', 'soon' => true],
        ]],

        // ---- 5. Files ---------------------------------------------------
        ['key' => 'cat.files', 'icon' => 'folder-open', 'tiles' => [
            ['tile' => 'tile.fileManager',      'icon' => 'folder-cog',   'href' => '/files',     'requires' => null],
            ['tile' => 'tile.directoryPrivacy', 'icon' => 'lock-keyhole', 'href' => '#',          'requires' => null, 'soon' => true, 'oss' => 'nginx auth_basic'],
            ['tile' => 'tile.diskUsage',        'icon' => 'hard-drive',   'href' => '/files',     'requires' => null],
            ['tile' => 'tile.webDisk',          'icon' => 'hard-drive-upload', 'href' => '#',     'requires' => null, 'soon' => true, 'oss' => 'webdav'],
            ['tile' => 'tile.ftpAccounts',      'icon' => 'network',      'href' => '#',          'requires' => null, 'soon' => true, 'oss' => 'pure-ftpd / proftpd'],
            ['tile' => 'tile.backup',           'icon' => 'archive',      'href' => '/backups',   'requires' => null],
            ['tile' => 'tile.backupWizard',     'icon' => 'archive-restore', 'href' => '/backups','requires' => null],
        ]],

        // ---- 6. Databases ----------------------------------------------
        ['key' => 'cat.databases', 'icon' => 'database', 'tiles' => [
            ['tile' => 'tile.phpmyadmin',   'icon' => 'table',        'href' => '/databases', 'requires' => 'database'],
            ['tile' => 'tile.manageDb',     'icon' => 'database',     'href' => '/databases', 'requires' => 'database'],
            ['tile' => 'tile.dbWizard',     'icon' => 'wand-sparkles','href' => '/databases', 'requires' => 'database'],
            ['tile' => 'tile.remoteMysql',  'icon' => 'globe-lock',   'href' => '#',          'requires' => 'database', 'soon' => true],
            ['tile' => 'tile.pgDatabases',  'icon' => 'database',     'href' => '#',          'requires' => null, 'soon' => true, 'oss' => 'postgresql'],
            ['tile' => 'tile.pgWizard',     'icon' => 'wand-sparkles','href' => '#',          'requires' => null, 'soon' => true],
            ['tile' => 'tile.phppgadmin',   'icon' => 'table',        'href' => '#',          'requires' => null, 'soon' => true, 'oss' => 'phppgadmin / adminer'],
        ]],

        // ---- 7. Security -----------------------------------------------
        ['key' => 'cat.security', 'icon' => 'shield', 'tiles' => [
            ['tile' => 'tile.sshAccess',        'icon' => 'terminal',     'href' => '/security',  'requires' => null],
            ['tile' => 'tile.ipBlocker',        'icon' => 'ban',          'href' => '/security',  'requires' => null],
            ['tile' => 'tile.sslTls',           'icon' => 'lock',         'href' => '/domains',   'requires' => 'domain'],
            ['tile' => 'tile.apiTokens',        'icon' => 'key-round',    'href' => '#',          'requires' => null, 'soon' => true],
            ['tile' => 'tile.hotlink',          'icon' => 'link',         'href' => '#',          'requires' => null, 'soon' => true, 'oss' => 'nginx valid_referers'],
            ['tile' => 'tile.leech',            'icon' => 'shield-off',   'href' => '#',          'requires' => null, 'soon' => true],
            ['tile' => 'tile.modsec',           'icon' => 'shield-half',  'href' => '#',          'requires' => null, 'soon' => true, 'oss' => 'modsecurity + owasp crs'],
            ['tile' => 'tile.twoFa',            'icon' => 'smartphone',   'href' => '/security',  'requires' => null],
            ['tile' => 'tile.securityScanner',  'icon' => 'scan',         'href' => '#',          'requires' => null, 'soon' => true, 'oss' => 'clamav / imunifyav alternative'],
        ]],

        // ---- 8. Metrics ------------------------------------------------
        ['key' => 'cat.metrics', 'icon' => 'chart-line', 'tiles' => [
            ['tile' => 'tile.visitors',      'icon' => 'users',        'href' => '#',          'requires' => null, 'soon' => true, 'oss' => 'nginx log parse'],
            ['tile' => 'tile.siteQuality',   'icon' => 'gauge',        'href' => '#',          'requires' => null, 'soon' => true],
            ['tile' => 'tile.errors',        'icon' => 'circle-x',     'href' => '#',          'requires' => null, 'soon' => true, 'oss' => 'error.log tail'],
            ['tile' => 'tile.bandwidth',     'icon' => 'activity',     'href' => '/usage',     'requires' => null],
            ['tile' => 'tile.rawAccess',     'icon' => 'file-text',    'href' => '#',          'requires' => null, 'soon' => true, 'oss' => 'access.log download'],
            ['tile' => 'tile.awstats',       'icon' => 'chart-column', 'href' => '#',          'requires' => null, 'soon' => true, 'oss' => 'awstats / goaccess'],
            ['tile' => 'tile.resourceUsage', 'icon' => 'cpu',          'href' => '/usage',     'requires' => null],
        ]],

        // ---- 9. Preferences --------------------------------------------
        ['key' => 'cat.preferences', 'icon' => 'settings', 'tiles' => [
            ['tile' => 'tile.accountPrefs', 'icon' => 'settings',     'href' => '/account',   'requires' => null],
            ['tile' => 'tile.password',     'icon' => 'key-round',    'href' => '/account',   'requires' => null],
            ['tile' => 'tile.changeLang',   'icon' => 'languages',    'href' => '#',          'requires' => null, 'soon' => true],
            ['tile' => 'tile.contact',      'icon' => 'mail',         'href' => '#',          'requires' => null, 'soon' => true],
            ['tile' => 'tile.userManager',  'icon' => 'users',        'href' => '/account',   'requires' => null],
        ]],

        // ---- 10. Advanced ----------------------------------------------
        ['key' => 'cat.advanced', 'icon' => 'terminal', 'tiles' => [
            ['tile' => 'tile.terminal',       'icon' => 'terminal',     'href' => '#',          'requires' => null, 'soon' => true, 'oss' => 'ttyd / shellinabox'],
            ['tile' => 'tile.cronJobs',       'icon' => 'timer',        'href' => '/cron',      'requires' => 'cron'],
            ['tile' => 'tile.trackDns',       'icon' => 'search',       'href' => '#',          'requires' => null, 'soon' => true],
            ['tile' => 'tile.indexes',        'icon' => 'list',         'href' => '#',          'requires' => null, 'soon' => true, 'oss' => 'nginx autoindex'],
            ['tile' => 'tile.errorPages',     'icon' => 'file-x',       'href' => '#',          'requires' => null, 'soon' => true],
            ['tile' => 'tile.apacheHandlers', 'icon' => 'file-cog',     'href' => '#',          'requires' => null, 'soon' => true],
            ['tile' => 'tile.mimeTypes',      'icon' => 'file-type',    'href' => '#',          'requires' => null, 'soon' => true, 'oss' => 'nginx mime.types'],
        ]],
    ];

    public static function forUser(array $quota, string $toggles): array
    {
        $t   = json_decode($toggles !== '' ? $toggles : '{}', true) ?: [];
        $out = [];
        foreach (self::CATEGORIES as $c) {
            $tiles = [];
            foreach ($c['tiles'] as $tile) {
                $req = $tile['requires'];
                if ($req !== null && array_key_exists($req, $t) && $t[$req] === false) {
                    continue; // resource disabled in the package
                }
                $tiles[] = $tile;
            }
            if ($tiles !== []) {
                $out[] = $c + ['tiles' => $tiles];
            }
        }
        return $out;
    }
}
