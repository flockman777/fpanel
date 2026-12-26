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
            ['tile' => 'tile.letsEncrypt',     'icon' => 'lock',              'href' => '/ssl',             'requires' => 'domain'],
            ['tile' => 'tile.speedBooster',    'icon' => 'gauge',             'href' => '/speed',                  'requires' => null,  'oss' => 'nginx fastcgi page cache'],
            ['tile' => 'tile.wpAccelerator',   'icon' => 'rocket',            'href' => '/wordpress-accelerator',                  'requires' => null,  'oss' => 'nginx page cache + object cache'],
            ['tile' => 'tile.redis',           'icon' => 'database-zap',      'href' => '/redis',           'requires' => null],
            ['tile' => 'tile.valkey',          'icon' => 'database-zap',      'href' => '/valkey',           'requires' => null],
            ['tile' => 'tile.memcached',       'icon' => 'memory-stick',      'href' => '/memcached',           'requires' => null],
            ['tile' => 'tile.mongodb',         'icon' => 'leaf',              'href' => '/mongodb',         'requires' => null],
            ['tile' => 'tile.postgresql',      'icon' => 'database',          'href' => '/postgres',        'requires' => null],
            ['tile' => 'tile.nginxCache',      'icon' => 'zap',               'href' => '/nginx-cache',                  'requires' => null,  'oss' => 'nginx fastcgi_cache'],
            ['tile' => 'tile.panelCleaner',    'icon' => 'brush-cleaning',             'href' => '/panel-cleaner',                'requires' => null],
            ['tile' => 'tile.xmlrpc',          'icon' => 'code-xml',          'href' => '/xmlrpc-block',    'requires' => null],
            ['tile' => 'tile.csp',             'icon' => 'shield-check',      'href' => '/security-headers',             'requires' => null],
            ['tile' => 'tile.forceHttps',      'icon' => 'lock-keyhole',      'href' => '/force-https',     'requires' => null],
            ['tile' => 'tile.gitDeploy',       'icon' => 'git-branch',        'href' => '/git-deploy',      'requires' => null],
            ['tile' => 'tile.howToSsh',        'icon' => 'terminal',          'href' => '/how-to-ssh',      'requires' => null],
            ['tile' => 'tile.billing',         'icon' => 'scroll-text',       'img' => '/assets/img/billing.svg', 'href' => '/billing', 'requires' => null],
            ['tile' => 'tile.documentation',   'icon' => 'book-open',         'href' => '/documentation',   'requires' => null],
            ['tile' => 'tile.serverStatus',    'icon' => 'activity',          'href' => '/server-status',   'requires' => null],
        ]],

        // ---- 2. Software ------------------------------------------------
        ['key' => 'cat.software2', 'icon' => 'package', 'tiles' => [
            ['tile' => 'tile.wpManager',  'icon' => 'panels-top-left', 'href' => '/wordpress', 'requires' => null],
            ['tile' => 'tile.fpanelApps', 'icon' => 'boxes',           'href' => '/fpanel-apps', 'requires' => null],
        ]],

        // ---- 3. Programming Language ------------------------------------
        // Every runtime tile links to its own Runtime Manager page with a
        // cPanel-style brand icon (img) instead of a generic Lucide glyph.
        ['key' => 'cat.lang', 'icon' => 'code', 'tiles' => [
            ['tile' => 'tile.runtimeManager', 'icon' => 'container',    'img' => '/assets/img/langs/runtime-manager.svg', 'href' => '/runtime-manager',        'requires' => null],
            ['tile' => 'tile.nodejs',         'icon' => 'hexagon',      'img' => '/assets/img/langs/nodejs.svg',          'href' => '/runtime-manager/nodejs', 'requires' => null],
            ['tile' => 'tile.bun',            'icon' => 'box',          'img' => '/assets/img/langs/bun.svg',             'href' => '/runtime-manager/bun',    'requires' => null],
            ['tile' => 'tile.deno',           'icon' => 'box',          'img' => '/assets/img/langs/deno.svg',            'href' => '/runtime-manager/deno',   'requires' => null],
            ['tile' => 'tile.python',         'icon' => 'hexagon',      'img' => '/assets/img/langs/python.svg',          'href' => '/runtime-manager/python', 'requires' => null],
            ['tile' => 'tile.ruby',           'icon' => 'gem',          'img' => '/assets/img/langs/ruby.svg',            'href' => '/runtime-manager/ruby',   'requires' => null],
            ['tile' => 'tile.go',             'icon' => 'binary',       'img' => '/assets/img/langs/go.svg',              'href' => '/runtime-manager/go',     'requires' => null],
            ['tile' => 'tile.rust',           'icon' => 'cog',          'img' => '/assets/img/langs/rust.svg',            'href' => '/runtime-manager/rust',   'requires' => null],
            ['tile' => 'tile.multiphp',       'icon' => 'layers',       'img' => '/assets/img/langs/multiphp.svg',        'href' => '/multiphp',               'requires' => 'php'],
            ['tile' => 'tile.pear',           'icon' => 'package-open', 'img' => '/assets/img/langs/pear.svg',            'href' => '/runtime-manager',        'requires' => 'php'],
            ['tile' => 'tile.phpSelector',    'icon' => 'file-code',    'img' => '/assets/img/langs/php-selector.svg',    'href' => '/php-extensions',         'requires' => 'php'],
            ['tile' => 'tile.nodeSetup',      'icon' => 'box',          'img' => '/assets/img/langs/setup-nodejs.svg',    'href' => '/apps?kind=node',         'requires' => null],
            ['tile' => 'tile.rubySetup',      'icon' => 'gem',          'img' => '/assets/img/langs/setup-ruby.svg',      'href' => '/apps?kind=ruby',         'requires' => null],
            ['tile' => 'tile.pythonSetup',    'icon' => 'terminal',     'img' => '/assets/img/langs/setup-python.svg',    'href' => '/apps?kind=python',       'requires' => null],
        ]],

        // ---- 4. Domains -------------------------------------------------
        ['key' => 'cat.domains', 'icon' => 'globe', 'tiles' => [
            ['tile' => 'tile.domains',     'icon' => 'globe',       'href' => '/domains',   'requires' => 'domain'],
            ['tile' => 'tile.redirects',   'icon' => 'shuffle',     'href' => '/redirects', 'requires' => 'domain'],
            ['tile' => 'tile.zoneEditor',  'icon' => 'list',        'href' => '/zone-editor', 'requires' => 'domain'],
            ['tile' => 'tile.dynamicDns',  'icon' => 'refresh-cw',  'href' => '/api-tokens', 'requires' => 'domain'],
        ]],

        // ---- 5. Files ---------------------------------------------------
        ['key' => 'cat.files', 'icon' => 'folder-open', 'tiles' => [
            ['tile' => 'tile.fileManager',      'icon' => 'folder-cog',   'href' => '/files',     'requires' => null],
            ['tile' => 'tile.directoryPrivacy', 'icon' => 'lock-keyhole', 'href' => '/directory-privacy', 'requires' => null],
            ['tile' => 'tile.diskUsage',        'icon' => 'hard-drive',   'href' => '/disk-usage','requires' => null],
            ['tile' => 'tile.webDisk',          'icon' => 'hard-drive-upload', 'href' => '/webdisk', 'requires' => null],
            ['tile' => 'tile.ftpAccounts',      'icon' => 'network',      'href' => '/ftp-accounts', 'requires' => null],
            ['tile' => 'tile.backup',           'icon' => 'archive',      'href' => '/backups',   'requires' => null],
            ['tile' => 'tile.backupWizard',     'icon' => 'archive-restore', 'href' => '/backup-wizard','requires' => null],
        ]],

        // ---- 6. Databases ----------------------------------------------
        ['key' => 'cat.databases', 'icon' => 'database', 'tiles' => [
            ['tile' => 'tile.phpmyadmin',   'icon' => 'table',        'href' => '/phpmyadmin', 'requires' => 'database'],
            ['tile' => 'tile.manageDb',     'icon' => 'database',     'href' => '/databases', 'requires' => 'database'],
            ['tile' => 'tile.dbWizard',     'icon' => 'wand-sparkles','href' => '/databases/wizard', 'requires' => 'database'],
            ['tile' => 'tile.remoteMysql',  'icon' => 'globe-lock',   'href' => '/remote-mysql', 'requires' => 'database'],
            ['tile' => 'tile.pgDatabases',  'icon' => 'database',     'href' => '/postgres',  'requires' => null],
            ['tile' => 'tile.pgWizard',     'icon' => 'wand-sparkles','href' => '/postgres',  'requires' => null],
            ['tile' => 'tile.phppgadmin',   'icon' => 'table',        'href' => '/phppgadmin/',  'requires' => null],
        ]],

        // ---- 7. Security -----------------------------------------------
        ['key' => 'cat.security', 'icon' => 'shield', 'tiles' => [
            ['tile' => 'tile.sshAccess',        'icon' => 'terminal',     'href' => '/ssh-access', 'requires' => null],
            ['tile' => 'tile.ipBlocker',        'icon' => 'ban',          'href' => '/ip-blocker', 'requires' => null],
            ['tile' => 'tile.sslTls',           'icon' => 'lock',         'href' => '/ssl',       'requires' => 'domain'],
            ['tile' => 'tile.apiTokens',        'icon' => 'key-round',    'href' => '/api-tokens', 'requires' => null],
            ['tile' => 'tile.hotlink',          'icon' => 'link',         'href' => '/hotlink',   'requires' => null],
            ['tile' => 'tile.leech',            'icon' => 'shield-off',   'href' => '/leech-protection', 'requires' => null],
            ['tile' => 'tile.modsec',           'icon' => 'shield-half',  'href' => '/modsecurity', 'requires' => null],
            ['tile' => 'tile.twoFa',            'icon' => 'smartphone',   'href' => '/security',  'requires' => null],
            ['tile' => 'tile.securityScanner',  'icon' => 'scan',         'href' => '/security-scanner', 'requires' => null],
        ]],

        // ---- 8. Metrics ------------------------------------------------
        ['key' => 'cat.metrics', 'icon' => 'chart-line', 'tiles' => [
            ['tile' => 'tile.visitors',      'icon' => 'users',        'href' => '/metrics',   'requires' => null],
            ['tile' => 'tile.siteQuality',   'icon' => 'gauge',        'href' => '/site-quality', 'requires' => null],
            ['tile' => 'tile.errors',        'icon' => 'circle-x',     'href' => '/metrics?view=errors', 'requires' => null],
            ['tile' => 'tile.bandwidth',     'icon' => 'activity',     'href' => '/usage',     'requires' => null],
            ['tile' => 'tile.rawAccess',     'icon' => 'file-text',    'href' => '/metrics?view=raw', 'requires' => null],
            ['tile' => 'tile.awstats',       'icon' => 'chart-column', 'href' => '/awstats',   'requires' => null],
            ['tile' => 'tile.resourceUsage', 'icon' => 'cpu',          'href' => '/usage',     'requires' => null],
        ]],

        // ---- 9. Preferences --------------------------------------------
        ['key' => 'cat.preferences', 'icon' => 'settings', 'tiles' => [
            ['tile' => 'tile.accountPrefs', 'icon' => 'settings',     'href' => '/account-preferences',   'requires' => null],
            ['tile' => 'tile.password',     'icon' => 'key-round',    'href' => '/password-security',   'requires' => null],
            ['tile' => 'tile.changeLang',   'icon' => 'languages',    'href' => '/change-language', 'requires' => null],
            ['tile' => 'tile.contact',      'icon' => 'mail',         'href' => '/contact-information', 'requires' => null],
            ['tile' => 'tile.userManager',  'icon' => 'users',        'href' => '/user-manager', 'requires' => null],
        ]],

        // ---- 10. Advanced ----------------------------------------------
        ['key' => 'cat.advanced', 'icon' => 'terminal', 'tiles' => [
            ['tile' => 'tile.terminal',       'icon' => 'terminal',     'href' => '/terminal',  'requires' => null],
            ['tile' => 'tile.cronJobs',       'icon' => 'timer',        'href' => '/cron',      'requires' => 'cron'],
            ['tile' => 'tile.trackDns',       'icon' => 'search',       'href' => '/track-dns', 'requires' => null],
            ['tile' => 'tile.indexes',        'icon' => 'list',         'href' => '/indexes', 'requires' => null],
            ['tile' => 'tile.errorPages',     'icon' => 'file-x',       'href' => '/error-pages', 'requires' => null],
            ['tile' => 'tile.apacheHandlers', 'icon' => 'file-cog',     'href' => '/apache-handlers', 'requires' => null],
            ['tile' => 'tile.mimeTypes',      'icon' => 'file-type',    'href' => '/mime-types', 'requires' => null],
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
