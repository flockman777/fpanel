<?php
declare(strict_types=1);

require dirname(__DIR__) . '/bootstrap.php';

use Fpanel\Auth\Auth;
use Fpanel\Auth\LoginLink;
use Fpanel\Auth\PasswordHasher;
use Fpanel\Auth\RememberDevice;
use Fpanel\Database\Connection;
use Fpanel\Http\Csrf;
use Fpanel\Http\Request;
use Fpanel\Http\Response;
use Fpanel\Http\Router;
use Fpanel\Http\Session;
use Fpanel\Service\AccountDomains;
use Fpanel\Service\AppRuntime;
use Fpanel\Service\Backup;
use Fpanel\Service\Billing;
use Fpanel\Service\Catalog;
use Fpanel\Service\Cron;
use Fpanel\Service\Advanced;
use Fpanel\Service\CacheService;
use Fpanel\Service\GoAccess;
use Fpanel\Service\PanelCleaner;
use Fpanel\Service\Postgres;
use Fpanel\Service\Bandwidth;
use Fpanel\Service\SshKeys;
use Fpanel\Service\Hotlink;
use Fpanel\Service\Leech;
use Fpanel\Service\RuntimeManager;
use Fpanel\Service\RemoteDb;
use Fpanel\Service\Scanner;
use Fpanel\Service\ApiToken;
use Fpanel\Service\DirectoryPrivacy;
use Fpanel\Service\Ferret;
use Fpanel\Service\IpBlocker;
use Fpanel\Service\SecurityHeaders;
use Fpanel\Service\ServerStatus;
use Fpanel\Service\WebDisk;
use Fpanel\Service\GitDeploy;
use Fpanel\Service\Runtimes;
use Fpanel\Service\SiteQuality;
use Fpanel\Service\Terminal;
use Fpanel\Service\ErrorPages;
use Fpanel\Service\DomainLogs;
use Fpanel\Service\Dns;
use Fpanel\Service\Ftp;
use Fpanel\Service\PageCache;
use Fpanel\Service\DiskUsage;
use Fpanel\Service\DomainManager;
use Fpanel\Service\FileManager;
use Fpanel\Service\LetsEncrypt;
use Fpanel\Service\SslManager;
use Fpanel\Service\UserCache;
use Fpanel\Service\MariaDb;
use Fpanel\Service\Panel;
use Fpanel\Service\PartialBackup;
use Fpanel\Service\PhpExtensions;
use Fpanel\Service\PhpMyAdmin;
use Fpanel\Service\PhpSettings;
use Fpanel\Service\Search;
use Fpanel\Service\Totp;
use Fpanel\Service\Usage;
use Fpanel\Service\Validator;
use Fpanel\Service\Wp;
use Fpanel\Service\Vhost;
use Fpanel\Support\Audit;
use Fpanel\Support\Config;
use Fpanel\View\View;

$request = Request::capture();
$session = new Session($request);
$auth    = new Auth($session);
$router  = new Router();

$csrfToken = static function (): string {
    $t = bin2hex(random_bytes(32));
    Csrf::issue($t);
    return $t;
};

// ---------- health ----------
$router->get('/api/health', function (): Response {
    $checks = [];
    try {
        Connection::value('SELECT 1');
        $checks['db'] = 'ok';
    } catch (\Throwable $e) {
        $checks['db'] = 'fail: ' . $e->getMessage();
    }
    $checks['php']     = PHP_VERSION;
    $checks['version'] = FPANEL_VERSION;
    $checks['time']    = gmdate('c');
    return Response::json($checks, $checks['db'] === 'ok' ? 200 : 503);
});

// CSRF token for forms/AJAX. It always issues a fresh token so it
// never expires even when GET /login has already been redirected.
$router->get('/api/csrf', function () use ($csrfToken): Response {
    return Response::json(['csrf' => $csrfToken()]);
});

// ---------- auth ----------
// Without this, /
// replies 404. The root must always have a destination: to the dashboard
// when signed in, to login when not.
$router->get('/', function () use ($auth): Response {
    return Response::redirect($auth->check() ? '/dashboard' : '/login');
});

$router->get('/login', function (Request $req) use ($auth, $csrfToken): Response {
    if ($auth->check()) {
        return Response::redirect('/dashboard');
    }
    return Response::html(View::render('login', [
        'csrf'     => $csrfToken(),
        'error'    => $req->query('error'),
        'notice'   => $req->query('notice'),
    ]));
});

$router->post('/login', function (Request $req) use ($auth, $csrfToken): Response {
    $cookie = $req->cookie(Csrf::COOKIE);
    $field  = $req->post_('_csrf');
    if (!Csrf::check($cookie, is_string($field) ? $field : null)) {
        return Response::html(View::render('login', [
            'csrf'   => $csrfToken(),
            'error'  => 'Invalid CSRF token. Reload the page and try again.',
            'notice' => null,
        ]), 419);
    }
    $u = (string)$req->post_('username', '');
    $p = (string)$req->post_('password', '');
    $remember = $req->post_('remember') === '1';
    $r = $auth->attempt($u, $p, $req->ip());
    if (!$r['ok']) {
        return Response::html(View::render('login', [
            'csrf'     => $csrfToken(),
            'error'    => $r['error'],
            'username' => $u,
            'notice'   => null,
        ]), 401);
    }
    // Correct password but 2FA active: login is not finished. attempt() has already
    // created the intermediate session, so the user goes to the code page, not the dashboard.
    if (!empty($r['need_totp'])) {
        return Response::redirect('/login/2fa');
    }
    // A device token is only issued after 2FA passes too. If it were issued
    // at the password step, anyone who knows the password could get remember-me
    // without ever going through the 2FA code.
    if ($remember && !empty($r['user_id'])) {
        RememberDevice::issue((int)$r['user_id'], $req->ip(), $req->userAgent());
    }
    return Response::redirect('/dashboard');
});

// One-time login link: /login/link/<token>
$router->get('/login/link/{token}', function (Request $req, array $params) use ($auth, $session, $csrfToken): Response {
    if ($auth->check()) {
        return Response::redirect('/dashboard');
    }
    $uid = LoginLink::redeem((string)($params['token'] ?? ''), $req->ip());
    if ($uid === null) {
        return Response::html(View::render('login-link-invalid'), 410);
    }
    $row = Connection::one(
        'SELECT id, username, status FROM users WHERE id = :i', ['i' => $uid]
    );
    if ($row === null || (string)$row['status'] !== 'active') {
        return Response::html(View::render('login-link-invalid'), 403);
    }
    $session->start((int)$row['id']);
    Connection::update('users', [
        'last_login_at' => gmdate('Y-m-d H:i:s'),
        'last_login_ip' => $req->ip(),
        'failed_logins' => 0,
        'updated_at'    => gmdate('Y-m-d H:i:s'),
    ], 'id = :id', ['id' => (int)$row['id']]);
    Audit::log('auth.login', (int)$row['id'], (string)$row['username'], 'user',
        (int)$row['id'], $req->ip(), 'ok', ['method' => 'link']);
    // This page carries the token in the URL, so never let other pages
    // link back here through the Referer.
    return Response::html(View::render('login-link-ok', [
        'me' => $row, 'csrf' => $csrfToken(),
    ]))->withHeader('Referrer-Policy', 'no-referrer');
});

$router->get('/login/2fa', function (Request $req) use ($auth, $csrfToken, $session): Response {
    if ($auth->check()) {
        return Response::redirect('/dashboard');
    }
    $pending = $session->pendingUser('totp');
    if ($pending === null) {
        return Response::redirect('/login');
    }
    return Response::html(View::render('login-2fa', [
        'csrf'     => $csrfToken(),
        'username' => (string)$pending['username'],
        'error'    => null,
    ]));
});

$router->post('/login/2fa', function (Request $req) use ($auth, $csrfToken, $session): Response {
    if (!Csrf::check($req->cookie(Csrf::COOKIE), $req->post_('_csrf'))) {
        return Response::text('419 invalid CSRF', 419);
    }
    $pending = $session->pendingUser('totp');
    if ($pending === null) {
        return Response::redirect('/login');
    }
    $r = $auth->confirmTotp((string)$req->post_('code', ''), $req->ip());
    if (!$r['ok']) {
        return Response::html(View::render('login-2fa', [
            'csrf'     => $csrfToken(),
            'username' => (string)$pending['username'],
            'error'    => (string)$r['error'],
        ]), 401);
    }
    return Response::redirect('/dashboard');
});

$router->post('/logout', function (Request $req) use ($auth, $csrfToken): Response {
    $cookie = $req->cookie(Csrf::COOKIE);
    $field  = $req->post_('_csrf');
    if (!Csrf::check($cookie, is_string($field) ? $field : null)) {
        return Response::text('419 invalid CSRF', 419);
    }
    $auth->logout();
    return Response::redirect('/login');
});

/**
 * Extend the session from the "remember this device" cookie.
 *
 * Called by the login page when the device cookie is present but the session
 * is already gone. The new session is only short-lived (e.g. 7 days), not 90
 * days like the device cookie: the remember-me cookie is a revocable
 * credential, so sessions created from it need not live long as well.
 */
$router->get('/login/remember', function (Request $req) use ($auth, $session): Response {
    if ($auth->check()) {
        return Response::redirect('/dashboard');
    }
    $devId = RememberDevice::deviceId((string)$req->cookie(RememberDevice::COOKIE));
    if ($devId < 1) {
        return Response::redirect('/login');
    }
    $row = Connection::one(
        'SELECT d.user_id, u.status FROM remember_devices d
           JOIN users u ON u.id = d.user_id
          WHERE d.id = :i AND d.revoked_at IS NULL',
        ['i' => $devId]
    );
    if ($row === null || (string)$row['status'] !== 'active') {
        // Device revoked or account suspended: clear its cookie so it does
        // not keep retrying.
        RememberDevice::clearCookie();
        return Response::redirect('/login');
    }
    RememberDevice::touch($devId);
    $session->start((int)$row['user_id'], 'auth', 7 * 86400);
    Connection::update('users', [
        'last_login_at' => gmdate('Y-m-d H:i:s'),
        'last_login_ip' => $req->ip(),
    ], 'id = :id', ['id' => (int)$row['user_id']]);
    Audit::log('auth.remember', (int)$row['user_id'], 'perangkat', 'user',
        (int)$row['user_id'], $req->ip(), 'ok', ['device' => $devId]);
    return Response::redirect('/dashboard');
});

$router->get('/api/me', function (Request $req) use ($auth): Response {
    $u = $auth->user();
    if ($u === null) {
        return Response::json(['authenticated' => false], 401);
    }
    return Response::json([
        'authenticated' => true,
        'id'            => (int)$u['id'],
        'username'      => $u['username'],
        'email'         => $u['email'],
        'role'          => $u['role'],
    ]);
});

// ---------- global search ----------
$router->get('/api/search', function (Request $req) use ($auth): Response {
    $me = $auth->user();
    if ($me === null) {
        return Response::json(['results' => []], 401);
    }
    $quota = Panel::data($me)['quota'] ?? [];
    return Response::json([
        'results' => Search::query($me, is_array($quota) ? $quota : [], (string)$req->query('q', '')),
    ]);
});

// ---------- panel pages ----------
$page = static function (string $view, array $extra = []) use ($auth, $csrfToken): Response {
    $me = $auth->user();
    if ($me === null) {
        return Response::redirect('/login');
    }
    $csrf = $csrfToken();
    $s    = Panel::data($me);
    return Response::html(View::render($view, $extra + [
        'me' => $me, 'csrf' => $csrf, 's' => $s,
    ]));
};

$router->get('/dashboard', fn (Request $r) => $page('dashboard', [
    'active'  => '/dashboard',
    'catalog' => Catalog::forUser($s['quota'] ?? [], (string)($s['quota']['resources'] ?? '{}')),
]));

// --- Domains: real data + real create/delete forms ---
$domainView = static function (Request $req, ?string $error = null, ?string $ok = null) use ($page, $auth): Response {
    $me   = $auth->user() ?? [];
    $uid  = (int)($me['id'] ?? 0);
    $rows = Connection::all(
        'SELECT d.id, d.name, d.type, d.docroot, d.status,
                COALESCE(d.php_version, d.node_version, "") AS rt,
                COALESCE(d.ssl_status, "none") AS ssl_status,
                COALESCE(d.ssl_issued_at, "") AS ssl_issued_at,
                COALESCE(d.ssl_error, "") AS ssl_error,
                COALESCE(d.is_subdomain, 0) AS is_subdomain,
                COALESCE(d.parent_domain, "") AS parent_domain,
                COALESCE(f.force_https, 1) AS force_https,
                (SELECT COUNT(*) FROM domain_aliases a WHERE a.domain_id = d.id) AS alias_count,
                (SELECT COUNT(*) FROM domain_redirects r WHERE r.domain_id = d.id) AS redirect_count
           FROM domains d
           LEFT JOIN domain_features f ON f.domain_id = d.id
          WHERE d.user_id = :u ORDER BY d.is_subdomain, d.name',
        ['u' => $uid]
    );

    // Path redirects for every row, grouped by domain for the "Redirects To"
    // column. One extra query instead of one query per domain.
    $redirectMap = [];
    foreach (Connection::all(
        'SELECT r.domain_id, r.path, r.target, r.code
           FROM domain_redirects r JOIN domains d ON d.id = r.domain_id
          WHERE d.user_id = :u ORDER BY r.id',
        ['u' => $uid]
    ) as $rd) {
        $redirectMap[(int)$rd['domain_id']][] = $rd;
    }

    $qErr = trim((string)$req->query('err', ''));
    $qOk  = trim((string)$req->query('ok', ''));
    if ($qErr !== '') { $err = $qErr; }
    if ($qOk  !== '') { $ok  = $qOk; }
    // Days left come from certbot, not from a DB column, so the UI stays
    // correct even when certbot.timer has already renewed outside the app.
    foreach ($rows as &$r) {
        $r['ssl_days']   = LetsEncrypt::daysLeft((string)$r['name']);
        $r['ssl_live']   = LetsEncrypt::hasCert((string)$r['name']);
        $r['redirects']  = $redirectMap[(int)$r['id']] ?? [];
    }
    unset($r);

    // List Domains search: matches the domain, docroot and redirect targets.
    $q = trim((string)$req->query('q', ''));
    $subCount = count(array_filter($rows, static fn (array $r): bool => (int)($r['is_subdomain'] ?? 0) === 1));
    if ($q !== '') {
        $needle = mb_strtolower($q);
        $rows = array_values(array_filter($rows, static function (array $r) use ($needle): bool {
            $hay = mb_strtolower((string)$r['name'] . ' ' . (string)$r['docroot']);
            foreach ((array)$r['redirects'] as $rd) {
                $hay .= ' ' . mb_strtolower((string)$rd['path'] . ' ' . (string)$rd['target']);
            }
            return mb_strpos($hay, $needle) !== false;
        }));
    }

    // "Displaying X through Y out of Z items" + simple pagination.
    $filteredCount = count($rows);
    $perPage = 20;
    $pages   = max(1, (int)ceil($filteredCount / $perPage));
    $pageNo  = max(1, min($pages, (int)$req->query('page', 1)));
    $offset  = ($pageNo - 1) * $perPage;
    $slice   = array_slice($rows, $offset, $perPage);
    $from    = $filteredCount === 0 ? 0 : $offset + 1;
    $to      = $filteredCount === 0 ? 0 : $offset + count($slice);

    // Re-open the create dialog after a failed POST (validation/quota) so the
    // error is visible next to the form. GET ?create=1 is the no-JS fallback.
    $createOpen = $req->query('create', '') === '1'
        || ($error !== null && $req->method() === 'POST' && $req->post_('name') !== null);
    $oldName = (string)($req->post_('name') ?? '');
    $oldType = (string)($req->post_('type') ?? 'php');

    return $page('domains', [
        'active' => '/domains', 'title' => 'Domains', 'lead' => 'List Domains',
        'icon' => 'globe',
        'rows' => $slice,
        'total' => $filteredCount,
        'q' => $q,
        'pageNo' => $pageNo,
        'pages' => $pages,
        'from' => $from,
        'to' => $to,
        'perPage' => $perPage,
        'subCount' => $subCount,
        'createOpen' => $createOpen,
        'oldName' => $oldName,
        'oldType' => $oldType === 'static' ? 'static' : 'php',
        'phpInstalled' => Panel::installedPhp(),
        'phpDefaults'  => \Fpanel\Service\PhpSettings::defaults(),
        'phpDefault'   => (string)Config::get('php.default', '8.3'),
        'error' => $error ?? $req->query('error'),
        'ok'    => $ok    ?? $req->query('ok'),
    ]);
};
$router->get('/domains', fn (Request $req) => $domainView($req));

$router->post('/domains', function (Request $req) use ($domainView, $auth): Response {
    $me = $auth->user();
    if ($me === null) {
        return Response::redirect('/login');
    }
    if (!Csrf::check($req->cookie(Csrf::COOKIE), $req->post_('_csrf'))) {
        return Response::text('419 invalid CSRF', 419);
    }
    $name = (string)$req->post_('name', '');
    $type = (string)$req->post_('type', 'php');
    $php  = (string)$req->post_('php_version', '');
    // Only the value "1" counts as yes. A HTML checkbox sends "1" when
    // checked, and sends nothing when not; testing "!== ''" would
    // enable SSL if someone sends issue_tls=0.
    $wantTls = $req->post_('issue_tls', '') === '1';
    $r = DomainManager::create(
        (int)$me['id'], (string)$me['username'], $name, $type,
        $php === '' ? null : $php, $wantTls
    );
    if (!$r['ok']) {
        return $domainView($req, (string)$r['error']);
    }
    $ok = 'Domain ' . $r['domain']['name'] . ' created. The nginx vhost is already active.';
    // SSL failure does not cancel the domain, so it is reported as a warning.
    if (is_array($r['ssl'] ?? null)) {
        $ok .= $r['ssl']['ok']
            ? ' The SSL certificate is active as well.'
            : ' SSL failed: ' . $r['ssl']['message'];
    }
    return $domainView($req, null, $ok);
});

$router->post('/domains/ssl', function (Request $req) use ($domainView, $auth): Response {
    $me = $auth->user();
    if ($me === null) {
        return Response::redirect('/login');
    }
    if (!Csrf::check($req->cookie(Csrf::COOKIE), $req->post_('_csrf'))) {
        return Response::text('419 invalid CSRF', 419);
    }
    $id   = (int)$req->post_('id', '0');
    $act  = (string)$req->post_('action', 'issue');
    $d = Connection::one(
        'SELECT id, name FROM domains WHERE id = :i AND user_id = :u',
        ['i' => $id, 'u' => (int)$me['id']]
    );
    if ($d === null) {
        return $domainView($req, 'Domain not found.');
    }

    if ($act === 'renew') {
        $r = DomainManager::renewCertificate((int)$d['id'], (string)$d['name'], (string)$me['username'], (int)$me['id']);
        return $r['ok'] ? $domainView($req, null, $r['message']) : $domainView($req, $r['message']);
    }

    if ($act === 'revoke') {
        $ok  = DomainManager::revokeCertificate((int)$d['id'], (string)$d['name']);
        $msg = $ok
            ? 'Certificate for ' . $d['name'] . ' revoked. The domain still serves over HTTP.'
            : 'The certificate could not be revoked. Remove it manually on the server.';
        Audit::log('domain.ssl.revoke', (int)$me['id'], (string)$me['username'], 'domain', $id, '', $ok ? 'ok' : 'error', ['name' => $d['name']]);
        // The vhost must be rebuilt so the 443 block goes away.
        $row = Connection::one('SELECT * FROM domains WHERE id = :i', ['i' => $id]);
        if ($ok && is_array($row)) {
            PhpSettings::apply((string)$row['name'], (string)$me['username'], $row);
        }
        return $domainView($req, $ok ? null : $msg, $ok ? $msg : null);
    }

    $r = DomainManager::issueCertificate((int)$d['id'], (string)$d['name'], (string)$me['username'], (int)$me['id']);
    return $r['ok'] ? $domainView($req, null, $r['message']) : $domainView($req, $r['message']);
});

$router->post('/domains/delete', function (Request $req) use ($domainView, $auth): Response {
    $me = $auth->user();
    if ($me === null) {
        return Response::redirect('/login');
    }
    if (!Csrf::check($req->cookie(Csrf::COOKIE), $req->post_('_csrf'))) {
        return Response::text('419 invalid CSRF', 419);
    }
    $r = DomainManager::delete((int)$me['id'], (string)$me['username'], (int)$req->post_('id', '0'));
    // DomainManager may return ok=true while including an error, e.g. when
    // leftover files exist. Swallowing that error makes the user think it is clean.
    $warn = isset($r['error']) ? (string)$r['error'] : null;
    return $domainView(
        $req,
        $r['ok'] ? $warn : $warn,
        $r['ok'] ? 'Domain deleted.' : null
    );
});

// Bulk action from the List Domains toolbar: enable/disable Force HTTPS
// Redirect for the selected domains. Keeps all other feature flags intact.
$router->post('/domains/bulk', function (Request $req) use ($auth): Response {
    $me = $auth->user();
    if ($me === null) {
        return Response::redirect('/login');
    }
    if (!Csrf::check($req->cookie(Csrf::COOKIE), $req->post_('_csrf'))) {
        return Response::text('419 invalid CSRF', 419);
    }
    $q  = trim((string)$req->post_('q', ''));
    $pg = max(1, (int)$req->post_('page', '1'));
    $back = static function (array $extra = []) use ($q, $pg): string {
        $params = [];
        if ($q !== '') { $params['q'] = $q; }
        if ($pg > 1)  { $params['page'] = $pg; }
        $params += $extra;
        return '/domains' . ($params === [] ? '' : '?' . http_build_query($params));
    };

    $action = (string)$req->post_('bulk_action', '');
    $set    = ['force_https_on' => 1, 'force_https_off' => 0][$action] ?? null;
    if ($set === null) {
        return Response::redirect($back(['err' => 'Choose a bulk action.']));
    }
    $ids = $req->post_('ids', []);
    if (!is_array($ids)) { $ids = [$ids]; }
    $ids = array_values(array_unique(array_filter(array_map('intval', $ids), static fn (int $v): bool => $v > 0)));
    if ($ids === []) {
        return Response::redirect($back(['err' => 'Select at least one domain first.']));
    }

    $uid   = (int)$me['id'];
    $user  = (string)$me['username'];
    $owned = [];
    foreach (Connection::all('SELECT id, name FROM domains WHERE user_id = :u', ['u' => $uid]) as $row) {
        $owned[(int)$row['id']] = $row;
    }
    $done       = 0;
    $missingSsl = [];
    $errs       = [];
    foreach ($ids as $id) {
        if (!isset($owned[$id])) {
            continue;
        }
        $name = (string)$owned[$id]['name'];
        $f    = DomainManager::features($id);
        $f['force_https'] = $set === 1 ? '1' : '';
        $r = DomainManager::saveFeatures($uid, $id, $f);
        if (!$r['ok']) {
            $errs[] = $name . ': ' . (string)$r['error'];
            continue;
        }
        $done++;
        if ($set === 1 && !LetsEncrypt::hasCert($name)) {
            $missingSsl[] = $name;
        }
        Audit::log('domain.force_https', $uid, $user, 'domain', $id, $req->ip(), 'ok', ['force_https' => $set]);
    }
    if ($done === 0) {
        return Response::redirect($back(['err' => $errs !== [] ? implode('; ', $errs) : 'No matching domain found.']));
    }
    $msg = $set === 1
        ? 'Force HTTPS Redirect enabled for ' . $done . ' domain' . ($done === 1 ? '' : 's') . '.'
        : 'Force HTTPS Redirect disabled for ' . $done . ' domain' . ($done === 1 ? '' : 's') . '.';
    if ($missingSsl !== []) {
        $msg .= ' SSL is not active yet for ' . implode(', ', $missingSsl)
            . ' — issue SSL from Manage to activate the redirect.';
    }
    if ($errs !== []) {
        $msg .= ' Failed: ' . implode('; ', $errs);
    }
    return Response::redirect($back(['ok' => $msg]));
});

// --- Domain extras: subdomains, aliases (parked domains), path redirects ---
$domainManageView = static function (Request $req, ?string $err = null, ?string $ok = null) use ($page, $auth) {
    $me = $auth->user();
    if ($me === null) {
        return Response::redirect('/login');
    }
    $id = (int)$req->query('id', 0);
    $d  = Connection::one('SELECT * FROM domains WHERE id = :i AND user_id = :u', ['i' => $id, 'u' => (int)$me['id']]);
    if ($d === null) {
        return Response::redirect('/domains');
    }
    return $page('domain-manage', [
        'active'    => '/domains',
        'title'     => 'Manage ' . $d['name'],
        'd'         => $d,
        'home'      => FileManager::home((string)$me['username']),
        'aliases'   => Connection::all('SELECT * FROM domain_aliases WHERE domain_id = :i ORDER BY name', ['i' => $id]),
        'redirects' => Connection::all('SELECT * FROM domain_redirects WHERE domain_id = :i ORDER BY id', ['i' => $id]),
        'features'  => DomainManager::features($id),
        'error'     => $err,
        'ok'        => $ok,
    ]);
};
$router->get('/domains/manage', fn (Request $req) => $domainManageView(
    $req,
    $req->query('err') !== null && $req->query('err') !== '' ? (string)$req->query('err') : null,
    $req->query('ok') !== null && $req->query('ok') !== '' ? (string)$req->query('ok') : null
));

// Manage the "<domain>" page: update the Document Root.
$router->post('/domains/docroot', function (Request $req) use ($auth): Response {
    $me = $auth->user();
    if ($me === null) {
        return Response::redirect('/login');
    }
    if (!Csrf::check($req->cookie(Csrf::COOKIE), $req->post_('_csrf'))) {
        return Response::text('419 invalid CSRF', 419);
    }
    $uid      = (int)$me['id'];
    $username = (string)$me['username'];
    $id       = (int)$req->post_('domain_id', '0');
    $back = static fn (string $k, string $v): Response => Response::redirect(
        '/domains/manage?id=' . $id . '&' . $k . '=' . rawurlencode($v)
    );

    $d = Connection::one('SELECT * FROM domains WHERE id = :i AND user_id = :u', ['i' => $id, 'u' => $uid]);
    if ($d === null) {
        return Response::redirect('/domains');
    }

    $raw  = trim((string)$req->post_('docroot', ''));
    $home = rtrim(FileManager::home($username), '/');
    if ($raw === '') {
        return $back('err', 'Enter a document root path.');
    }
    // Accept an absolute path inside the home folder too; the field shows the
    // path relative to home like cPanel's home icon + "/" prefix.
    if (str_starts_with($raw, $home . '/')) {
        $raw = substr($raw, strlen($home) + 1);
    }
    $rel = trim(str_replace('\\', '/', $raw), '/');
    $rel = preg_replace('#/+#', '/', $rel) ?? '';
    if ($rel === '') {
        return $back('err', 'The document root must be a folder inside ' . $home . '.');
    }
    if (!preg_match('#^[A-Za-z0-9._/-]+$#', $rel)) {
        return $back('err', 'The document root can only contain letters, numbers, dots, dashes, underscores and slashes.');
    }
    $parts = explode('/', $rel);
    foreach ($parts as $seg) {
        if ($seg === '' || $seg === '.' || $seg === '..') {
            return $back('err', 'The document root cannot contain "." or ".." path segments.');
        }
    }
    if (!is_dir($home)) {
        return $back('err', 'The home folder ' . $home . ' does not exist yet.');
    }
    $homeReal = realpath($home);
    if ($homeReal === false) {
        return $back('err', 'Unable to resolve the home folder ' . $home . '.');
    }
    // Walk every existing segment: refuse symlinks and files so the path
    // cannot escape the home folder or overwrite a file.
    $probe = $home;
    foreach ($parts as $seg) {
        $probe .= '/' . $seg;
        if (is_link($probe)) {
            return $back('err', 'The document root cannot go through a symbolic link: ' . $probe);
        }
        if (file_exists($probe) && !is_dir($probe)) {
            return $back('err', 'A file already exists at ' . $probe . '. Choose a folder path instead.');
        }
    }
    $abs = $home . '/' . $rel;
    if (!is_dir($abs) && !@mkdir($abs, 0755, true) && !is_dir($abs)) {
        return $back('err', 'Could not create the folder ' . $abs . '. Check the permissions of ' . $home . '.');
    }
    $absReal = realpath($abs);
    if ($absReal === false || !str_starts_with($absReal, $homeReal . '/')) {
        return $back('err', 'The document root must stay inside ' . $home . '.');
    }
    @chgrp($absReal, 'www-data');
    @chmod($absReal, 0755);

    $old = (string)$d['docroot'];
    if (rtrim($old, '/') === $absReal) {
        return $back('ok', 'The document root is unchanged.');
    }

    Connection::run(
        'UPDATE domains SET docroot = :d WHERE id = :i AND user_id = :u',
        ['d' => $absReal, 'i' => $id, 'u' => $uid]
    );
    try {
        $fresh = Connection::one('SELECT * FROM domains WHERE id = :i AND user_id = :u', ['i' => $id, 'u' => $uid]);
        if ($fresh === null) {
            throw new \RuntimeException('Domain not found.');
        }
        DomainManager::rebuildFor($username, $fresh);
    } catch (\Throwable $ex) {
        // Roll back the DB value and try to restore the old vhost.
        Connection::run(
            'UPDATE domains SET docroot = :d WHERE id = :i AND user_id = :u',
            ['d' => $old, 'i' => $id, 'u' => $uid]
        );
        $orig = Connection::one('SELECT * FROM domains WHERE id = :i AND user_id = :u', ['i' => $id, 'u' => $uid]);
        if ($orig !== null) {
            try {
                DomainManager::rebuildFor($username, $orig);
            } catch (\Throwable) {
            }
        }
        return $back('err', 'Could not rebuild the nginx vhost: ' . $ex->getMessage());
    }
    Audit::log('domain.docroot', $uid, $username, 'domain', $id, $req->ip(), 'ok', ['from' => $old, 'to' => $absReal]);
    return $back('ok', 'Document root updated to ' . $absReal . '. Files in the old folder were left untouched.');
});

// Manage the "<domain>" page: Rename the domain.
$router->post('/domains/rename', function (Request $req) use ($auth): Response {
    $me = $auth->user();
    if ($me === null) {
        return Response::redirect('/login');
    }
    if (!Csrf::check($req->cookie(Csrf::COOKIE), $req->post_('_csrf'))) {
        return Response::text('419 invalid CSRF', 419);
    }
    $uid      = (int)$me['id'];
    $username = (string)$me['username'];
    $id       = (int)$req->post_('domain_id', '0');
    $back = static fn (string $k, string $v): Response => Response::redirect(
        '/domains/manage?id=' . $id . '&' . $k . '=' . rawurlencode($v)
    );

    $d = Connection::one('SELECT * FROM domains WHERE id = :i AND user_id = :u', ['i' => $id, 'u' => $uid]);
    if ($d === null) {
        return Response::redirect('/domains');
    }

    $old = (string)$d['name'];
    $new = strtolower(trim((string)$req->post_('name', '')));
    if ($new === $old) {
        return $back('err', 'That is already the current domain name.');
    }
    if (strlen($new) > 253 || !preg_match('/^[a-z0-9]([a-z0-9-]*[a-z0-9])?(\.[a-z0-9]([a-z0-9-]*[a-z0-9])?)+$/', $new)) {
        return $back('err', 'Invalid domain format: ' . $new);
    }
    if ((int)Connection::value('SELECT COUNT(*) FROM domains WHERE name = :n AND id <> :i', ['n' => $new, 'i' => $id]) > 0) {
        return $back('err', 'The domain ' . $new . ' already exists.');
    }
    if ((int)Connection::value('SELECT COUNT(*) FROM domain_aliases WHERE name = :n', ['n' => $new]) > 0) {
        return $back('err', $new . ' is already used as an alias (parked domain).');
    }
    if ((int)Connection::value('SELECT COUNT(*) FROM runtime_apps WHERE domain_id = :d', ['d' => $id]) > 0) {
        return $back('err', 'Rename is not available while a Node.js / Python app is attached to this domain. Remove the app first.');
    }

    $home          = rtrim(FileManager::home($username), '/');
    $oldDocroot    = (string)$d['docroot'];
    $oldDefaultDir = $home . '/' . Vhost::slug($old);
    $newDefaultDir = $home . '/' . Vhost::slug($new);
    $newDocroot    = $oldDocroot;
    $movedDir      = false;
    if (rtrim($oldDocroot, '/') === $oldDefaultDir . '/public') {
        if (is_dir($oldDefaultDir) && !file_exists($newDefaultDir) && !is_link($newDefaultDir)) {
            if (!@rename($oldDefaultDir, $newDefaultDir)) {
                return $back('err', 'Could not move the document root folder from ' . $oldDefaultDir . ' to ' . $newDefaultDir . '.');
            }
            $movedDir   = true;
            $newDocroot = $newDefaultDir . '/public';
        } elseif (is_dir($newDefaultDir) || is_link($newDefaultDir)) {
            return $back('err', 'The folder ' . $newDefaultDir . ' already exists. Rename or move it first.');
        }
    }

    $oldSslStatus = (string)($d['ssl_status'] ?? 'none');
    $oldSslIssued = $d['ssl_issued_at'] ?? null;
    $oldSslError  = $d['ssl_error'] ?? null;
    $hadCert      = LetsEncrypt::hasCert($old);
    try {
        Connection::run(
            'UPDATE domains
                SET name = :new, docroot = :dr, ssl_status = :ss,
                    ssl_issued_at = NULL, ssl_error = NULL
              WHERE id = :i AND user_id = :u',
            ['new' => $new, 'dr' => $newDocroot, 'ss' => $hadCert ? 'none' : $oldSslStatus, 'i' => $id, 'u' => $uid]
        );
        Connection::run(
            'UPDATE domains SET parent_domain = :new WHERE parent_domain = :old AND user_id = :u',
            ['new' => $new, 'old' => $old, 'u' => $uid]
        );
        Vhost::remove($old);
        if ($hadCert) {
            LetsEncrypt::revoke($old);
        }
        $fresh = Connection::one('SELECT * FROM domains WHERE id = :i AND user_id = :u', ['i' => $id, 'u' => $uid]);
        if ($fresh === null) {
            throw new \RuntimeException('Domain not found after rename.');
        }
        DomainManager::rebuildFor($username, $fresh);
    } catch (\Throwable $ex) {
        // Rollback: remove any half-built new vhost, restore DB + folder, rebuild the old vhost.
        try {
            Vhost::remove($new);
        } catch (\Throwable) {
        }
        Connection::run(
            'UPDATE domains
                SET name = :old, docroot = :dr, ssl_status = :ss,
                    ssl_issued_at = :ia, ssl_error = :se
              WHERE id = :i AND user_id = :u',
            [
                'old' => $old, 'dr' => $oldDocroot,
                'ss'  => LetsEncrypt::hasCert($old) ? $oldSslStatus : 'none',
                'ia'  => $oldSslIssued, 'se' => $oldSslError,
                'i'   => $id, 'u' => $uid,
            ]
        );
        Connection::run(
            'UPDATE domains SET parent_domain = :old WHERE parent_domain = :new AND user_id = :u',
            ['old' => $old, 'new' => $new, 'u' => $uid]
        );
        if ($movedDir && is_dir($newDefaultDir) && !file_exists($oldDefaultDir)) {
            @rename($newDefaultDir, $oldDefaultDir);
        }
        $orig = Connection::one('SELECT * FROM domains WHERE id = :i AND user_id = :u', ['i' => $id, 'u' => $uid]);
        if ($orig !== null) {
            try {
                DomainManager::rebuildFor($username, $orig);
            } catch (\Throwable) {
            }
        }
        return $back('err', 'Could not rename the domain: ' . $ex->getMessage());
    }

    Audit::log('domain.rename', $uid, $username, 'domain', $id, $req->ip(), 'ok', ['from' => $old, 'to' => $new]);
    $msg = 'Domain renamed from ' . $old . ' to ' . $new . '.';
    if ($hadCert) {
        $msg .= ' The old SSL certificate was removed — issue a new certificate for the new name below.';
    }
    return Response::redirect('/domains/manage?id=' . $id . '&ok=' . rawurlencode($msg));
});

// POST /domains/{alias,redirect} share the same auth + CSRF + redirect dance.
$domainExtraPost = static function (string $route, callable $fn) use ($auth, $router): void {
    $router->post($route, function (Request $req) use ($auth, $fn): Response {
        $me = $auth->user();
        if ($me === null) {
            return Response::redirect('/login');
        }
        if (!Csrf::check($req->cookie(Csrf::COOKIE), $req->post_('_csrf'))) {
            return Response::text('419 invalid CSRF', 419);
        }
        $id = (int)$req->post_('domain_id', '0');
        $r  = $fn($me, $req);
        $q  = $r['ok'] ? 'ok=' . rawurlencode((string)($r['message'] ?? 'Saved.')) : 'err=' . rawurlencode((string)$r['error']);
        return Response::redirect('/domains/manage?id=' . $id . '&' . $q);
    });
};

$router->post('/domains/features', function (Request $req) use ($auth): Response {
    $me = $auth->user();
    if ($me === null) { return Response::redirect('/login'); }
    if (!Csrf::check($req->cookie(Csrf::COOKIE), $req->post_('_csrf'))) { return Response::text('419 invalid CSRF', 419); }
    $id = (int)$req->post_('domain_id', '0');
    $r = DomainManager::saveFeatures((int)$me['id'], $id, [
        'force_https'  => $req->post_('force_https', ''),
        'csp'          => $req->post_('csp', ''),
        'hotlink'      => $req->post_('hotlink', ''),
        'xmlrpc_block' => $req->post_('xmlrpc_block', ''),
        'autoindex'    => $req->post_('autoindex', ''),
        'page_cache'   => $req->post_('page_cache', ''),
        'modsec'       => $req->post_('modsec', ''),
    ]);
    return Response::redirect('/domains/manage?id=' . $id . '&' . ($r['ok'] ? 'ok=' . rawurlencode('Domain features saved.') : 'err=' . rawurlencode((string)$r['error'])));
});

$domainExtraPost('/domains/alias', fn (array $me, Request $req) => DomainManager::addAlias(
    (int)$me['id'], (int)$req->post_('domain_id', '0'), (string)$req->post_('name', '')
) + ['message' => 'Alias added. nginx now answers for that name too.']);

$domainExtraPost('/domains/alias/delete', fn (array $me, Request $req) => DomainManager::removeAlias(
    (int)$me['id'], (int)$req->post_('alias_id', '0')
) + ['message' => 'Alias removed.']);

$domainExtraPost('/domains/redirect', fn (array $me, Request $req) => DomainManager::addRedirect(
    (int)$me['id'], (int)$req->post_('domain_id', '0'),
    (string)$req->post_('path', ''), (string)$req->post_('target', ''), (int)$req->post_('code', '301')
) + ['message' => 'Redirect added.']);

$domainExtraPost('/domains/redirect/delete', fn (array $me, Request $req) => DomainManager::removeRedirect(
    (int)$me['id'], (int)$req->post_('redirect_id', '0')
) + ['message' => 'Redirect removed.']);

// --- Subdomains ---
$subdomainView = static function (Request $req, ?string $err = null, ?string $ok = null) use ($page, $auth) {
    $me = $auth->user();
    if ($me === null) {
        return Response::redirect('/login');
    }
    return $page('subdomains', [
        'active'       => '/subdomains',
        'title'        => 'Subdomains',
        'parents'      => Connection::all(
            'SELECT id, name FROM domains WHERE user_id = :u AND is_subdomain = 0 ORDER BY name',
            ['u' => (int)$me['id']]
        ),
        'subdomains'   => Connection::all(
            'SELECT * FROM domains WHERE user_id = :u AND is_subdomain = 1 ORDER BY name',
            ['u' => (int)$me['id']]
        ),
        'phpInstalled' => Panel::installedPhp(),
        'phpDefault'   => (string)Config::get('php.default', '8.3'),
        'error'        => $err,
        'ok'           => $ok,
    ]);
};
$router->get('/subdomains', fn (Request $req) => $subdomainView($req));

$router->post('/subdomains', function (Request $req) use ($subdomainView, $auth): Response {
    $me = $auth->user();
    if ($me === null) {
        return Response::redirect('/login');
    }
    if (!Csrf::check($req->cookie(Csrf::COOKIE), $req->post_('_csrf'))) {
        return Response::text('419 invalid CSRF', 419);
    }
    $type = (string)$req->post_('type', 'php');
    $php  = (string)$req->post_('php_version', '');
    $r = DomainManager::createSubdomain(
        (int)$me['id'], (string)$me['username'],
        (string)$req->post_('parent', ''), (string)$req->post_('label', ''),
        $type, $php === '' ? null : $php, $req->post_('issue_tls', '') === '1'
    );
    if (!$r['ok']) {
        return $subdomainView($req, (string)$r['error']);
    }
    return $subdomainView($req, null, 'Subdomain ' . $r['domain']['name'] . ' created.');
});

// --- Databases: real CRUD through MariaDb (root helper) ---
$dbView = function (Request $req, ?string $err = null, ?string $ok = null, ?array $newCred = null) use ($page, $auth) {
    $me = $auth->user();
    if ($me === null) {
        return Response::redirect('/login');
    }
    $u = (string)$me['username'];
    $qErr = trim((string)$req->query('err', ''));
    $qOk  = trim((string)$req->query('ok', ''));
    if ($qErr !== '') { $err = $qErr; }
    if ($qOk !== '') { $ok = $qOk; }

    $data = MariaDb::listing($u);
    if ($req->query('privileges') !== null) {
        $dbId = (int)$req->query('db', '0');
        $userId = (int)$req->query('user', '0');
        $db = null; $user = null;
        foreach ((array)($data['databases'] ?? []) as $d) {
            if ((int)$d['id'] === $dbId) {
                $db = $d;
                foreach ((array)($d['users'] ?? []) as $du) {
                    if ((int)$du['id'] === $userId) { $user = $du; break; }
                }
                break;
            }
        }
        if ($db === null || $user === null) {
            return Response::redirect('/databases?err=' . rawurlencode('Database user not found.'));
        }
        $raw = trim((string)$user['privileges']);
        if ($raw === 'ALL PRIVILEGES') {
            $checked = MariaDb::PRIV_LIST;
        } else {
            $checked = array_values(array_intersect(MariaDb::PRIV_LIST, array_map('trim', explode(',', $raw))));
        }
        return $page('database-privileges', [
            'active' => '/databases', 'title' => 'Manage User Privileges',
            'privDb' => $db, 'privUser' => $user, 'privChecked' => $checked,
            'error' => $err, 'ok' => $ok,
        ]);
    }
    return $page('databases', [
        'active'  => '/databases',
        'title'   => 'Manage My Databases',
        'data'    => $data,
        'health'  => MariaDb::health(),
        'error'   => $err,
        'ok'      => $ok,
        'newCred' => $newCred,
    ]);
};

$router->get('/databases', fn (Request $req) => $dbView($req));

$dbAction = function (string $route, callable $fn) use ($auth, $dbView, $router): void {
    $router->post($route, function (Request $req) use ($auth, $dbView, $fn): Response {
        $me = $auth->user();
        if ($me === null) {
            return Response::redirect('/login');
        }
        if (!Csrf::check($req->cookie(Csrf::COOKIE), $req->post_('_csrf'))) {
            return Response::text('419 invalid CSRF', 419);
        }
        $r = $fn($me, $req);
        return $dbView($req, $r['error'], $r['ok'] ? ($r['msg'] ?? null) : null,
            $r['newCred'] ?? null);
    });
};

$dbAction('/databases/create', function (array $me, Request $req): array {
    $u = (string)$me['username'];
    $dbName = (string)$req->post_('db', '');
    $userName = trim((string)$req->post_('user', ''));
    if ($userName === '') {
        $r = MariaDb::createDatabaseOnly($u, $dbName);
        Audit::log('db.create', (int)$me['id'], $u, 'database', $dbName, $req->ip(), $r['ok'] ? 'ok' : 'error', []);
        return ['ok' => $r['ok'], 'error' => $r['error'] ?? null,
                'msg' => $r['ok'] ? 'Database ' . $r['db'] . ' created.' : null];
    }
    $r = MariaDb::create($u, $dbName, $userName, (string)$req->post_('priv', 'STANDARD'));
    Audit::log('db.create', (int)$me['id'], $u, 'database', $dbName, $req->ip(), $r['ok'] ? 'ok' : 'error', []);
    if (!$r['ok']) {
        return ['ok' => false, 'error' => $r['error']];
    }
    return ['ok' => true, 'error' => null, 'msg' => 'Database ' . $r['db'] . ' created.',
            'newCred' => ['db' => $r['db'], 'user' => $r['user'], 'password' => $r['password']]];
});

$dbAction('/databases/delete', function (array $me, Request $req): array {
    $id  = (int)$req->post_('db', 0);
    $r   = MariaDb::delete((string)$me['username'], $id);
    Audit::log('db.delete', (int)$me['id'], (string)$me['username'], 'database',
        (string)$id, $req->ip(), $r['ok'] ? 'ok' : 'error', []);
    return ['ok' => $r['ok'], 'error' => $r['error'],
            'msg' => $r['ok'] ? 'Database deleted.' : null];
});

$dbAction('/databases/check', function (array $me, Request $req): array {
    $r = MariaDb::maintenance((string)$me['username'], (int)$req->post_('db', 0), (string)$req->post_('action', 'check') === 'repair');
    $out = trim((string)($r['output'] ?? ''));
    if (strlen($out) > 800) { $out = substr($out, 0, 800) . '…'; }
    return ['ok' => $r['ok'], 'error' => $r['error'] ?? null,
            'msg' => $r['ok'] ? (($out !== '' ? $out : 'Database operation finished.')) : null];
});

$dbAction('/databases/user-create', function (array $me, Request $req): array {
    $pass = (string)$req->post_('pass', '');
    $pass2 = (string)$req->post_('pass2', '');
    if ($pass !== $pass2) {
        return ['ok' => false, 'error' => 'The two passwords do not match.'];
    }
    $r = MariaDb::addUser((string)$me['username'], (int)$req->post_('db', 0),
        (string)$req->post_('user', ''), 'STANDARD', $pass);
    Audit::log('db.user_create', (int)$me['id'], (string)$me['username'], 'dbuser',
        (string)$req->post_('user', ''), $req->ip(), $r['ok'] ? 'ok' : 'error', []);
    return ['ok' => $r['ok'], 'error' => $r['error'] ?? null,
            'msg' => $r['ok'] ? 'User ' . $r['user'] . ' created.' : null];
});

$dbAction('/databases/user-add', function (array $me, Request $req): array {
    if ($req->post_('source') !== null) {
        $r = MariaDb::attachUser((string)$me['username'], (int)$req->post_('db', 0),
            (int)$req->post_('source', 0), (string)$req->post_('priv', 'STANDARD'));
        return ['ok' => $r['ok'], 'error' => $r['error'] ?? null,
                'msg' => $r['ok'] ? 'User added to database.' : null];
    }
    $r = MariaDb::addUser((string)$me['username'], (int)$req->post_('db', 0),
        (string)$req->post_('user', ''), (string)$req->post_('priv', 'STANDARD'));
    Audit::log('db.user_add', (int)$me['id'], (string)$me['username'], 'dbuser',
        (string)$req->post_('user', ''), $req->ip(), $r['ok'] ? 'ok' : 'error', []);
    if (!$r['ok']) {
        return ['ok' => false, 'error' => $r['error']];
    }
    return ['ok' => true, 'error' => null, 'msg' => 'User ' . $r['user'] . ' added.',
            'newCred' => ['db' => (string)$req->post_('db', ''), 'user' => $r['user'], 'password' => $r['password']]];
});

$dbAction('/databases/user-attach', function (array $me, Request $req): array {
    $r = MariaDb::attachUser((string)$me['username'], (int)$req->post_('db', 0),
        (int)$req->post_('source', 0), (string)$req->post_('priv', 'STANDARD'));
    Audit::log('db.user_attach', (int)$me['id'], (string)$me['username'], 'dbuser',
        (string)$req->post_('source', ''), $req->ip(), $r['ok'] ? 'ok' : 'error', []);
    return ['ok' => $r['ok'], 'error' => $r['error'] ?? null,
            'msg' => $r['ok'] ? 'User added to database.' : null];
});

$dbAction('/databases/privileges', function (array $me, Request $req): array {
    $privs = $req->post_('privs');
    $privs = is_array($privs) ? $privs : [];
    $r = MariaDb::setPrivileges((string)$me['username'], (int)$req->post_('db', 0),
        (int)$req->post_('user', 0), $privs);
    return ['ok' => $r['ok'], 'error' => $r['error'] ?? null,
            'msg' => $r['ok'] ? 'Privileges saved.' : null];
});

$dbAction('/databases/user-pass', function (array $me, Request $req): array {
    $pass = (string)$req->post_('pass', '');
    $pass2 = (string)$req->post_('pass2', $pass);
    if ($pass !== $pass2) { return ['ok' => false, 'error' => 'The two passwords do not match.']; }
    $r = MariaDb::setUserPassword((string)$me['username'], (string)$req->post_('user', ''), $pass);
    return ['ok' => $r['ok'], 'error' => $r['error'] ?? null, 'msg' => $r['ok'] ? 'Password updated.' : null];
});

$dbAction('/databases/user-rename', function (array $me, Request $req): array {
    $r = MariaDb::renameUser((string)$me['username'], (string)$req->post_('old', ''), (string)$req->post_('new', ''));
    return ['ok' => $r['ok'], 'error' => $r['error'] ?? null, 'msg' => $r['ok'] ? 'User renamed.' : null];
});

$dbAction('/databases/user-delete-account', function (array $me, Request $req): array {
    $r = MariaDb::deleteAccount((string)$me['username'], (string)$req->post_('user', ''));
    return ['ok' => $r['ok'], 'error' => $r['error'] ?? null, 'msg' => $r['ok'] ? 'Database user deleted.' : null];
});

$dbAction('/databases/rename', function (array $me, Request $req): array {
    $r = MariaDb::renameDatabase((string)$me['username'], (int)$req->post_('db', 0), (string)$req->post_('name', ''));
    return ['ok' => $r['ok'], 'error' => $r['error'] ?? null, 'msg' => $r['ok'] ? 'Database renamed.' : null];
});

$dbAction('/databases/user-delete', function (array $me, Request $req): array {
    $r = MariaDb::deleteUser((string)$me['username'], (int)$req->post_('db', 0),
        (int)$req->post_('dbuser', 0));
    Audit::log('db.user_delete', (int)$me['id'], (string)$me['username'], 'dbuser',
        (string)$req->post_('dbuser', ''), $req->ip(), $r['ok'] ? 'ok' : 'error', []);
    return ['ok' => $r['ok'], 'error' => $r['error'],
            'msg' => $r['ok'] ? 'Database user deleted.' : null];
});

// phpMyAdmin tile: open the first database/user in a one-time phpMyAdmin session.
$router->get('/phpmyadmin', function (Request $req) use ($auth): Response {
    $me = $auth->user();
    if ($me === null) { return Response::redirect('/login'); }
    $username = (string)$me['username'];
    $dbs = (array)(MariaDb::listing($username)['databases'] ?? []);
    foreach ($dbs as $d) {
        foreach ((array)($d['users'] ?? []) as $u) {
            $r = PhpMyAdmin::launch($username, (int)$d['id'], (int)$u['id']);
            if ($r['ok']) {
                Audit::log('db.phpmyadmin', (int)$me['id'], $username, 'dbuser', (string)$u['id'], $req->ip(), 'ok', []);
                return Response::redirect((string)$r['url']);
            }
            return Response::redirect('/databases?err=' . rawurlencode((string)$r['error']));
        }
    }
    $msg = $dbs === [] ? 'No database yet. Create a database first.' : 'Create a database user first to open phpMyAdmin.';
    return Response::redirect('/databases?err=' . rawurlencode($msg));
});

// Database Wizard (3 steps: create database, create user, done).
$router->get('/databases/wizard', function (Request $req) use ($page, $auth): Response {
    $me = $auth->user();
    if ($me === null) { return Response::redirect('/login'); }
    return $page('database-wizard', [
        'active' => '/databases', 'title' => 'Database Wizard',
        'step' => 1, 'prefix' => (string)$me['username'] . '_',
        'oldName' => '', 'oldUser' => '', 'newDb' => null, 'done' => null,
        'error' => null, 'ok' => null,
    ]);
});
$router->post('/databases/wizard', function (Request $req) use ($page, $auth): Response {
    $me = $auth->user();
    if ($me === null) { return Response::redirect('/login'); }
    if (!Csrf::check($req->cookie(Csrf::COOKIE), $req->post_('_csrf'))) { return Response::text('419 invalid CSRF', 419); }
    $username = (string)$me['username'];
    $prefix = $username . '_';
    $step = (int)$req->post_('step', '1');
    $vars = ['active' => '/databases', 'title' => 'Database Wizard', 'prefix' => $prefix,
             'oldName' => '', 'oldUser' => '', 'newDb' => null, 'done' => null,
             'error' => null, 'ok' => null];
    if ($step === 1) {
        $name = (string)$req->post_('name', '');
        $r = MariaDb::createDatabaseOnly($username, $name);
        Audit::log('db.wizard_create', (int)$me['id'], $username, 'database', $name, $req->ip(), $r['ok'] ? 'ok' : 'error', []);
        if (!$r['ok']) {
            $vars['step'] = 1; $vars['oldName'] = $name; $vars['error'] = (string)$r['error'];
            return $page('database-wizard', $vars);
        }
        $vars['step'] = 2;
        $vars['newDb'] = ['id' => (int)$r['db_id'], 'name' => (string)$r['db'],
                          'phys' => MariaDb::physDb($username, (string)$r['db'])];
        return $page('database-wizard', $vars);
    }
    if ($step === 2) {
        $dbId = (int)$req->post_('db', '0');
        $name = (string)$req->post_('user', '');
        $pass = (string)$req->post_('pass', '');
        $pass2 = (string)$req->post_('pass2', '');
        $dbRow = null;
        foreach ((array)(MariaDb::listing($username)['databases'] ?? []) as $d) {
            if ((int)$d['id'] === $dbId) { $dbRow = $d; break; }
        }
        if ($dbRow === null) {
            $vars['step'] = 1; $vars['error'] = 'Database not found. Start again.';
            return $page('database-wizard', $vars);
        }
        if ($pass !== $pass2) {
            $vars['step'] = 2; $vars['oldUser'] = $name;
            $vars['newDb'] = ['id' => $dbId, 'name' => (string)$dbRow['name'],
                              'phys' => MariaDb::physDb($username, (string)$dbRow['name'])];
            $vars['error'] = 'The two passwords do not match.';
            return $page('database-wizard', $vars);
        }
        $r = MariaDb::addUser($username, $dbId, $name, 'ALL', $pass);
        Audit::log('db.wizard_user', (int)$me['id'], $username, 'dbuser', $name, $req->ip(), $r['ok'] ? 'ok' : 'error', []);
        if (!$r['ok']) {
            $vars['step'] = 2; $vars['oldUser'] = $name;
            $vars['newDb'] = ['id' => $dbId, 'name' => (string)$dbRow['name'],
                              'phys' => MariaDb::physDb($username, (string)$dbRow['name'])];
            $vars['error'] = (string)$r['error'];
            return $page('database-wizard', $vars);
        }
        $vars['step'] = 3;
        $vars['done'] = ['db' => MariaDb::physDb($username, (string)$dbRow['name']),
                         'user' => MariaDb::physUser($username, (string)$name)];
        return $page('database-wizard', $vars);
    }
    return Response::redirect('/databases/wizard');
});

// phpMyAdmin: one-time token, then redirect to /pma/<token>/.
// Deliberately POST (not GET) so the token does not leak from browser
// prefetch/links or from the access log of the database list page.
$router->post('/databases/phpmyadmin', function (Request $req) use ($auth): Response {
    $me = $auth->user();
    if ($me === null) {
        return Response::redirect('/login');
    }
    if (!Csrf::check($req->cookie(Csrf::COOKIE), $req->post_('_csrf'))) {
        return Response::text('419 invalid CSRF', 419);
    }
    $r = PhpMyAdmin::launch((string)$me['username'],
        (int)$req->post_('db', 0), (int)$req->post_('dbuser', 0));
    Audit::log('db.phpmyadmin', (int)$me['id'], (string)$me['username'], 'dbuser',
        (string)$req->post_('dbuser', ''), $req->ip(), $r['ok'] ? 'ok' : 'error', []);
    if (!$r['ok']) {
        return Response::redirect('/databases?err=' . rawurlencode((string)$r['error']));
    }
    return Response::redirect((string)$r['url']);
});

// --- Backup: list, create, verify, delete ------------------------------
// Restore is DELIBERATELY not here: restore overwrites the live database,
// so it can only be run from the shell by an operator.
$backupView = function (Request $req, ?string $err = null, ?string $ok = null,
                        ?string $report = null) use ($page, $auth) {
    $me = $auth->user();
    if ($me === null) {
        return Response::redirect('/login');
    }
    $qErr = trim((string)$req->query('err', ''));
    $qOk  = trim((string)$req->query('ok', ''));
    $qRep = trim((string)$req->query('report', ''));
    if ($qErr !== '') { $err = $qErr; }
    if ($qOk  !== '') { $ok  = $qOk; }
    if ($qRep !== '') { $report = $qRep; }
    $u = (string)$me['username'];
    $dbList = MariaDb::listing($u);
    return $page('backups', [
        'active' => '/backups',
        'title'  => 'Backup',
        'data'   => Backup::listing(),
        'ready'  => Backup::available(),
        'dbs'    => (array)($dbList['databases'] ?? []),
        'fullForm' => (string)$req->query('full', '') === '1',
        'error'  => $err,
        'ok'     => $ok,
        'report' => $report,
    ]);
};

// This page is admin-only: the archive list, sizes, and cron log leak
// information about the whole server. Regular users must not reach
// the view, so gate here (not only on each POST action).
$router->get('/backups', function (Request $req) use ($auth, $backupView) {
    $me = $auth->user();
    if ($me === null) {
        return Response::redirect('/login');
    }
    if (($me['role'] ?? '') !== 'admin') {
        return Response::text('403 admins only', 403);
    }
    return $backupView($req);
});

/**
 * Backup actions, admin-only.
 *
 * A backup contains all panel data (SQLite + user files + databases), so
 * non-admin users must not see the list or trigger creation.
 */
$backupAction = function (string $route, callable $fn) use ($auth, $backupView, $router): void {
    $router->post($route, function (Request $req) use ($auth, $backupView, $fn): Response {
        $me = $auth->user();
        if ($me === null) {
            return Response::redirect('/login');
        }
        if (!Csrf::check($req->cookie(Csrf::COOKIE), $req->post_('_csrf'))) {
            return Response::text('419 invalid CSRF', 419);
        }
        if (($me['role'] ?? '') !== 'admin') {
            return Response::text('403 admins only', 403);
        }
        $r = $fn($me, $req);
        $back = '/backups';
        if (!$r['ok']) {
            return Response::redirect($back . '?err=' . rawurlencode((string)$r['error']));
        }
        $target = $back . '?ok=' . rawurlencode((string)($r['message'] ?? 'Done.'));
        if (($r['report'] ?? '') !== '') {
            $target .= '&report=' . rawurlencode((string)$r['report']);
        }
        return Response::redirect($target);
    });
};

$backupAction('/backups/create', function (array $me, Request $req): array {
    $r = Backup::create((int)$req->post_('keep', Backup::KEEP));
    Audit::log('backup.create', (int)$me['id'], (string)$me['username'], 'backup',
        'manual', $req->ip(), $r['ok'] ? 'ok' : 'error', []);
    return ['ok' => $r['ok'], 'error' => $r['error'], 'message' => $r['message'] ?? null];
});

$backupAction('/backups/verify', function (array $me, Request $req): array {
    $name = (string)$req->post_('name', '');
    $r    = Backup::verify($name);
    Audit::log('backup.verify', (int)$me['id'], (string)$me['username'], 'backup',
        $name, $req->ip(), $r['ok'] ? 'ok' : 'error', []);
    // The report is shown whatever the outcome; the outcome is success so the
    // operator still reads the full report even when verification fails.
    return ['ok' => true, 'error' => null,
            'message' => $r['ok'] ? 'Verification of ' . $name . ' succeeded.'
                                   : 'Verification of ' . $name . ' FAILED.',
            'report'  => (string)$r['report']];
});

$backupAction('/backups/delete', function (array $me, Request $req): array {
    $name = (string)$req->post_('name', '');
    $r    = Backup::delete($name);
    Audit::log('backup.delete', (int)$me['id'], (string)$me['username'], 'backup',
        $name, $req->ip(), $r['ok'] ? 'ok' : 'error', []);
    return ['ok' => $r['ok'], 'error' => $r['error'], 'message' => $r['message'] ?? null];
});

$backupAction('/backups/prune', function (array $me, Request $req): array {
    $r = Backup::prune((int)$req->post_('keep', Backup::KEEP));
    Audit::log('backup.prune', (int)$me['id'], (string)$me['username'], 'backup',
        'retensi', $req->ip(), $r['ok'] ? 'ok' : 'error', []);
    return ['ok' => $r['ok'], 'error' => $r['error'], 'message' => $r['message'] ?? null];
});

// Full archive download + partial backups (home directory + databases).
$router->get('/backups/download', function (Request $req) use ($auth): Response {
    $me = $auth->user();
    if ($me === null) { return Response::redirect('/login'); }
    if (($me['role'] ?? '') !== 'admin') { return Response::text('403 admins only', 403); }
    $name = (string)$req->query('name', '');
    if (!preg_match('/^fpanel-[0-9]{8}-[0-9]{6}\.tar\.gz$/', $name)) {
        return Response::text('Invalid backup name.', 400);
    }
    $known = false;
    foreach ((array)(Backup::listing()['items'] ?? []) as $it) {
        if ((string)$it['name'] === $name) { $known = true; break; }
    }
    if (!$known) { return Response::text('Backup not found.', 404); }
    Audit::log('backup.download', (int)$me['id'], (string)$me['username'], 'backup', $name, $req->ip(), 'ok', []);
    return Response::streamCommand(['sudo', '-n', '/usr/local/sbin/fpanel-backup', 'download', $name], $name, 'application/gzip');
});

$router->post('/backups/partial/home', function (Request $req) use ($auth): Response {
    $me = $auth->user();
    if ($me === null) { return Response::redirect('/login'); }
    if (!Csrf::check($req->cookie(Csrf::COOKIE), $req->post_('_csrf'))) { return Response::text('419 invalid CSRF', 419); }
    if (($me['role'] ?? '') !== 'admin') { return Response::text('403 admins only', 403); }
    $r = PartialBackup::homeBackup((string)$me['username']);
    if (!$r['ok']) {
        return Response::redirect('/backups?err=' . rawurlencode((string)$r['error']));
    }
    return Response::download((string)$r['path'], (string)$r['name'], 'application/gzip');
});

$router->post('/backups/partial/db', function (Request $req) use ($auth): Response {
    $me = $auth->user();
    if ($me === null) { return Response::redirect('/login'); }
    if (!Csrf::check($req->cookie(Csrf::COOKIE), $req->post_('_csrf'))) { return Response::text('419 invalid CSRF', 419); }
    if (($me['role'] ?? '') !== 'admin') { return Response::text('403 admins only', 403); }
    $username = (string)$me['username'];
    $dbId = (int)$req->post_('db', '0');
    $row = PartialBackup::ownedDatabase($username, $dbId);
    if ($row === null) {
        return Response::redirect('/backups?err=' . rawurlencode('Database not found.'));
    }
    $phys = MariaDb::physDb($username, (string)$row['name']);
    Audit::log('backup.partial_db', (int)$me['id'], $username, 'database', $phys, $req->ip(), 'ok', []);
    return Response::streamCommand(['sudo', '-n', '/usr/local/sbin/fpanel-dbadmin', 'dump-db', $phys], $phys . '.sql.gz', 'application/gzip');
});

$router->post('/backups/partial/home/restore', function (Request $req) use ($auth): Response {
    $me = $auth->user();
    if ($me === null) { return Response::redirect('/login'); }
    if (!Csrf::check($req->cookie(Csrf::COOKIE), $req->post_('_csrf'))) { return Response::text('419 invalid CSRF', 419); }
    if (($me['role'] ?? '') !== 'admin') { return Response::text('403 admins only', 403); }
    $r = PartialBackup::homeRestore((string)$me['username'], is_array($_FILES['archive'] ?? null) ? $_FILES['archive'] : []);
    return Response::redirect('/backups?' . ($r['ok']
        ? 'ok=' . rawurlencode('Home directory backup restored (' . (int)($r['restored'] ?? 0) . ' file(s)).')
        : 'err=' . rawurlencode((string)$r['error'])));
});

$router->post('/backups/partial/db/restore', function (Request $req) use ($auth): Response {
    $me = $auth->user();
    if ($me === null) { return Response::redirect('/login'); }
    if (!Csrf::check($req->cookie(Csrf::COOKIE), $req->post_('_csrf'))) { return Response::text('419 invalid CSRF', 419); }
    if (($me['role'] ?? '') !== 'admin') { return Response::text('403 admins only', 403); }
    $r = PartialBackup::dbRestore((string)$me['username'], (int)$req->post_('db', '0'),
        is_array($_FILES['sqlfile'] ?? null) ? $_FILES['sqlfile'] : []);
    return Response::redirect('/backups?' . ($r['ok']
        ? 'ok=' . rawurlencode('Database backup restored.')
        : 'err=' . rawurlencode((string)$r['error'])));
});

// --- App runtime: Node.js / Python per domain -------------------------------
$appsView = function (Request $req, ?string $err = null, ?string $ok = null,
                      ?string $log = null, ?string $logFor = null) use ($page, $auth) {
    $me = $auth->user();
    if ($me === null) {
        return Response::redirect('/login');
    }
    $qErr = trim((string)$req->query('err', ''));
    $qOk  = trim((string)$req->query('ok', ''));
    if ($qErr !== '') { $err = $qErr; }
    if ($qOk  !== '') { $ok  = $qOk; }
    return $page('apps', [
        'active'  => '/apps',
        'title'   => 'Node.js / Python Apps',
        'data'    => AppRuntime::listing((string)$me['username']),
        'ready'   => AppRuntime::managersReady(),
        'domains' => Connection::all(
            'SELECT id, name, type, docroot FROM domains WHERE user_id = :u ORDER BY name',
            ['u' => (int)$me['id']]),
        'kinds'   => Runtimes::forApp(),
        'kind'    => (string)$req->query('kind', ''),
        'error'   => $err,
        'ok'      => $ok,
        'log'     => $log,
        'logFor'  => $logFor,
    ]);
};

$router->get('/apps', fn (Request $req) => $appsView($req));

/**
 * POST wrapper for app actions: auth + CSRF, then redirect with a message.
 * Delete deliberately uses its own wrapper because the UI needs a confirm.
 */
$appsAction = function (string $route, callable $fn) use ($auth, $appsView, $router): void {
    $router->post($route, function (Request $req) use ($auth, $appsView, $fn): Response {
        $me = $auth->user();
        if ($me === null) {
            return Response::redirect('/login');
        }
        if (!Csrf::check($req->cookie(Csrf::COOKIE), $req->post_('_csrf'))) {
            return Response::text('419 invalid CSRF', 419);
        }
        $r = $fn($me, $req);
        $back = '/apps';
        if (!$r['ok']) {
            return Response::redirect($back . '?err=' . rawurlencode((string)$r['error']));
        }
        return Response::redirect($back . '?ok=' . rawurlencode((string)$r['message']));
    });
};

$appsAction('/apps/create', function (array $me, Request $req): array {
    $domain = (string)$req->post_('domain', '');
    $docroot = (string)Connection::value(
        'SELECT docroot FROM domains WHERE name = :n AND user_id = :u',
        ['n' => $domain, 'u' => (int)$me['id']]);
    // Folder relative to the docroot, not a free-form path from the user.
    $rel = trim((string)$req->post_('root', ''), '/');
    if ($rel === '' || str_contains($rel, '..')) {
        return ['ok' => false, 'error' => 'The app folder is not valid.'];
    }
    $root = rtrim($docroot, '/') . '/' . $rel;

    $type = (string)Connection::value(
        'SELECT type FROM domains WHERE name = :n AND user_id = :u',
        ['n' => $domain, 'u' => (int)$me['id']]);
    $kind = (string)$req->post_('kind', '');
    if ($kind === '') {
        $kind = $type === 'python' ? 'python' : 'node';
    }

    $r = AppRuntime::create((string)$me['username'], $kind,
        (string)$req->post_('name', ''), $domain, $root, (string)$req->post_('entry', ''),
        $req->post_('scaffold', '') === '1');
    Audit::log('app.create', (int)$me['id'], (string)$me['username'], 'app',
        (string)$req->post_('name', ''), $req->ip(), $r['ok'] ? 'ok' : 'error',
        ['domain' => $domain, 'kind' => $kind]);
    if (!$r['ok']) {
        return ['ok' => false, 'error' => $r['error']];
    }
    // The vhost must be rebuilt so the domain proxies to the app port.
    $d = Connection::one('SELECT * FROM domains WHERE name = :n AND user_id = :u',
        ['n' => $domain, 'u' => (int)$me['id']]);
    if (is_array($d)) {
        \Fpanel\Service\DomainManager::rebuildFor((string)$me['username'], $d);
    }
    return ['ok' => true, 'error' => null,
            'message' => 'App ' . $r['name'] . ' created and running on port ' . $r['port'] . '.'];
});

$appsAction('/apps/action', function (array $me, Request $req): array {
    $id  = (int)$req->post_('app', 0);
    $act = (string)$req->post_('act', '');
    $u   = (string)$me['username'];
    $r = match ($act) {
        'start'   => AppRuntime::start($u, $id),
        'stop'    => AppRuntime::stop($u, $id),
        'restart' => AppRuntime::restart($u, $id),
        default   => ['ok' => false, 'error' => 'Unknown action.'],
    };
    Audit::log('app.' . ($act !== '' ? $act : 'unknown'), (int)$me['id'], $u, 'app',
        (string)$id, $req->ip(), $r['ok'] ? 'ok' : 'error', []);
    if (!$r['ok']) {
        return ['ok' => false, 'error' => $r['error']];
    }
    return ['ok' => true, 'error' => null, 'message' => 'App ' . $act . ' succeeded.'];
});

$router->post('/apps/logs', function (Request $req) use ($auth, $appsView): Response {
    $me = $auth->user();
    if ($me === null) {
        return Response::redirect('/login');
    }
    if (!Csrf::check($req->cookie(Csrf::COOKIE), $req->post_('_csrf'))) {
        return Response::text('419 invalid CSRF', 419);
    }
    $id = (int)$req->post_('app', 0);
    $r  = AppRuntime::logs((string)$me['username'], $id, 80);
    if (!$r['ok']) {
        return Response::redirect('/apps?err=' . rawurlencode((string)$r['error']));
    }
    $name = (string)Connection::value(
        'SELECT name FROM runtime_apps WHERE id = :i AND user_id = :u',
        ['i' => $id, 'u' => (int)$me['id']]);
    return $appsView($req, null, null, (string)$r['log'], $name);
});

$appsAction('/apps/delete', function (array $me, Request $req): array {
    $id = (int)$req->post_('app', 0);
    $u  = (string)$me['username'];
    $r  = AppRuntime::delete($u, $id);
    Audit::log('app.delete', (int)$me['id'], $u, 'app', (string)$id, $req->ip(),
        $r['ok'] ? 'ok' : 'error', []);
    if (!$r['ok']) {
        return ['ok' => false, 'error' => $r['error']];
    }
    return ['ok' => true, 'error' => null, 'message' => 'App removed from the panel.'];
});

$appsAction('/apps/redeploy', function (array $me, Request $req): array {
    $domain = (string)$req->post_('domain', '');
    $d = Connection::one('SELECT * FROM domains WHERE name = :n AND user_id = :u',
        ['n' => $domain, 'u' => (int)$me['id']]);
    if (!is_array($d)) {
        return ['ok' => false, 'error' => 'Domain not found.'];
    }
    \Fpanel\Service\DomainManager::rebuildFor((string)$me['username'], $d);
    return ['ok' => true, 'error' => null, 'message' => 'Domain vhost rebuilt.'];
});

// --- PHP Extensions: toggle per PHP version ----------------------------------
$extView = function (Request $req, ?string $err = null, ?string $ok = null) use ($page, $auth) {
    $me = $auth->user();
    if ($me === null) {
        return Response::redirect('/login');
    }
    $ver = (string)$req->query('ver', '');
    $u   = (string)$me['username'];
    $uid = (int)$me['id'];

    // In cPanel, Select PHP Version works at the ACCOUNT level: extensions and
    // php.ini apply to all of the user's domains, not one domain. That is why
    // there is no domain picker on this page; per-domain versions live in
    // MultiPHP Manager (/multiphp).
    $domains = Connection::all(
        'SELECT id, name, type FROM domains WHERE user_id = :u ORDER BY name',
        ['u' => $uid]
    );

    // php.ini values are shown once for the whole account. Overrides are merged
    // in order (last domain wins), then $mixed flags whether domains really
    // differ so the view can say so honestly.
    $merged = [];
    $mixed  = false;
    foreach ($domains as $dd) {
        $ov = PhpSettings::forDomain($u, (int)$dd['id']);
        if ($ov === []) {
            continue;
        }
        foreach ($ov as $k2 => $v2) {
            if (isset($merged[$k2]) && $merged[$k2] !== $v2) {
                $mixed = true;
            }
            $merged[$k2] = $v2;
        }
    }

    return $page('php-extensions', [
        'active'     => '/php-extensions',
        'title'      => 'Select PHP Version',
        'lead'       => 'PHP versions, extensions, and PHP Settings for all of your domains.',
        'icon'       => 'settings-2',
        'data'       => PhpExtensions::listing($ver),
        'domains'    => $domains,
        'nDomains'   => count($domains),
        'iniDefault' => PhpSettings::defaults(),
        'iniCurrent' => array_merge(PhpSettings::defaults(), $merged),
        'iniCustom'  => $merged !== [],
        'iniMixed'   => $mixed,
        'error'      => $err,
        'ok'         => $ok,
    ]);
};

$router->get('/php-extensions', function (Request $req) use ($extView): Response {
    // Toggle results are passed via the query string because the action POSTs
    // then redirects. Without this, the flash message would never show.
    $err = trim((string)$req->query('err', ''));
    $ok  = trim((string)$req->query('ok', ''));
    return $extView($req, $err === '' ? null : $err, $ok === '' ? null : $ok);
});

// ACCOUNT-level PHP version: applies to all domains whose php_version is empty
// (that is, the ones following the account version). Domains with an explicit
// version set by MultiPHP Manager are not touched.
$router->post('/php-extensions/version', function (Request $req) use ($auth, $extView): Response {
    $me = $auth->user();
    if ($me === null) {
        return Response::redirect('/login');
    }
    if (!Csrf::check($req->cookie(Csrf::COOKIE), $req->post_('_csrf'))) {
        return Response::text('419 invalid CSRF', 419);
    }
    if (($me['role'] ?? '') !== 'admin') {
        return Response::text('403 admins only', 403);
    }
    $u   = (string)$me['username'];
    $ver = (string)$req->post_('version', '');
    if (!in_array($ver, Vhost::installedPhpVersions(), true)) {
        return Response::redirect('/php-extensions?err=' . rawurlencode('Unknown PHP version.'));
    }

    // Stored in the settings table so other views can use it as a reference.
    Connection::run(
        'INSERT INTO settings (key, value, updated_at) VALUES (:k, :v, :t)
         ON CONFLICT(key) DO UPDATE SET value = :v2, updated_at = :t2',
        ['k' => 'php_version', 'v' => $ver, 't' => gmdate('c'), 'v2' => $ver, 't2' => gmdate('c')]
    );

    $targets = Connection::all(
        'SELECT * FROM domains
          WHERE user_id = :u AND type <> :static AND (php_version IS NULL OR php_version = :empty)',
        ['u' => (int)$me['id'], 'static' => 'static', 'empty' => '']
    );
    $changed = 0;
    foreach ($targets as $d) {
        Connection::run('UPDATE domains SET php_version = :v WHERE id = :i',
            ['v' => $ver, 'i' => (int)$d['id']]);
        DomainManager::rebuildFor($u, $d + ['php_version' => $ver]);
        $changed++;
    }
    Audit::log('php.version', (int)$me['id'], $u, 'account', 'php', $req->ip(), 'ok',
        ['version' => $ver, 'domains' => $changed]);
    return Response::redirect('/php-extensions?ver=' . rawurlencode($ver)
        . '&ok=' . rawurlencode("PHP $ver applied to $changed domain(s)."));
});

// Apply all extensions for one version at once (phpSelector style:
// a single Apply button, not one request per extension).
$router->post('/php-extensions/apply', function (Request $req) use ($auth, $extView): Response {
    $me = $auth->user();
    if ($me === null) {
        return Response::redirect('/login');
    }
    if (!Csrf::check($req->cookie(Csrf::COOKIE), $req->post_('_csrf'))) {
        return Response::text('419 invalid CSRF', 419);
    }
    if (($me['role'] ?? '') !== 'admin') {
        return Response::text('403 admins only', 403);
    }
    $ver = (string)$req->post_('version', '');
    $cur = (array)$req->post_('cur', []);
    $on  = (array)$req->post_('on', []);

    // Only extension names that really exist in this version are processed,
    // so a crafted request cannot touch other files.
    $known = [];
    foreach ((array)(PhpExtensions::listing($ver)['extensions'] ?? []) as $x) {
        $known[(string)$x['name']] = true;
    }

    $changed = [];
    $errors  = [];
    foreach ($cur as $ext => $was) {
        $ext = (string)$ext;
        if (!isset($known[$ext])) {
            continue;
        }
        $want = isset($on[$ext]);
        if ($want === ((string)$was === '1')) {
            continue; // unchanged, do not restart the pool needlessly
        }
        $r = PhpExtensions::toggle($ver, $ext, $want);
        if ($r['ok']) {
            $changed[] = $ext;
        } else {
            $errors[] = $ext . ': ' . (string)$r['error'];
        }
    }
    Audit::log('php.extensions.apply', (int)$me['id'], (string)$me['username'], 'extension',
        implode(',', $changed), $req->ip(), $errors === [] ? 'ok' : 'error',
        ['version' => $ver, 'changed' => $changed]);

    $back = '/php-extensions?ver=' . rawurlencode($ver);
    if ($errors !== []) {
        return Response::redirect($back . '&err=' . rawurlencode(implode('; ', $errors)));
    }
    $msg = $changed === []
        ? 'No extension changes.'
        : count($changed) . ' extensions updated for PHP ' . $ver . '.';
    return Response::redirect($back . '&ok=' . rawurlencode($msg));
});

// --- MultiPHP Manager: PHP version per domain -------------------------------
$multiphpView = function (Request $req, ?string $err = null, ?string $ok = null) use ($page, $auth): Response {
    $me = $auth->user();
    if ($me === null) {
        return Response::redirect('/login');
    }
    return $page('multiphp', [
        'active'    => '/multiphp',
        'title'     => 'MultiPHP Manager',
        'lead'      => 'Choose the PHP version for each domain.',
        'icon'      => 'layers',
        'versions'  => Vhost::installedPhpVersions(),
        'rows'      => Connection::all(
            'SELECT id, name, type, COALESCE(php_version, "") AS php_version
               FROM domains WHERE user_id = :u ORDER BY name',
            ['u' => (int)$me['id']]
        ),
        'error'     => $err,
        'ok'        => $ok,
    ]);
};

$router->get('/multiphp', function (Request $req) use ($multiphpView): Response {
    $err = trim((string)$req->query('err', ''));
    $ok  = trim((string)$req->query('ok', ''));
    return $multiphpView($req, $err === '' ? null : $err, $ok === '' ? null : $ok);
});

$router->post('/multiphp/apply', function (Request $req) use ($auth, $multiphpView): Response {
    $me = $auth->user();
    if ($me === null) {
        return Response::redirect('/login');
    }
    if (!Csrf::check($req->cookie(Csrf::COOKIE), $req->post_('_csrf'))) {
        return Response::text('419 invalid CSRF', 419);
    }
    if (($me['role'] ?? '') !== 'admin') {
        return Response::text('403 admins only', 403);
    }
    $u       = (string)$me['username'];
    $picked  = array_map('intval', array_keys((array)$req->post_('dom', [])));
    $vers    = (array)$req->post_('ver', []);
    $allowed = Vhost::installedPhpVersions();

    // Only domains owned by this user may be changed.
    // type <> 'static': static domains do not run PHP, so they have no
    // version. Either way, their version select is not shown in the view.
    $rows = $picked === [] ? [] : Connection::all(
        'SELECT * FROM domains WHERE user_id = :u AND type <> :static AND id IN (' .
        implode(',', array_fill(0, count($picked), '?')) . ')',
        array_merge([(int)$me['id'], 'static'], $picked)
    );

    $changed = 0;
    $bad     = [];
    foreach ($rows as $d) {
        $want = (string)($vers[(string)$d['id']] ?? $vers[(int)$d['id']] ?? '');
        if (!in_array($want, $allowed, true)) {
            continue;
        }
        if ((string)$d['php_version'] === $want) {
            continue;
        }
        Connection::run('UPDATE domains SET php_version = :v WHERE id = :i',
            ['v' => $want, 'i' => (int)$d['id']]);
        DomainManager::rebuildFor($u, $d + ['php_version' => $want]);
        $changed++;
    }
    Audit::log('php.multiphp', (int)$me['id'], $u, 'domain', implode(',', $picked), $req->ip(),
        $bad === [] ? 'ok' : 'error', ['changed' => $changed]);

    $back = '/multiphp';
    if ($changed === 0) {
        return Response::redirect($back . '?ok=' . rawurlencode('No versions changed.'));
    }
    return Response::redirect($back . '?ok=' . rawurlencode("PHP version updated for $changed domain(s)."));
});

$router->post('/php-extensions/toggle', function (Request $req) use ($auth, $extView): Response {
    $me = $auth->user();
    if ($me === null) {
        return Response::redirect('/login');
    }
    if (!Csrf::check($req->cookie(Csrf::COOKIE), $req->post_('_csrf'))) {
        return Response::text('419 invalid CSRF', 419);
    }
    $me = $auth->user();
    if (($me['role'] ?? '') !== 'admin') {
        return Response::text('403 admins only', 403);
    }
    $ver  = (string)$req->post_('version', '');
    $ext  = (string)$req->post_('ext', '');
    $on   = (string)$req->post_('state', '') === '1';
    $r    = PhpExtensions::toggle($ver, $ext, $on);
    Audit::log('php.extension', (int)$me['id'], (string)$me['username'], 'extension',
        $ext, $req->ip(), $r['ok'] ? 'ok' : 'error', ['version' => $ver, 'enabled' => $on]);
    $back = '/php-extensions?ver=' . rawurlencode($ver);
    // The extension checkbox form also sends the selected domain so the
    // redirect returns to the same settings panel, not to the first domain.
    $dom = trim((string)$req->post_('dom', ''));
    if ($dom !== '' && preg_match('/^[a-z0-9.-]+$/i', $dom)) {
        $back .= '&dom=' . rawurlencode($dom);
    }
    if (!$r['ok']) {
        return Response::redirect($back . '&err=' . rawurlencode((string)$r['error']));
    }
    return Response::redirect($back . '&ok=' . rawurlencode((string)$r['message']));
});

$router->post('/php-extensions/restore', function (Request $req) use ($auth, $extView): Response {
    $me = $auth->user();
    if ($me === null) {
        return Response::redirect('/login');
    }
    if (!Csrf::check($req->cookie(Csrf::COOKIE), $req->post_('_csrf'))) {
        return Response::text('419 invalid CSRF', 419);
    }
    if (($me['role'] ?? '') !== 'admin') {
        return Response::text('403 admins only', 403);
    }
    $ver = (string)$req->post_('version', '');
    $r   = PhpExtensions::restore($ver);
    Audit::log('php.extension_restore', (int)$me['id'], (string)$me['username'], 'extension',
        '*', $req->ip(), $r['ok'] ? 'ok' : 'error', ['version' => $ver]);
    $back = '/php-extensions?ver=' . rawurlencode($ver);
    return Response::redirect($back . ($r['ok'] ? '&ok=' . rawurlencode((string)$r['message'])
                                                : '&err=' . rawurlencode((string)$r['error'])));
});

// --- PHP Settings per-domain (PHP_VALUE) ------------------------------------
$router->post('/domains/php-settings', function (Request $req) use ($auth): Response {
    $me = $auth->user();
    if ($me === null) {
        return Response::redirect('/login');
    }
    if (!Csrf::check($req->cookie(Csrf::COOKIE), $req->post_('_csrf'))) {
        return Response::text('419 invalid CSRF', 419);
    }
    $id = (int)$req->post_('domain', 0);
    $u  = (string)$me['username'];
    $action = (string)$req->post_('act', 'save');

    // All fields prefixed with "ini_" are picked up at once; do not read them by
    // name so new directives are saved automatically too. The mapping from field
    // names to directives (including dotted ones like opcache.enable) lives in
    // PhpSettings::fromForm().
    $input = PhpSettings::fromForm($_POST);

    // scope=all: from the Select PHP Version page, php.ini applies to every
    // domain the user owns (not one domain), so each domain is saved with the
    // same values and the pool is reloaded once at the end.
    $scopeAll = (string)$req->post_('scope', '') === 'all';
    if ($scopeAll) {
        $ids = array_map('intval', array_column(Connection::all(
            'SELECT id FROM domains WHERE user_id = :u', ['u' => (int)$me['id']]
        ), 'id'));
        if ($ids === []) {
            return Response::redirect('/php-extensions?err=' . rawurlencode('No domains yet.'));
        }
        $okAll = true;
        $errAll = '';
        foreach ($ids as $did) {
            $rr = $action === 'reset'
                ? PhpSettings::reset($u, $did)
                : PhpSettings::save($u, $did, $input, false);
            if (!$rr['ok']) {
                $okAll  = false;
                $errAll = (string)$rr['error'];
                break;
            }
        }
        // Reload the pool per used version, once for each version.
        foreach (array_unique(array_column(Connection::all(
            'SELECT DISTINCT COALESCE(php_version, "8.3") AS v FROM domains WHERE user_id = :u',
            ['u' => (int)$me['id']]
        ), 'v')) as $pv) {
            PhpSettings::reloadPool((string)$pv);
        }
        Audit::log('domain.php_settings', (int)$me['id'], $u, 'account', 'all',
            $req->ip(), $okAll ? 'ok' : 'error', ['action' => $action, 'scope' => 'all']);

        $back2 = '/php-extensions';
        $sep2  = '?';
        if (!$okAll) {
            return Response::redirect($back2 . $sep2 . 'err=' . rawurlencode($errAll));
        }
        $msg2 = $action === 'reset'
            ? 'PHP Settings reset to the defaults for all domains.'
            : 'PHP Settings saved for ' . count($ids) . ' domain(s).';
        return Response::redirect($back2 . $sep2 . 'ok=' . rawurlencode($msg2));
    }

    $r = $action === 'reset'
        ? PhpSettings::reset($u, $id)
        : PhpSettings::save($u, $id, $input);

    Audit::log('domain.php_settings', (int)$me['id'], $u, 'domain', (string)$id,
        $req->ip(), $r['ok'] ? 'ok' : 'error', ['action' => $action]);

    // If the form was submitted from the PHP Extensions page, go back there; if
    // from the Domains page, stay on the Domains page as before.
    $back = '/domains';
    $to   = trim((string)$req->post_('back', ''));
    if (str_starts_with($to, '/php-extensions')) {
        $back = '/php-extensions?ver=' . rawurlencode(trim((string)$req->post_('ver', '')));
    }
    // The separator must follow $back: if a query string already exists, use "&".
    $sep = str_contains($back, '?') ? '&' : '?';
    if (!$r['ok']) {
        return Response::redirect($back . $sep . 'err=' . rawurlencode((string)$r['error']));
    }
    $msg = $action === 'reset' ? 'PHP settings restored to defaults.' : 'PHP settings saved.';
    return Response::redirect($back . $sep . 'ok=' . rawurlencode($msg));
});

$dbAction('/databases/reveal', function (array $me, Request $req): array {
    $r = MariaDb::reveal((string)$me['username'], (int)$req->post_('db', 0),
        (int)$req->post_('dbuser', 0));
    Audit::log('db.reveal', (int)$me['id'], (string)$me['username'], 'dbuser',
        (string)$req->post_('dbuser', ''), $req->ip(), 'ok', []);
    if (!$r['ok']) {
        return ['ok' => false, 'error' => $r['error']];
    }
    // Deliberately does not show the password in the URL: this is POST, so it does not reach history.
    return ['ok' => true, 'error' => null,
            'newCred' => ['db' => '', 'user' => '', 'password' => $r['password']]];
});

// --- Leech Protection --------------------------------------------------------
$leechView = static function (Request $req, ?string $err = null, ?string $ok = null) use ($page, $auth): Response {
    $me = $auth->user();
    if ($me === null) { return Response::redirect('/login'); }
    $u = (string)$me['username']; $uid = (int)$me['id'];
    $home = realpath(FileManager::home($u)) ?: FileManager::home($u);
    $pathIn = (string)$req->query('path', '');
    $abs = FileManager::resolve($u, $pathIn);
    if ($abs === null || !is_dir($abs)) { $abs = $home; }
    $absReal = realpath($abs) ?: $abs;
    if ($absReal !== $home && !str_starts_with($absReal, $home . '/')) { $absReal = $home; }
    $path = trim(substr($absReal, strlen($home)), '/');
    $domains = [];
    $docrels = [];
    foreach (Connection::all('SELECT id, name, docroot FROM domains WHERE user_id = :u ORDER BY name', ['u' => $uid]) as $d) {
        $dr = realpath((string)$d['docroot']) ?: (string)$d['docroot'];
        $rel = trim(substr($dr, strlen($home)), '/');
        $docrels[(int)$d['id']] = $rel;
        $domains[] = ['id' => (int)$d['id'], 'name' => (string)$d['name'], 'docroot_rel' => $rel];
    }
    $entries = [];
    foreach (@scandir($absReal, SCANDIR_SORT_ASCENDING) ?: [] as $name) {
        if ($name === '.' || $name === '..') { continue; }
        $childAbs = $absReal . '/' . $name;
        if (is_link($childAbs) || !is_dir($childAbs)) { continue; }
        $childRel = $path === '' ? $name : $path . '/' . $name;
        $scope = DirectoryPrivacy::scopeFor($u, $childRel);
        $prot = false;
        if ($scope !== null) {
            $rule = Leech::forPath((int)$scope['domain_id'], (string)$scope['rel']);
            $prot = $rule !== null && (int)$rule['enabled'] === 1;
        }
        $entries[] = ['name' => $name, 'rel' => $childRel, 'protected' => $prot];
    }
    $edit = null;
    $editRel = trim((string)$req->query('edit', ''), '/');
    if ($editRel !== '' && $err === null) {
        $eAbs = FileManager::resolve($u, $editRel);
        $eAbsReal = $eAbs !== null ? (realpath($eAbs) ?: $eAbs) : '';
        if ($eAbsReal === '' || !is_dir($eAbsReal) || ($eAbsReal !== $home && !str_starts_with($eAbsReal, $home . '/'))) {
            $err = 'The selected folder does not exist.';
        } else {
            $eRel = trim(substr($eAbsReal, strlen($home)), '/');
            $scope = DirectoryPrivacy::scopeFor($u, $eRel);
            $rule = null; $enabled = false; $protected = false;
            if ($scope !== null) {
                $rule = Connection::one('SELECT * FROM leech_rules WHERE domain_id = :d AND path = :p',
                    ['d' => (int)$scope['domain_id'], 'p' => (string)$scope['rel']]);
                $enabled = $rule !== null && (int)$rule['enabled'] === 1;
                $protected = $enabled;
            }
            $parent = dirname($eRel); if ($parent === '.' || $parent === '\\') { $parent = ''; }
            $hp = $scope !== null ? Leech::htpasswdFile((int)$scope['domain_id'], (string)$scope['rel']) : null;
            $edit = ['rel' => $eRel, 'abs' => $eAbsReal, 'scope' => $scope, 'rule' => $rule ?? [],
                     'enabled' => $enabled, 'protected' => $protected, 'parent' => $parent,
                     'usersFile' => $hp['file'] ?? ''];
        }
    }
    $qErr = $req->query('err'); $qOk = $req->query('ok');
    if ($qErr !== null && $qErr !== '') { $err = (string)$qErr; }
    if ($qOk !== null && $qOk !== '') { $ok = (string)$qOk; }
    $pathForView = $edit !== null ? (string)$edit['parent'] : $path;
    return $page('leech-protection', [
        'active' => '/security-overview', 'title' => 'Leech Protection',
        'path' => $pathForView, 'entries' => $entries, 'edit' => $edit,
        'domains' => $domains, 'home' => $home, 'error' => $err, 'ok' => $ok,
    ]);
};
$router->get('/leech-protection', fn (Request $req) => $leechView($req));
$router->post('/leech-protection/save', function (Request $req) use ($auth): Response {
    $me = $auth->user();
    if ($me === null) { return Response::redirect('/login'); }
    if (!Csrf::check($req->cookie(Csrf::COOKIE), $req->post_('_csrf'))) { return Response::text('419 invalid CSRF', 419); }
    $u = (string)$me['username'];
    $rel = trim((string)$req->post_('rel', ''), '/');
    $scope = DirectoryPrivacy::scopeFor($u, $rel);
    if ($scope === null) { return Response::redirect('/leech-protection?err=' . rawurlencode('This folder is not inside a domain document root.')); }
    $alert = $req->post_('alert_enabled') !== null ? (string)$req->post_('alert_email', '') : '';
    $r = Leech::save((int)$me['id'], $u, (int)$scope['domain_id'], (string)$scope['rel'],
        (int)$req->post_('max_logins', '4'), (string)$req->post_('redirect_url', ''),
        $alert, $req->post_('disable_compromised') !== null, true);
    $parent = dirname($rel); if ($parent === '.') { $parent = ''; }
    $back = '/leech-protection?path=' . rawurlencode($parent) . '&edit=' . rawurlencode($rel);
    return Response::redirect($back . ($r['ok'] ? '&ok=' . rawurlencode('Leech Protection settings saved.') : '&err=' . rawurlencode((string)$r['error'])));
});
$router->post('/leech-protection/disable', function (Request $req) use ($auth): Response {
    $me = $auth->user();
    if ($me === null) { return Response::redirect('/login'); }
    if (!Csrf::check($req->cookie(Csrf::COOKIE), $req->post_('_csrf'))) { return Response::text('419 invalid CSRF', 419); }
    $u = (string)$me['username'];
    $rel = trim((string)$req->post_('rel', ''), '/');
    $scope = DirectoryPrivacy::scopeFor($u, $rel);
    if ($scope === null) { return Response::redirect('/leech-protection?err=' . rawurlencode('This folder is not inside a domain document root.')); }
    $r = Leech::disable((int)$me['id'], $u, (int)$scope['domain_id'], (string)$scope['rel']);
    $parent = dirname($rel); if ($parent === '.') { $parent = ''; }
    $back = '/leech-protection?path=' . rawurlencode($parent) . '&edit=' . rawurlencode($rel);
    return Response::redirect($back . ($r['ok'] ? '&ok=' . rawurlencode('Leech Protection disabled.') : '&err=' . rawurlencode((string)$r['error'])));
});
// Internal auth_request target called by nginx from protected site vhosts.
$router->get('/_leech-check', function (Request $req): Response {
    $ip = (string)$req->ip();
    if (!in_array($ip, ['127.0.0.1', '::1'], true)) {
        return Response::text('', 403);
    }
    $status = Leech::check((int)$req->query('domain', '0'), (string)$req->query('path', ''),
        (string)($_SERVER['HTTP_X_FP_AUTH'] ?? ''), (string)($_SERVER['HTTP_X_FP_IP'] ?? $ip));
    $r = Response::text('', $status);
    if ($status === 401) {
        $r->withHeader('WWW-Authenticate', 'Basic realm="Leech Protection"');
    }
    return $r;
});

// --- Category tabs: Files / Databases --------------------------------------
$router->get('/files-overview', function (Request $req) use ($page, $auth): Response {
    $me = $auth->user();
    if ($me === null) { return Response::redirect('/login'); }
    return $page('files-overview', ['active' => '/files-overview', 'title' => 'Files']);
});
$router->get('/databases-overview', function (Request $req) use ($page, $auth): Response {
    $me = $auth->user();
    if ($me === null) { return Response::redirect('/login'); }
    return $page('databases-overview', ['active' => '/databases-overview', 'title' => 'Databases']);
});

// --- Files: File Manager (browse, upload, edit, rename, delete) ---
// --- Cron Jobs ---------------------------------------------------------------
// --- WordPress installer ----------------------------------------------------
// --- Resource Usage (per domain) ---------------------------------------------
$usageView = function (Request $req, ?string $err = null, ?string $ok = null) use ($page, $auth): Response {
    $me = $auth->user();
    if ($me === null) {
        return Response::redirect('/login');
    }
    $u = (string)$me['username'];
    return $page('usage', [
        'active'  => '/usage',
        'title'   => 'Resource Usage',
        'lead'    => 'Pemakaian disk, bandwidth, dan request per domain.',
        'icon'    => 'gauge',
        'rows'    => Usage::listing($u),
        'summary' => Usage::summary($u),
        'lastRun' => Usage::lastCollected(),
        'error'   => $err,
        'ok'      => $ok,
    ]);
};

$router->get('/usage', fn (Request $req) => $usageView($req));

// Recalculate now (admin). Normal collection runs hourly from cron.
$router->post('/usage/collect', function (Request $req) use ($auth, $usageView): Response {
    $me = $auth->user();
    if ($me === null) {
        return Response::redirect('/login');
    }
    if (!Csrf::check($req->cookie(Csrf::COOKIE), $req->post_('_csrf'))) {
        return Response::text('419 invalid CSRF', 419);
    }
    if (($me['role'] ?? '') !== 'admin') {
        return Response::text('403 admins only', 403);
    }
    $r = Usage::collect();
    Audit::log('usage.collect', (int)$me['id'], (string)$me['username'], 'system', 'all',
        $req->ip(), $r['ok'] ? 'ok' : 'error', []);
    if (!$r['ok']) {
        return Response::redirect('/usage?err=' . rawurlencode((string)$r['error']));
    }
    return Response::redirect('/usage?ok=' . rawurlencode((string)$r['message']));
});

// --- WordPress Manager (Softaculous-style installer + management) ------------
$wpQueryMsg = static function (Request $req, string $k): ?string {
    $v = $req->query($k);
    return ($v !== null && $v !== '') ? (string)$v : null;
};
$wpModalRedirect = static function (string $type, int $id, string $tab, bool $ok, string $msg): Response {
    return Response::redirect('/wordpress?modal=' . rawurlencode($type) . '&id=' . $id . '&tab=' . rawurlencode($tab) . '&' . ($ok ? 'ok=' : 'err=') . rawurlencode($msg));
};

$router->get('/wordpress', function (Request $req) use ($page, $auth, $wpQueryMsg): Response {
    $me = $auth->user();
    if ($me === null) { return Response::redirect('/login'); }
    $u = (string)$me['username'];
    $uid = (int)$me['id'];

    $items = [];
    foreach (Wp::listing($u) as $w) {
        $m = Wp::management($u, (int)$w['id']);
        $items[] = ['row' => $w, 'm' => !empty($m['ok']) ? $m['data'] : null, 'error' => !empty($m['ok']) ? null : (string)($m['error'] ?? 'Unavailable')];
    }

    $modal = (string)$req->query('modal', '');
    $allowedModals = ['plugins', 'themes', 'users', 'security', 'template', 'clone', 'sets'];
    if (!in_array($modal, $allowedModals, true)) { $modal = ''; }
    $id  = (int)$req->query('id', 0);
    $tab = (string)$req->query('tab', '');
    $q   = trim((string)$req->query('q', ''));
    $activeSite = null;
    $modalData = [];
    if (in_array($modal, ['plugins', 'themes', 'users', 'security', 'template', 'clone'], true)) {
        $m = Wp::management($u, $id);
        if (!empty($m['ok'])) {
            $activeSite = $m['data'];
        } else {
            $modal = '';
        }
    }
    if ($modal === 'plugins' && $activeSite !== null) {
        if (!in_array($tab, ['featured', 'installed', 'add', 'upload'], true)) { $tab = 'featured'; }
        $pl = Wp::plugins($u, $id);
        $installed = !empty($pl['ok']) ? $pl['data'] : [];
        $map = [];
        foreach ($installed as $p) { $map[(string)$p['name']] = $p; }
        $modalData = [
            'installed' => $installed, 'map' => $map,
            'search' => $tab === 'add' ? Wp::searchPlugins($q) : [], 'q' => $q,
        ];
    } elseif ($modal === 'themes' && $activeSite !== null) {
        if (!in_array($tab, ['installed', 'add', 'upload'], true)) { $tab = 'installed'; }
        $th = Wp::themes($u, $id);
        $modalData = [
            'installed' => !empty($th['ok']) ? $th['data'] : [],
            'search' => $tab === 'add' ? Wp::searchThemes($q) : [], 'q' => $q,
        ];
    } elseif ($modal === 'users' && $activeSite !== null) {
        if (!in_array($tab, ['password', 'add'], true)) { $tab = 'password'; }
        $us = Wp::users($u, $id);
        $modalData = ['users' => !empty($us['ok']) ? $us['data'] : []];
    } elseif ($modal === 'security' && $activeSite !== null) {
        $modalData = ['checks' => Wp::securityScan($u, $id)];
    } elseif ($modal === 'template' && $activeSite !== null) {
        $modalData = ['templates' => Wp::templates($u)];
    } elseif ($modal === 'clone' && $activeSite !== null) {
        $modalData = ['domains' => Connection::all('SELECT id, name FROM domains WHERE user_id = :u AND type = "php" ORDER BY name', ['u' => $uid])];
    } elseif ($modal === 'sets') {
        $modalData = ['selected' => Wp::savedPluginSet($u), 'next' => (string)$req->query('next', '/wordpress/install')];
    }

    return $page('wordpress', [
        'active'    => '/wordpress',
        'title'     => 'WordPress Management',
        'items'     => $items,
        'modal'     => $modal,
        'modalId'   => $id,
        'modalTab'  => $tab,
        'modalQ'    => $q,
        'activeSite'=> $activeSite,
        'modalData' => $modalData,
        'catalog'   => Wp::PLUGIN_CATALOG,
        'extraSets' => Wp::EXTRA_SETS,
        'error'     => $wpQueryMsg($req, 'err'),
        'ok'        => $wpQueryMsg($req, 'ok'),
    ]);
});

$router->get('/wordpress/scan', function (Request $req) use ($auth): Response {
    $me = $auth->user();
    if ($me === null) { return Response::redirect('/login'); }
    $r = Wp::scan((string)$me['username']);
    $n = count($r['added'] ?? []);
    Audit::log('wp.scan', (int)$me['id'], (string)$me['username'], 'wordpress', 'scan', $req->ip(), 'ok', ['added' => $n]);
    $names = array_map(static fn ($a) => $a['domain'] . ($a['in_dir'] !== '' ? '/' . $a['in_dir'] : ''), array_slice($r['added'] ?? [], 0, 6));
    $msg = $n === 0 ? 'Scan complete: no new WordPress installations found.' : 'Scan complete: ' . $n . ' new installation(s) added (' . implode(', ', $names) . ($n > 6 ? ', …' : '') . ').';
    return Response::redirect('/wordpress?ok=' . rawurlencode($msg));
});

// ---- Installer page (form / progress / success / remote import) --------------
$wpInstallView = static function (Request $req, array $extra = []) use ($page, $auth): Response {
    $me = $auth->user();
    if ($me === null) { return Response::redirect('/login'); }
    $u = (string)$me['username'];
    $uid = (int)$me['id'];
    $domains = Connection::all(
        'SELECT id, name, docroot FROM domains WHERE user_id = :u AND type = "php" ORDER BY name',
        ['u' => $uid]
    );
    foreach ($domains as &$d) {
        $d['ssl_live'] = LetsEncrypt::hasCert((string)$d['name']);
    }
    unset($d);
    $versions = Wp::versions();
    $latest = (string)($versions[0] ?? '');
    $base = [
        'active'   => '/wordpress',
        'title'    => 'WordPress Installer',
        'domains'  => $domains,
        'versions' => $versions,
        'latest'   => $latest,
        'catalog'  => Wp::PLUGIN_CATALOG,
        'extraSets'=> Wp::EXTRA_SETS,
        'languages'=> Wp::LANGUAGES,
        'error'    => null,
        'ok'       => null,
        'stage'    => 'form',
        'tab'      => 'install',
        'mode'     => 'quick',
    ];
    return $page('wordpress-install', array_merge($base, $extra));
};

$router->get('/wordpress/install', function (Request $req) use ($wpInstallView, $auth): Response {
    $me = $auth->user();
    if ($me === null) { return Response::redirect('/login'); }
    $u = (string)$me['username'];
    $tab = (string)$req->query('tab', 'install');
    if (!in_array($tab, ['install', 'overview', 'features', 'screenshots', 'demo', 'ratings', 'reviews', 'import'], true)) {
        $tab = 'install';
    }
    $err = ($req->query('err') !== null && $req->query('err') !== '') ? (string)$req->query('err') : null;
    $mode = (string)$req->query('mode', 'quick') === 'custom' ? 'custom' : 'quick';

    $versions = Wp::versions();
    $latest = (string)($versions[0] ?? '');
    $domains = Connection::all('SELECT id, name, docroot FROM domains WHERE user_id = :u AND type = "php" ORDER BY name', ['u' => (int)$me['id']]);
    foreach ($domains as &$d) { $d['ssl_live'] = LetsEncrypt::hasCert((string)$d['name']); }
    unset($d);
    $domainNames = array_column($domains, 'name');
    $selDomain = (string)$req->query('domain', '');
    if ($selDomain === '' || !in_array($selDomain, $domainNames, true)) {
        $selDomain = (string)($domainNames[0] ?? '');
    }
    $hasSsl = false;
    foreach ($domains as $d) { if ((string)$d['name'] === $selDomain) { $hasSsl = !empty($d['ssl_live']); break; } }
    $protocol = (string)$req->query('protocol', $hasSsl ? 'https' : 'http') === 'https' ? 'https' : 'http';
    if ($protocol === 'https' && !$hasSsl) { $protocol = 'http'; }
    $inDir = (string)$req->query('in_dir', 'wp');
    $verRaw = (string)$req->query('version', $latest);
    $version = in_array($verRaw, $versions, true) ? $verRaw : $latest;

    $tpl = Wp::template($u, (int)$req->query('template', 0));
    $tplData = $tpl['data'] ?? [];
    $savedSet = Wp::savedPluginSet($u);
    $checkedPlugins = $tplData !== [] ? [] : array_fill_keys($savedSet, true);
    $checkedSets = ['elementor' => !empty(Wp::EXTRA_SETS['elementor']['checked']), 'w3tc' => false];
    if ($tplData !== []) {
        $slugToKey = [];
        foreach (Wp::PLUGIN_CATALOG as $k => $p) { $slugToKey[$p['slug']] = $k; }
        foreach ((array)($tplData['plugins'] ?? []) as $slug) {
            if ($slug === 'w3-total-cache') { $checkedSets['w3tc'] = true; }
            elseif ($slug === 'elementor') { $checkedSets['elementor'] = true; }
            elseif (isset($slugToKey[$slug])) { $checkedPlugins[$slugToKey[$slug]] = true; }
        }
    }
    $defaults = [
        'protocol'   => $protocol,
        'domain'     => $selDomain,
        'in_dir'     => $inDir,
        'version'    => $version,
        'site_title' => (string)($tplData['site_title'] ?? 'My Blog'),
        'site_desc'  => (string)($tplData['site_desc'] ?? 'My WordPress Blog'),
        'language'   => isset(Wp::LANGUAGES[(string)($tplData['language'] ?? '')]) ? (string)$tplData['language'] : 'en_US',
        'admin_user' => $u,
        'admin_email'=> (string)($me['email'] ?? ('admin@' . $selDomain)),
        'plugins'    => $checkedPlugins,
        'sets'       => $checkedSets,
    ];
    return $wpInstallView($req, [
        'stage'     => 'form',
        'tab'       => $tab,
        'mode'      => $mode,
        'defaults'  => $defaults,
        'templates' => Wp::templates($u),
        'templateId'=> (int)($tpl['id'] ?? 0),
        'error'     => $err,
        'ok'        => ($req->query('ok') !== null && $req->query('ok') !== '') ? (string)$req->query('ok') : null,
    ]);
});

$router->post('/wordpress/install', function (Request $req) use ($auth): Response {
    $me = $auth->user();
    if ($me === null) { return Response::redirect('/login'); }
    if (!Csrf::check($req->cookie(Csrf::COOKIE), $req->post_('_csrf'))) {
        return Response::text('419 invalid CSRF', 419);
    }
    $opts = [
        'version'        => (string)$req->post_('version', ''),
        'title'          => (string)$req->post_('title', ''),
        'desc'           => (string)$req->post_('desc', ''),
        'protocol'       => (string)$req->post_('protocol', ''),
        'in_dir'         => (string)$req->post_('in_dir', ''),
        'admin_user'     => (string)$req->post_('admin_user', ''),
        'admin_password' => (string)$req->post_('admin_password', ''),
        'admin_email'    => (string)$req->post_('admin_email', ''),
        'is_staging'     => (string)$req->post_('is_staging', '') === '1',
        'language'       => (string)$req->post_('language', 'en_US'),
        'multisite'      => (string)$req->post_('multisite', '') === '1',
        'disable_cron'   => (string)$req->post_('disable_cron', '') === '1',
        'debug_mode'     => (string)$req->post_('debug_mode', '') === '1',
        'auto_core'      => (string)$req->post_('auto_core', 'minor'),
        'plugins'        => (array)$req->post_('plugins', []),
        'sets'           => (array)$req->post_('sets', []),
        'email_to'       => (string)$req->post_('email_to', ''),
    ];
    $r = Wp::startInstall((string)$me['username'], (string)$req->post_('domain', ''), $opts);
    if (empty($r['ok'])) {
        return Response::redirect('/wordpress/install?err=' . rawurlencode((string)$r['error']));
    }
    return Response::redirect('/wordpress/install/progress?job=' . (int)($r['job'] ?? 0));
});

$router->get('/wordpress/install/progress', function (Request $req) use ($page, $auth): Response {
    $me = $auth->user();
    if ($me === null) { return Response::redirect('/login'); }
    $u = (string)$me['username'];
    $jobId = (int)$req->query('job', 0);
    $job = $jobId > 0 ? Wp::jobFor($u, $jobId) : Wp::latestJob($u);
    if ($job === null) { return Response::redirect('/wordpress/install'); }
    if ((string)($job['state'] ?? '') === 'done') {
        return Response::redirect('/wordpress/install/done?job=' . (int)$job['job']);
    }
    $versions = Wp::versions();
    return $page('wordpress-install', [
        'active' => '/wordpress', 'title' => 'Installing WordPress',
        'stage' => 'progress', 'job' => $job, 'tab' => 'install', 'mode' => 'quick',
        'versions' => $versions, 'latest' => (string)($versions[0] ?? ''),
        'domains' => [], 'templates' => [], 'catalog' => Wp::PLUGIN_CATALOG,
        'extraSets' => Wp::EXTRA_SETS, 'languages' => Wp::LANGUAGES,
        'defaults' => [], 'templateId' => 0, 'error' => null, 'ok' => null,
    ]);
});

$router->get('/wordpress/install/done', function (Request $req) use ($page, $auth): Response {
    $me = $auth->user();
    if ($me === null) { return Response::redirect('/login'); }
    $u = (string)$me['username'];
    $jobId = (int)$req->query('job', 0);
    $job = $jobId > 0 ? Wp::jobFor($u, $jobId) : Wp::latestJob($u);
    if ($job === null || (string)($job['state'] ?? '') !== 'done') {
        return Response::redirect('/wordpress/install');
    }
    $versions = Wp::versions();
    return $page('wordpress-install', [
        'active' => '/wordpress', 'title' => 'WordPress Installed',
        'stage' => 'done', 'job' => $job, 'tab' => 'install', 'mode' => 'quick',
        'versions' => $versions, 'latest' => (string)($versions[0] ?? ''),
        'domains' => [], 'templates' => [], 'catalog' => Wp::PLUGIN_CATALOG,
        'extraSets' => Wp::EXTRA_SETS, 'languages' => Wp::LANGUAGES,
        'defaults' => [], 'templateId' => 0, 'error' => null, 'ok' => null,
    ]);
});

$router->get('/wordpress/job', function (Request $req) use ($auth): Response {
    $me = $auth->user();
    if ($me === null) { return Response::json(['ok' => false, 'error' => 'login required'], 401); }
    $u = (string)$me['username'];
    $id = (int)$req->query('id', 0);
    $j = $id > 0 ? Wp::jobFor($u, $id) : Wp::latestJob($u);
    if ($j === null) { return Response::json(['ok' => false, 'error' => 'no job']); }
    $state = (string)($j['state'] ?? '');
    $step  = (string)($j['step'] ?? '');
    $steps = [];
    foreach ((array)($j['steps'] ?? []) as $h) {
        if (!is_array($h)) { continue; }
        $label = Wp::friendlyStep((string)($h['step'] ?? ''));
        // Collapse consecutive progress updates from the same phase.
        if ($steps !== [] && $steps[count($steps) - 1]['label'] === $label) {
            $steps[count($steps) - 1]['percent'] = (int)($h['percent'] ?? 0);
            continue;
        }
        $steps[] = [
            'raw'     => (string)($h['step'] ?? ''),
            'label'   => $label,
            'percent' => (int)($h['percent'] ?? 0),
            'at'      => (int)($h['at'] ?? 0),
        ];
    }
    $started = isset($j['started']) ? (int)strtotime((string)$j['started'] . ' UTC') : 0;
    return Response::json([
        'ok'         => true,
        'job'        => (int)($j['job'] ?? 0),
        'domain'     => (string)($j['domain'] ?? ''),
        'in_dir'     => (string)($j['in_dir'] ?? ''),
        'state'      => $state,
        'step'       => $step,
        'step_label' => Wp::friendlyStep($step),
        'percent'    => isset($j['percent']) ? (int)$j['percent'] : ($state === 'done' ? 100 : Wp::percentFor($step)),
        'running'    => $state === 'running',
        'steps'      => $steps,
        'started'    => $started,
        'warnings'   => (array)($j['warnings'] ?? []),
        'url'        => (string)($j['url'] ?? ''),
        'admin_url'  => (string)($j['admin_url'] ?? ''),
    ]);
});

$router->get('/wordpress/remote-import', function (Request $req) use ($page, $auth): Response {
    $me = $auth->user();
    if ($me === null) { return Response::redirect('/login'); }
    $domains = Connection::all('SELECT id, name FROM domains WHERE user_id = :u AND type = "php" ORDER BY name', ['u' => (int)$me['id']]);
    $versions = Wp::versions();
    return $page('wordpress-install', [
        'active' => '/wordpress', 'title' => 'Remote Import',
        'stage' => 'remote', 'tab' => 'import', 'mode' => 'quick',
        'domains' => $domains, 'versions' => $versions, 'latest' => (string)($versions[0] ?? ''),
        'templates' => [], 'catalog' => Wp::PLUGIN_CATALOG, 'extraSets' => Wp::EXTRA_SETS,
        'languages' => Wp::LANGUAGES, 'defaults' => [], 'templateId' => 0,
        'error' => ($req->query('err') !== null && $req->query('err') !== '') ? (string)$req->query('err') : null,
        'ok' => ($req->query('ok') !== null && $req->query('ok') !== '') ? (string)$req->query('ok') : null,
    ]);
});

$router->post('/wordpress/remote-import', function (Request $req) use ($auth): Response {
    $me = $auth->user();
    if ($me === null) { return Response::redirect('/login'); }
    if (!Csrf::check($req->cookie(Csrf::COOKIE), $req->post_('_csrf'))) { return Response::text('419 invalid CSRF', 419); }
    $r = Wp::remoteImport((string)$me['username'], (string)$req->post_('url', ''), (string)$req->post_('domain', ''), (string)$req->post_('in_dir', ''));
    Audit::log('wp.remote_import', (int)$me['id'], (string)$me['username'], 'wordpress', 'remote', $req->ip(), !empty($r['ok']) ? 'ok' : 'error', []);
    return Response::redirect('/wordpress/remote-import?' . (!empty($r['ok']) ? 'ok=' . rawurlencode((string)$r['message']) : 'err=' . rawurlencode((string)$r['error'])));
});

// ---- Management actions ------------------------------------------------------
$router->get('/wordpress/{id}/manage', function (Request $req, array $params) use ($auth): Response {
    $me = $auth->user();
    if ($me === null) { return Response::redirect('/login'); }
    $id = (int)($params['id'] ?? 0);
    $w = Wp::own((string)$me['username'], $id);
    if ($w === null) {
        return Response::redirect('/wordpress?err=' . rawurlencode('Installation not found.'));
    }
    return Response::redirect('/wordpress?site=' . $id . '#wp-site-' . $id);
});

$router->post('/wordpress/{id}/site-info', function (Request $req, array $params) use ($auth): Response {
    $me = $auth->user();
    if ($me === null) { return Response::redirect('/login'); }
    if (!Csrf::check($req->cookie(Csrf::COOKIE), $req->post_('_csrf'))) { return Response::text('419 invalid CSRF', 419); }
    $id = (int)($params['id'] ?? 0);
    $name = (string)$req->post_('blogname', '');
    $r = Wp::renameSite((string)$me['username'], $id, $name);
    Audit::log('wp.site_info', (int)$me['id'], (string)$me['username'], 'wp_site', (string)$id, $req->ip(), !empty($r['ok']) ? 'ok' : 'error', ['blogname' => $name]);
    if ($req->wantsJson()) {
        return Response::json(['ok' => !empty($r['ok']), 'error' => $r['error'] ?? null, 'message' => $r['message'] ?? null]);
    }
    return Response::redirect('/wordpress?site=' . $id . '&' . (!empty($r['ok']) ? 'ok=' . rawurlencode('Site name saved.') : 'err=' . rawurlencode((string)$r['error'])) . '#wp-site-' . $id);
});

$router->post('/wordpress/{id}/settings', function (Request $req, array $params) use ($auth): Response {
    $me = $auth->user();
    if ($me === null) { return Response::redirect('/login'); }
    if (!Csrf::check($req->cookie(Csrf::COOKIE), $req->post_('_csrf'))) { return Response::text('419 invalid CSRF', 419); }
    $id = (int)($params['id'] ?? 0);
    $in = [];
    if ($req->post_('auto_core') !== null) { $in['auto_core'] = (string)$req->post_('auto_core'); }
    foreach (['auto_plugins', 'auto_themes', 'search_visible', 'cron_enabled', 'debug_mode'] as $k) {
        if ($req->post_($k) !== null) { $in[$k] = (string)$req->post_($k) === '1'; }
    }
    $r = Wp::saveSettings((string)$me['username'], $id, $in);
    if (!empty($r['ok'])) {
        Audit::log('wp.settings', (int)$me['id'], (string)$me['username'], 'wp_site', (string)$id, $req->ip(), 'ok', array_keys($in));
    }
    if ($req->wantsJson()) {
        return Response::json(['ok' => !empty($r['ok']), 'error' => $r['error'] ?? null, 'message' => $r['message'] ?? null]);
    }
    return Response::redirect('/wordpress?site=' . $id . '&' . (!empty($r['ok']) ? 'ok=' . rawurlencode('Configuration saved.') : 'err=' . rawurlencode((string)$r['error'])) . '#wp-site-' . $id);
});

$router->post('/wordpress/bulk', function (Request $req) use ($auth): Response {
    $me = $auth->user();
    if ($me === null) { return Response::redirect('/login'); }
    if (!Csrf::check($req->cookie(Csrf::COOKIE), $req->post_('_csrf'))) { return Response::text('419 invalid CSRF', 419); }
    $action = (string)$req->post_('action', '');
    $ids = array_map('intval', (array)$req->post_('ids', []));
    if ($ids === [] || !in_array($action, ['remove', 'uninstall', 'staging', 'production'], true)) {
        return Response::redirect('/wordpress?err=' . rawurlencode('Select at least one installation and an action.'));
    }
    $done = 0; $errors = [];
    foreach ($ids as $id) {
        $w = Wp::own((string)$me['username'], $id);
        if ($w === null) { continue; }
        if ($action === 'remove') { $r = Wp::forget((string)$me['username'], $id); }
        elseif ($action === 'uninstall') { $r = Wp::uninstall((string)$me['username'], $id); }
        else { $r = Wp::setStaging((string)$me['username'], $id, $action === 'staging'); }
        if (!empty($r['ok'])) { $done++; } else { $errors[] = (string)($w['domain_name'] ?? $id) . ': ' . (string)($r['error'] ?? 'failed'); }
    }
    Audit::log('wp.bulk', (int)$me['id'], (string)$me['username'], 'wp_site', implode(',', $ids), $req->ip(), $errors === [] ? 'ok' : 'error', ['action' => $action, 'done' => $done]);
    if ($errors !== []) {
        return Response::redirect('/wordpress?err=' . rawurlencode($done . ' done; ' . implode('; ', array_slice($errors, 0, 3))));
    }
    return Response::redirect('/wordpress?ok=' . rawurlencode('Bulk action "' . $action . '" applied to ' . $done . ' installation(s).'));
});

$router->get('/wordpress/{id}/preview', function (Request $req, array $params) use ($auth): Response {
    $me = $auth->user();
    if ($me === null) { return Response::text('Login required', 401); }
    $m = Wp::management((string)$me['username'], (int)($params['id'] ?? 0));
    if (empty($m['ok'])) { return Response::text('Preview unavailable', 404); }
    $html = Wp::previewHtml((string)$m['data']['siteurl']);
    return Response::html($html)
        ->withHeader('Content-Security-Policy', 'sandbox')
        ->withHeader('Cache-Control', 'private, max-age=30')
        ->withHeader('X-Content-Type-Options', 'nosniff');
});

$router->post('/wordpress/update', function (Request $req) use ($auth): Response {
    $me = $auth->user();
    if ($me === null) { return Response::redirect('/login'); }
    if (!Csrf::check($req->cookie(Csrf::COOKIE), $req->post_('_csrf'))) { return Response::text('419 invalid CSRF', 419); }
    $parts = '';
    foreach (['core', 'plugins', 'themes'] as $p) {
        if ($req->post_('part_' . $p) === '1') { $parts .= ($parts === '' ? '' : ',') . $p; }
    }
    $r = Wp::startUpdate((string)$me['username'], (int)$req->post_('id', '0'), $parts);
    Audit::log('wp.update', (int)$me['id'], (string)$me['username'], 'wordpress', (string)$req->post_('id', ''), $req->ip(), !empty($r['ok']) ? 'ok' : 'error', ['parts' => $parts]);
    return Response::redirect('/wordpress?' . (!empty($r['ok']) ? 'ok=' . rawurlencode((string)$r['message']) : 'err=' . rawurlencode((string)$r['error'])));
});

$router->post('/wordpress/login', function (Request $req) use ($auth): Response {
    $me = $auth->user();
    if ($me === null) { return Response::redirect('/login'); }
    if (!Csrf::check($req->cookie(Csrf::COOKIE), $req->post_('_csrf'))) { return Response::text('419 invalid CSRF', 419); }
    $id = (int)$req->post_('id', '0');
    $r  = Wp::loginUrl((string)$me['username'], $id);
    if (empty($r['ok'])) {
        return Response::redirect('/wordpress?err=' . rawurlencode((string)$r['error']));
    }
    Audit::log('wp.login', (int)$me['id'], (string)$me['username'], 'wp_site', (string)$id, $req->ip(), 'ok', ['user' => $r['user'] ?? '']);
    return Response::redirect((string)$r['url']);
});

$router->post('/wordpress/staging', function (Request $req) use ($auth): Response {
    $me = $auth->user();
    if ($me === null) { return Response::redirect('/login'); }
    if (!Csrf::check($req->cookie(Csrf::COOKIE), $req->post_('_csrf'))) { return Response::text('419 invalid CSRF', 419); }
    $id  = (int)$req->post_('id', '0');
    $cur = Wp::own((string)$me['username'], $id);
    $r   = Wp::setStaging((string)$me['username'], $id, $cur === null || (int)$cur['is_staging'] !== 1);
    Audit::log('wp.staging', (int)$me['id'], (string)$me['username'], 'wordpress', (string)$id, $req->ip(), !empty($r['ok']) ? 'ok' : 'error', []);
    return Response::redirect('/wordpress?' . (!empty($r['ok']) ? 'ok=' . rawurlencode((string)$r['message']) : 'err=' . rawurlencode((string)$r['error'])));
});

$router->post('/wordpress/forget', function (Request $req) use ($auth): Response {
    $me = $auth->user();
    if ($me === null) { return Response::redirect('/login'); }
    if (!Csrf::check($req->cookie(Csrf::COOKIE), $req->post_('_csrf'))) { return Response::text('419 invalid CSRF', 419); }
    $id = (int)$req->post_('id', 0);
    $r  = Wp::forget((string)$me['username'], $id);
    Audit::log('wp.forget', (int)$me['id'], (string)$me['username'], 'wp_site', (string)$id, $req->ip(), !empty($r['ok']) ? 'ok' : 'error', []);
    return Response::redirect('/wordpress?' . (!empty($r['ok']) ? 'ok=' . rawurlencode((string)$r['message']) : 'err=' . rawurlencode((string)$r['error'])));
});

$router->post('/wordpress/uninstall', function (Request $req) use ($auth): Response {
    $me = $auth->user();
    if ($me === null) { return Response::redirect('/login'); }
    if (!Csrf::check($req->cookie(Csrf::COOKIE), $req->post_('_csrf'))) { return Response::text('419 invalid CSRF', 419); }
    $id = (int)$req->post_('id', 0);
    $r  = Wp::uninstall((string)$me['username'], $id);
    Audit::log('wp.uninstall', (int)$me['id'], (string)$me['username'], 'wp_site', (string)$id, $req->ip(), !empty($r['ok']) ? 'ok' : 'error', []);
    return Response::redirect('/wordpress?' . (!empty($r['ok']) ? 'ok=' . rawurlencode((string)$r['message']) : 'err=' . rawurlencode((string)$r['error'])));
});

// ---- Backup / restore / clone / templates ------------------------------------
$router->post('/wordpress/{id}/backup', function (Request $req, array $params) use ($auth): Response {
    $me = $auth->user();
    if ($me === null) { return Response::redirect('/login'); }
    if (!Csrf::check($req->cookie(Csrf::COOKIE), $req->post_('_csrf'))) { return Response::text('419 invalid CSRF', 419); }
    $id = (int)($params['id'] ?? 0);
    $r = Wp::backup((string)$me['username'], $id);
    Audit::log('wp.backup', (int)$me['id'], (string)$me['username'], 'wp_site', (string)$id, $req->ip(), !empty($r['ok']) ? 'ok' : 'error', []);
    return Response::redirect('/wordpress?site=' . $id . '&' . (!empty($r['ok']) ? 'ok=' . rawurlencode((string)$r['message']) : 'err=' . rawurlencode((string)$r['error'])) . '#wp-site-' . $id);
});

$router->post('/wordpress/{id}/restore', function (Request $req, array $params) use ($auth): Response {
    $me = $auth->user();
    if ($me === null) { return Response::redirect('/login'); }
    if (!Csrf::check($req->cookie(Csrf::COOKIE), $req->post_('_csrf'))) { return Response::text('419 invalid CSRF', 419); }
    $id = (int)($params['id'] ?? 0);
    $r = Wp::restore((string)$me['username'], $id);
    Audit::log('wp.restore', (int)$me['id'], (string)$me['username'], 'wp_site', (string)$id, $req->ip(), !empty($r['ok']) ? 'ok' : 'error', []);
    return Response::redirect('/wordpress?site=' . $id . '&' . (!empty($r['ok']) ? 'ok=' . rawurlencode((string)$r['message']) : 'err=' . rawurlencode((string)$r['error'])) . '#wp-site-' . $id);
});

$router->post('/wordpress/{id}/clone', function (Request $req, array $params) use ($auth, $wpModalRedirect): Response {
    $me = $auth->user();
    if ($me === null) { return Response::redirect('/login'); }
    if (!Csrf::check($req->cookie(Csrf::COOKIE), $req->post_('_csrf'))) { return Response::text('419 invalid CSRF', 419); }
    $id = (int)($params['id'] ?? 0);
    $r = Wp::cloneSite((string)$me['username'], $id, (int)$req->post_('target_domain_id', '0'), (string)$req->post_('in_dir', ''));
    Audit::log('wp.clone', (int)$me['id'], (string)$me['username'], 'wp_site', (string)$id, $req->ip(), !empty($r['ok']) ? 'ok' : 'error', []);
    if (!empty($r['ok'])) {
        return Response::redirect('/wordpress?ok=' . rawurlencode((string)$r['message']));
    }
    return $wpModalRedirect('clone', $id, '', false, (string)$r['error']);
});

$router->post('/wordpress/plugin-sets', function (Request $req) use ($auth): Response {
    $me = $auth->user();
    if ($me === null) { return Response::redirect('/login'); }
    if (!Csrf::check($req->cookie(Csrf::COOKIE), $req->post_('_csrf'))) { return Response::text('419 invalid CSRF', 419); }
    $keys = (array)$req->post_('plugins', []);
    Wp::savePluginSet((string)$me['username'], $keys);
    Audit::log('wp.plugin_set.save', (int)$me['id'], (string)$me['username'], 'wordpress', 'sets', $req->ip(), 'ok', ['count' => count($keys)]);
    $next = (string)$req->post_('next', '/wordpress/install');
    if (!str_starts_with($next, '/') || str_starts_with($next, '//')) { $next = '/wordpress/install'; }
    return Response::redirect($next . (str_contains($next, '?') ? '&' : '?') . 'ok=' . rawurlencode('Plugin set saved (' . count($keys) . ' plugin(s)).'));
});

$router->post('/wordpress/{id}/templates', function (Request $req, array $params) use ($auth, $wpModalRedirect): Response {
    $me = $auth->user();
    if ($me === null) { return Response::redirect('/login'); }
    if (!Csrf::check($req->cookie(Csrf::COOKIE), $req->post_('_csrf'))) { return Response::text('419 invalid CSRF', 419); }
    $id = (int)($params['id'] ?? 0);
    $r = Wp::createTemplate((string)$me['username'], $id, (string)$req->post_('name', ''));
    Audit::log('wp.template.create', (int)$me['id'], (string)$me['username'], 'wp_site', (string)$id, $req->ip(), !empty($r['ok']) ? 'ok' : 'error', []);
    return $wpModalRedirect('template', $id, '', !empty($r['ok']), !empty($r['ok']) ? (string)$r['message'] : (string)$r['error']);
});

$router->post('/wordpress/templates/{tid}/delete', function (Request $req, array $params) use ($auth): Response {
    $me = $auth->user();
    if ($me === null) { return Response::redirect('/login'); }
    if (!Csrf::check($req->cookie(Csrf::COOKIE), $req->post_('_csrf'))) { return Response::text('419 invalid CSRF', 419); }
    $tid = (int)($params['tid'] ?? 0);
    $r = Wp::deleteTemplate((string)$me['username'], $tid);
    Audit::log('wp.template.delete', (int)$me['id'], (string)$me['username'], 'wp_template', (string)$tid, $req->ip(), !empty($r['ok']) ? 'ok' : 'error', []);
    return Response::redirect('/wordpress?modal=sets&' . (!empty($r['ok']) ? 'ok=' . rawurlencode((string)$r['message']) : 'err=' . rawurlencode((string)$r['error'])));
});

// ---- Plugins modal actions ---------------------------------------------------
$router->post('/wordpress/{id}/plugins/install', function (Request $req, array $params) use ($auth, $wpModalRedirect): Response {
    $me = $auth->user();
    if ($me === null) { return Response::redirect('/login'); }
    if (!Csrf::check($req->cookie(Csrf::COOKIE), $req->post_('_csrf'))) { return Response::text('419 invalid CSRF', 419); }
    $id = (int)($params['id'] ?? 0);
    $slug = (string)$req->post_('slug', '');
    $r = Wp::pluginInstall((string)$me['username'], $id, $slug);
    Audit::log('wp.plugin.install', (int)$me['id'], (string)$me['username'], 'wp_site', (string)$id, $req->ip(), !empty($r['ok']) ? 'ok' : 'error', ['slug' => $slug]);
    $back = (string)$req->post_('return_tab', 'featured');
    return $wpModalRedirect('plugins', $id, in_array($back, ['featured', 'installed', 'add', 'upload'], true) ? $back : 'featured', !empty($r['ok']), !empty($r['ok']) ? (string)$r['message'] : (string)$r['error']);
});

$router->post('/wordpress/{id}/plugins/toggle', function (Request $req, array $params) use ($auth, $wpModalRedirect): Response {
    $me = $auth->user();
    if ($me === null) { return Response::redirect('/login'); }
    if (!Csrf::check($req->cookie(Csrf::COOKIE), $req->post_('_csrf'))) { return Response::text('419 invalid CSRF', 419); }
    $id = (int)($params['id'] ?? 0);
    $slug = (string)$req->post_('slug', '');
    $activate = (string)$req->post_('activate', '1') === '1';
    $r = Wp::pluginToggle((string)$me['username'], $id, $slug, $activate);
    Audit::log('wp.plugin.toggle', (int)$me['id'], (string)$me['username'], 'wp_site', (string)$id, $req->ip(), !empty($r['ok']) ? 'ok' : 'error', ['slug' => $slug, 'activate' => $activate]);
    return $wpModalRedirect('plugins', $id, 'installed', !empty($r['ok']), !empty($r['ok']) ? (string)$r['message'] : (string)$r['error']);
});

$router->post('/wordpress/{id}/plugins/delete', function (Request $req, array $params) use ($auth, $wpModalRedirect): Response {
    $me = $auth->user();
    if ($me === null) { return Response::redirect('/login'); }
    if (!Csrf::check($req->cookie(Csrf::COOKIE), $req->post_('_csrf'))) { return Response::text('419 invalid CSRF', 419); }
    $id = (int)($params['id'] ?? 0);
    $slug = (string)$req->post_('slug', '');
    $r = Wp::pluginDelete((string)$me['username'], $id, $slug);
    Audit::log('wp.plugin.delete', (int)$me['id'], (string)$me['username'], 'wp_site', (string)$id, $req->ip(), !empty($r['ok']) ? 'ok' : 'error', ['slug' => $slug]);
    return $wpModalRedirect('plugins', $id, 'installed', !empty($r['ok']), !empty($r['ok']) ? (string)$r['message'] : (string)$r['error']);
});

$router->post('/wordpress/{id}/plugins/upload', function (Request $req, array $params) use ($auth, $wpModalRedirect): Response {
    $me = $auth->user();
    if ($me === null) { return Response::redirect('/login'); }
    if (!Csrf::check($req->cookie(Csrf::COOKIE), $req->post_('_csrf'))) { return Response::text('419 invalid CSRF', 419); }
    $id = (int)($params['id'] ?? 0);
    $file = $_FILES['zip'] ?? [];
    $r = Wp::pluginUpload((string)$me['username'], $id, is_array($file) ? $file : [], (string)$req->post_('activate', '') === '1');
    $slug = is_array($file) ? (string)($file['name'] ?? '') : '';
    Audit::log('wp.plugin.upload', (int)$me['id'], (string)$me['username'], 'wp_site', (string)$id, $req->ip(), !empty($r['ok']) ? 'ok' : 'error', ['file' => $slug]);
    return $wpModalRedirect('plugins', $id, 'installed', !empty($r['ok']), !empty($r['ok']) ? (string)$r['message'] : (string)$r['error']);
});

// ---- Themes modal actions ----------------------------------------------------
$router->post('/wordpress/{id}/themes/install', function (Request $req, array $params) use ($auth, $wpModalRedirect): Response {
    $me = $auth->user();
    if ($me === null) { return Response::redirect('/login'); }
    if (!Csrf::check($req->cookie(Csrf::COOKIE), $req->post_('_csrf'))) { return Response::text('419 invalid CSRF', 419); }
    $id = (int)($params['id'] ?? 0);
    $slug = (string)$req->post_('slug', '');
    $r = Wp::themeInstall((string)$me['username'], $id, $slug);
    Audit::log('wp.theme.install', (int)$me['id'], (string)$me['username'], 'wp_site', (string)$id, $req->ip(), !empty($r['ok']) ? 'ok' : 'error', ['slug' => $slug]);
    $back = (string)$req->post_('return_tab', 'installed');
    return $wpModalRedirect('themes', $id, in_array($back, ['installed', 'add', 'upload'], true) ? $back : 'installed', !empty($r['ok']), !empty($r['ok']) ? (string)$r['message'] : (string)$r['error']);
});

$router->post('/wordpress/{id}/themes/toggle', function (Request $req, array $params) use ($auth, $wpModalRedirect): Response {
    $me = $auth->user();
    if ($me === null) { return Response::redirect('/login'); }
    if (!Csrf::check($req->cookie(Csrf::COOKIE), $req->post_('_csrf'))) { return Response::text('419 invalid CSRF', 419); }
    $id = (int)($params['id'] ?? 0);
    $slug = (string)$req->post_('slug', '');
    $activate = (string)$req->post_('activate', '1') === '1';
    $r = Wp::themeToggle((string)$me['username'], $id, $slug, $activate);
    Audit::log('wp.theme.toggle', (int)$me['id'], (string)$me['username'], 'wp_site', (string)$id, $req->ip(), !empty($r['ok']) ? 'ok' : 'error', ['slug' => $slug, 'activate' => $activate]);
    return $wpModalRedirect('themes', $id, 'installed', !empty($r['ok']), !empty($r['ok']) ? (string)$r['message'] : (string)$r['error']);
});

$router->post('/wordpress/{id}/themes/delete', function (Request $req, array $params) use ($auth, $wpModalRedirect): Response {
    $me = $auth->user();
    if ($me === null) { return Response::redirect('/login'); }
    if (!Csrf::check($req->cookie(Csrf::COOKIE), $req->post_('_csrf'))) { return Response::text('419 invalid CSRF', 419); }
    $id = (int)($params['id'] ?? 0);
    $slug = (string)$req->post_('slug', '');
    $r = Wp::themeDelete((string)$me['username'], $id, $slug);
    Audit::log('wp.theme.delete', (int)$me['id'], (string)$me['username'], 'wp_site', (string)$id, $req->ip(), !empty($r['ok']) ? 'ok' : 'error', ['slug' => $slug]);
    return $wpModalRedirect('themes', $id, 'installed', !empty($r['ok']), !empty($r['ok']) ? (string)$r['message'] : (string)$r['error']);
});

$router->post('/wordpress/{id}/themes/upload', function (Request $req, array $params) use ($auth, $wpModalRedirect): Response {
    $me = $auth->user();
    if ($me === null) { return Response::redirect('/login'); }
    if (!Csrf::check($req->cookie(Csrf::COOKIE), $req->post_('_csrf'))) { return Response::text('419 invalid CSRF', 419); }
    $id = (int)($params['id'] ?? 0);
    $file = $_FILES['zip'] ?? [];
    $r = Wp::themeUpload((string)$me['username'], $id, is_array($file) ? $file : [], (string)$req->post_('activate', '') === '1');
    $slug = is_array($file) ? (string)($file['name'] ?? '') : '';
    Audit::log('wp.theme.upload', (int)$me['id'], (string)$me['username'], 'wp_site', (string)$id, $req->ip(), !empty($r['ok']) ? 'ok' : 'error', ['file' => $slug]);
    return $wpModalRedirect('themes', $id, 'installed', !empty($r['ok']), !empty($r['ok']) ? (string)$r['message'] : (string)$r['error']);
});

// ---- Users modal actions -----------------------------------------------------
$router->post('/wordpress/{id}/users/password', function (Request $req, array $params) use ($auth, $wpModalRedirect): Response {
    $me = $auth->user();
    if ($me === null) { return Response::redirect('/login'); }
    if (!Csrf::check($req->cookie(Csrf::COOKIE), $req->post_('_csrf'))) { return Response::text('419 invalid CSRF', 419); }
    $id = (int)($params['id'] ?? 0);
    $login = (string)$req->post_('user_login', '');
    $r = Wp::changePassword((string)$me['username'], $id, $login, (string)$req->post_('password', ''));
    Audit::log('wp.user.password', (int)$me['id'], (string)$me['username'], 'wp_site', (string)$id, $req->ip(), !empty($r['ok']) ? 'ok' : 'error', ['login' => $login]);
    return $wpModalRedirect('users', $id, 'password', !empty($r['ok']), !empty($r['ok']) ? (string)$r['message'] : (string)$r['error']);
});

$router->post('/wordpress/{id}/users/add', function (Request $req, array $params) use ($auth, $wpModalRedirect): Response {
    $me = $auth->user();
    if ($me === null) { return Response::redirect('/login'); }
    if (!Csrf::check($req->cookie(Csrf::COOKIE), $req->post_('_csrf'))) { return Response::text('419 invalid CSRF', 419); }
    $id = (int)($params['id'] ?? 0);
    $login = (string)$req->post_('user_login', '');
    $r = Wp::addUser((string)$me['username'], $id, $login, (string)$req->post_('user_email', ''), (string)$req->post_('password', ''), (string)$req->post_('role', 'subscriber'));
    Audit::log('wp.user.add', (int)$me['id'], (string)$me['username'], 'wp_site', (string)$id, $req->ip(), !empty($r['ok']) ? 'ok' : 'error', ['login' => $login]);
    return $wpModalRedirect('users', $id, 'add', !empty($r['ok']), !empty($r['ok']) ? (string)$r['message'] : (string)$r['error']);
});

$cronView = function (Request $req, ?string $err = null, ?string $ok = null) use ($page, $auth): Response {
    $me = $auth->user();
    if ($me === null) {
        return Response::redirect('/login');
    }
    $u      = (string)$me['username'];
    $editId = (int)$req->query('edit', 0);
    $logId  = (int)$req->query('log', 0);

    return $page('cron', [
        'active'  => '/cron',
        'title'   => 'Cron Jobs',
        'jobs'    => Cron::listing($u),
        'edit'    => $editId > 0 ? Cron::find($u, $editId) : null,
        'logJobId' => $logId,
        'logText' => $logId > 0 ? Cron::logTail($u, $logId) : '',
        'presets' => [
            'Every minute'      => '* * * * *',
            'Every 5 minutes'   => '*/5 * * * *',
            'Every hour'        => '0 * * * *',
            'Every day at 3'    => '0 3 * * *',
            'Every Sunday'      => '0 3 * * 0',
            'Day 1 each month'  => '0 4 1 * *',
        ],
        'error'   => $err,
        'ok'      => $ok,
    ]);
};

$router->get('/cron', fn (Request $req) => $cronView($req));

// Every cron action goes through one wrapper: CSRF + audit + redirect with a flash.
$cronAction = function (string $route, callable $fn, string $auditName) use ($auth, $cronView, $router): void {
    $router->post($route, function (Request $req) use ($auth, $cronView, $fn, $auditName): Response {
        $me = $auth->user();
        if ($me === null) {
            return Response::redirect('/login');
        }
        if (!Csrf::check($req->cookie(Csrf::COOKIE), $req->post_('_csrf'))) {
            return Response::text('419 invalid CSRF', 419);
        }
        $u      = (string)$me['username'];
        $id     = (int)$req->post_('id', 0);
        $r      = $fn($u, $req, $id);
        Audit::log($auditName, (int)$me['id'], $u, 'cron', (string)$id, $req->ip(),
            $r['ok'] ? 'ok' : 'error', []);
        if (!$r['ok']) {
            return Response::redirect('/cron?err=' . rawurlencode((string)$r['error']));
        }
        return Response::redirect('/cron?ok=' . rawurlencode((string)$r['message']));
    });
};

$cronAction('/cron/create', function (string $u, Request $req, int $id): array {
    $name = trim((string)$req->post_('name', ''));
    $command = trim((string)$req->post_('command', ''));
    if ($name === '') { $name = substr('cron-' . $command, 0, 60); }
    return Cron::create($u, $name, $command, (string)$req->post_('schedule', ''));
}, 'cron.create');

$cronAction('/cron/update', function (string $u, Request $req, int $id): array {
    return Cron::update($u, $id, (string)$req->post_('name', ''), (string)$req->post_('command', ''),
        (string)$req->post_('schedule', ''), null);
}, 'cron.update');

$cronAction('/cron/toggle', function (string $u, Request $req, int $id): array {
    $job = Cron::find($u, $id);
    if ($job === null) {
        return ['ok' => false, 'error' => 'Cron job not found.', 'message' => null];
    }
    return Cron::update($u, $id, null, null, null, (int)$job['enabled'] !== 1);
}, 'cron.toggle');

$cronAction('/cron/delete', function (string $u, Request $req, int $id): array {
    return Cron::delete($u, $id);
}, 'cron.delete');

$cronAction('/cron/run', function (string $u, Request $req, int $id): array {
    return Cron::runNow($u, $id);
}, 'cron.run');

$fileView = function (Request $req, ?string $err = null, ?string $ok = null) use ($page, $auth) {
    $me = $auth->user();
    if ($me === null) {
        return Response::redirect('/login');
    }
    $u   = (string)$me['username'];
    $rel = $req->query('path');
    if ($rel === null) {
        // POST actions render the folder that was being viewed (path is a form field).
        $rel = (string)$req->post_('path', '');
    }
    $rel = (string)$rel;
    $mode = (string)$req->query('view', '') === 'trash' ? 'trash' : 'browse';
    $trashItems = [];
    $trashCount = FileManager::trashCount($u);
    $edit = null;

    if ($mode === 'trash') {
        $trashItems = FileManager::trashList($u);
        $trashCount = count($trashItems);
        $list = ['ok' => true, 'path' => '.', 'dirs' => [], 'files' => [], 'crumbs' => [], 'parent' => null];
        $rel = '';
    } else {
        $list  = FileManager::listing($u, $rel);
        $eFile = (string)$req->query('edit', '');
        if ($eFile !== '' && !empty($list['ok'])) {
            $edit = FileManager::readText($u, $rel, $eFile);
            if (!$edit['ok']) {
                $err = $edit['error'];
                $edit = null;
            }
        }
    }

    return $page('files', [
        'active'      => '/files',
        'title'       => 'File Manager',
        'mode'        => $mode,
        'list'        => $list,
        'edit'        => $edit,
        'tree'        => FileManager::tree($u),
        'trashItems'  => $trashItems,
        'trashCount'  => $trashCount,
        'search'      => null,
        'query'       => '',
        'scope'       => 'all',
        'searchPath'  => $rel,
        'error'       => $err,
        'ok'          => $ok,
    ]);
};

$router->get('/files', fn (Request $req) => $fileView($req));

$router->get('/files/search', function (Request $req) use ($page, $auth): Response {
    $me = $auth->user();
    if ($me === null) {
        return Response::redirect('/login');
    }
    $u     = (string)$me['username'];
    $q     = trim((string)$req->query('q', ''));
    $scope = (string)$req->query('scope', 'all') === 'current' ? 'current' : 'all';
    $rel   = (string)$req->query('path', '');
    $list  = FileManager::listing($u, $rel);
    if (empty($list['ok']) && $rel !== '') {
        // The path may have been deleted; fall back to home for the tree context.
        $rel  = '';
        $list = FileManager::listing($u, '');
    }
    $res = FileManager::search($u, $q, $scope, $rel);
    return $page('files', [
        'active'     => '/files',
        'title'      => 'File Manager' . ($q !== '' ? ' Search' : ''),
        'mode'       => 'search',
        'list'       => $list,
        'edit'       => null,
        'tree'       => FileManager::tree($u),
        'trashItems' => [],
        'trashCount' => FileManager::trashCount($u),
        'search'     => $res,
        'query'      => $q,
        'scope'      => $scope,
        'searchPath' => $rel,
        'error'      => $res['ok'] ? null : $res['error'],
        'ok'         => null,
    ]);
});

// Disk Usage (cPanel: Files > Disk Usage)
// Directory Privacy (cPanel: Files > Directory Privacy)
// API Tokens + Dynamic DNS
// Remote Database Access (MariaDB)
$remoteDbView = static function (Request $req) use ($page, $auth): Response {
    $me = $auth->user();
    if ($me === null) { return Response::redirect('/login'); }
    return $page('remote-mysql', [
        'active' => '/databases', 'title' => 'Remote Database Access',
        'hosts' => RemoteDb::hosts((int)$me['id']),
        'enabled' => RemoteDb::enabled(), 'available' => RemoteDb::available(),
        'error' => $req->query('err') !== null && $req->query('err') !== '' ? (string)$req->query('err') : null,
        'ok' => $req->query('ok') !== null && $req->query('ok') !== '' ? (string)$req->query('ok') : null,
    ]);
};
$router->get('/remote-mysql', fn (Request $req) => $remoteDbView($req));

$router->post('/remote-mysql/toggle', function (Request $req) use ($remoteDbView, $auth): Response {
    $me = $auth->user();
    if ($me === null) { return Response::redirect('/login'); }
    if (!Csrf::check($req->cookie(Csrf::COOKIE), $req->post_('_csrf'))) { return Response::text('419 invalid CSRF', 419); }
    if (($me['role'] ?? '') !== 'admin') { return Response::text('403 admins only', 403); }
    $on = $req->post_('on', '0') === '1';
    $r = RemoteDb::set($on);
    return Response::redirect('/remote-mysql?' . ($r['ok']
        ? 'ok=' . rawurlencode('Remote access ' . ($on ? 'enabled' : 'disabled') . '.')
        : 'err=' . rawurlencode((string)$r['error'])));
});

$router->post('/remote-mysql/add', function (Request $req) use ($auth): Response {
    $me = $auth->user();
    if ($me === null) { return Response::redirect('/login'); }
    if (!Csrf::check($req->cookie(Csrf::COOKIE), $req->post_('_csrf'))) { return Response::text('419 invalid CSRF', 419); }
    $r = RemoteDb::addAccessHost((int)$me['id'], (string)$me['username'],
        (string)$req->post_('host', ''), (string)$req->post_('comment', ''));
    return Response::redirect('/remote-mysql?' . ($r['ok']
        ? 'ok=' . rawurlencode('Access host added.')
        : 'err=' . rawurlencode((string)$r['error'])));
});

$router->post('/remote-mysql/comment', function (Request $req) use ($auth): Response {
    $me = $auth->user();
    if ($me === null) { return Response::redirect('/login'); }
    if (!Csrf::check($req->cookie(Csrf::COOKIE), $req->post_('_csrf'))) { return Response::text('419 invalid CSRF', 419); }
    $r = RemoteDb::updateComment((int)$me['id'], (int)$req->post_('id', '0'), (string)$req->post_('comment', ''));
    return Response::redirect('/remote-mysql?' . ($r['ok']
        ? 'ok=' . rawurlencode('Comment updated.')
        : 'err=' . rawurlencode((string)$r['error'])));
});

$router->post('/remote-mysql/delete', function (Request $req) use ($auth): Response {
    $me = $auth->user();
    if ($me === null) { return Response::redirect('/login'); }
    if (!Csrf::check($req->cookie(Csrf::COOKIE), $req->post_('_csrf'))) { return Response::text('419 invalid CSRF', 419); }
    $r = RemoteDb::removeAccessHost((int)$me['id'], (string)$me['username'], (int)$req->post_('id', '0'));
    return Response::redirect('/remote-mysql?' . ($r['ok']
        ? 'ok=' . rawurlencode('Access host removed.')
        : 'err=' . rawurlencode((string)$r['error'])));
});

// Security Scanner (ClamAV, on demand)
$scannerHistory = static function (bool $append = false, ?array $entry = null): array {
    $file = FPANEL_ROOT . '/var/malware-scans.json';
    $rows = [];
    if (is_file($file)) {
        $decoded = json_decode((string)@file_get_contents($file), true);
        if (is_array($decoded)) { $rows = $decoded; }
    }
    if ($append && $entry !== null) {
        array_unshift($rows, $entry);
        $rows = array_slice($rows, 0, 100);
        @file_put_contents($file, json_encode($rows, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), LOCK_EX);
        @chmod($file, 0664);
    }
    return $rows;
};
$router->get('/security-scanner', function (Request $req) use ($page, $auth, $scannerHistory): Response {
    $me = $auth->user();
    if ($me === null) { return Response::redirect('/login'); }
    return $page('security-scanner', [
        'active' => '/security', 'title' => 'Malware Scanner',
        'available' => Scanner::available(), 'result' => null,
        'history' => $scannerHistory(),
        'tab' => (string)$req->query('tab', 'malicious'),
        'error' => $req->query('err') !== null && $req->query('err') !== '' ? (string)$req->query('err') : null,
    ]);
});
$router->post('/security-scanner', function (Request $req) use ($page, $auth, $scannerHistory): Response {
    $me = $auth->user();
    if ($me === null) { return Response::redirect('/login'); }
    if (!Csrf::check($req->cookie(Csrf::COOKIE), $req->post_('_csrf'))) { return Response::text('419 invalid CSRF', 419); }
    $r = Scanner::scan((string)$me['username']);
    Audit::log('security.scan', (int)$me['id'], (string)$me['username'], 'scan', 'home', $req->ip(), $r['ok'] ? 'ok' : 'error', ['infected' => $r['infected'] ?? 0]);
    $scanned = 0;
    if (preg_match('/Scanned files:\s*(\d+)/i', (string)($r['output'] ?? ''), $m)) { $scanned = (int)$m[1]; }
    $history = $scannerHistory();
    if ($r['ok'] || ($r['infected'] ?? 0) > 0) {
        $entry = [
            'time' => date('M j, Y g:i A'),
            'type' => 'Manual scan',
            'scanned' => $scanned,
            'infected' => (int)($r['infected'] ?? 0),
            'reason' => ((int)($r['infected'] ?? 0) > 0) ? 'ClamAV signature detection' : '',
            'status' => $r['ok'] ? 'clean' : 'error',
        ];
        $history = $scannerHistory(true, $entry);
    }
    return $page('security-scanner', [
        'active' => '/security', 'title' => 'Malware Scanner',
        'available' => Scanner::available(), 'result' => $r,
        'history' => $history,
        'tab' => 'scan',
        'error' => $r['ok'] ? null : (string)$r['error'],
    ]);
});

// --- Security landing page, SSH Access + SSH key manager --------------------
$router->get('/security-overview', function (Request $req) use ($page, $auth): Response {
    $me = $auth->user();
    if ($me === null) { return Response::redirect('/login'); }
    return $page('security-overview', ['active' => '/security-overview', 'title' => 'Security']);
});
$router->get('/ssh-access', function (Request $req) use ($page, $auth): Response {
    $me = $auth->user();
    if ($me === null) { return Response::redirect('/login'); }
    $sshd = @file_get_contents('/etc/ssh/sshd_config') ?: '';
    $port = 22;
    if (preg_match('/^\s*Port\s+(\d+)/m', $sshd, $m)) { $port = (int)$m[1]; }
    return $page('ssh-access', [
        'active' => '/security-overview', 'title' => 'SSH Access',
        'ip' => \Fpanel\Service\Stats::publicIp(), 'port' => $port,
        'hostname' => (string)(gethostname() ?: 'fpanel'),
    ]);
});
$router->get('/ssh-keys', function (Request $req) use ($page, $auth): Response {
    $me = $auth->user();
    if ($me === null) { return Response::redirect('/login'); }
    return $page('ssh-keys', [
        'active' => '/security-overview', 'title' => 'Manage SSH Keys',
        'keys' => SshKeys::listing(),
        'error' => $req->query('err') !== null && $req->query('err') !== '' ? (string)$req->query('err') : null,
        'ok' => $req->query('ok') !== null && $req->query('ok') !== '' ? (string)$req->query('ok') : null,
    ]);
});
$router->post('/ssh-keys', function (Request $req) use ($auth): Response {
    $me = $auth->user();
    if ($me === null) { return Response::redirect('/login'); }
    if (!Csrf::check($req->cookie(Csrf::COOKIE), $req->post_('_csrf'))) { return Response::text('419 invalid CSRF', 419); }
    if (($me['role'] ?? '') !== 'admin') { return Response::text('403 admins only', 403); }
    $r = SshKeys::add((string)$req->post_('key', ''));
    Audit::log('ssh.key_add', (int)$me['id'], (string)$me['username'], 'ssh_key', 'root', $req->ip(), $r['ok'] ? 'ok' : 'error', []);
    return Response::redirect('/ssh-keys?' . ($r['ok'] ? 'ok=' . rawurlencode('SSH public key added.') : 'err=' . rawurlencode((string)$r['error'])));
});
$router->post('/ssh-keys/remove', function (Request $req) use ($auth): Response {
    $me = $auth->user();
    if ($me === null) { return Response::redirect('/login'); }
    if (!Csrf::check($req->cookie(Csrf::COOKIE), $req->post_('_csrf'))) { return Response::text('419 invalid CSRF', 419); }
    if (($me['role'] ?? '') !== 'admin') { return Response::text('403 admins only', 403); }
    $r = SshKeys::remove((int)$req->post_('line', '0'));
    Audit::log('ssh.key_remove', (int)$me['id'], (string)$me['username'], 'ssh_key', 'root', $req->ip(), $r['ok'] ? 'ok' : 'error', ['line' => (int)$req->post_('line', '0')]);
    return Response::redirect('/ssh-keys?' . ($r['ok'] ? 'ok=' . rawurlencode('SSH key removed.') : 'err=' . rawurlencode((string)$r['error'])));
});

// Panel Cleaner / cP Cleaner (Exclusive)
$cleanerView = static function (Request $req, ?string $err = null, ?string $ok = null) use ($page, $auth): Response {
    $me = $auth->user();
    if ($me === null) { return Response::redirect('/login'); }
    $items = FileManager::trashList((string)$me['username']);
    $bytes = 0;
    foreach ($items as $it) { $bytes += (int)($it['size'] ?? 0); }
    return $page('panel-cleaner', [
        'active' => '/dashboard', 'title' => 'cP Cleaner',
        'trashCount' => count($items), 'trashBytes' => $bytes,
        'error' => $err, 'ok' => $ok,
    ]);
};
$router->get('/panel-cleaner', fn (Request $req) => $cleanerView($req,
    $req->query('err') !== null && $req->query('err') !== '' ? (string)$req->query('err') : null,
    $req->query('ok') !== null && $req->query('ok') !== '' ? (string)$req->query('ok') : null));

$router->post('/panel-cleaner', function (Request $req) use ($auth, $cleanerView): Response {
    $me = $auth->user();
    if ($me === null) { return Response::redirect('/login'); }
    if (!Csrf::check($req->cookie(Csrf::COOKIE), $req->post_('_csrf'))) { return Response::text('419 invalid CSRF', 419); }
    $act = (string)$req->post_('action', $req->post_('act', 'clean'));
    if ($act === 'panel') {
        if (($me['role'] ?? '') !== 'admin') { return Response::text('403 admins only', 403); }
        $r = PanelCleaner::clean();
        Audit::log('panel.clean', (int)$me['id'], (string)$me['username'], 'panel', 'all', $req->ip(), $r['ok'] ? 'ok' : 'error', []);
        return Response::redirect('/panel-cleaner?' . ($r['ok'] ? 'ok=' . rawurlencode('Panel housekeeping finished.') : 'err=' . rawurlencode((string)($r['error'] ?? 'Cleanup failed.'))));
    }
    $r = FileManager::emptyTrash((string)$me['username']);
    Audit::log('cleaner.trash', (int)$me['id'], (string)$me['username'], 'trash', (string)$me['username'], $req->ip(), $r['ok'] ? 'ok' : 'error', ['purged' => $r['purged']]);
    return Response::redirect('/panel-cleaner?' . ($r['ok'] ? 'ok=' . rawurlencode('Trash cleaned (' . (int)$r['purged'] . ' item(s) permanently deleted).') : 'err=' . rawurlencode((string)$r['error'])));
});

// Awstats (GoAccess on demand)
// Awstats (GoAccess on demand)
$router->get('/awstats', function (Request $req) use ($page, $auth): Response {
    $me = $auth->user();
    if ($me === null) { return Response::redirect('/login'); }
    $domains = Connection::all('SELECT name FROM domains WHERE user_id = :u ORDER BY name', ['u' => (int)$me['id']]);
    $want = (string)$req->query('domain', '');
    $domain = null;
    foreach ($domains as $d) { if ($want !== '' && $d['name'] === $want) { $domain = $d; break; } }
    $report = null;
    if ($domain !== null && (string)$req->query('run', '') === '1') {
        $report = GoAccess::report((string)$domain['name']);
    }
    return $page('awstats', [
        'active' => '/metrics-overview', 'title' => 'Awstats',
        'domains' => $domains, 'domain' => $domain, 'report' => $report,
        'available' => GoAccess::available(),
    ]);
});

// --- Metrics pages -----------------------------------------------------------
$router->get('/metrics-overview', function (Request $req) use ($page, $auth): Response {
    $me = $auth->user();
    if ($me === null) { return Response::redirect('/login'); }
    return $page('metrics-overview', ['active' => '/metrics-overview', 'title' => 'Metrics']);
});
$router->get('/visitors', function (Request $req) use ($page, $auth): Response {
    $me = $auth->user();
    if ($me === null) { return Response::redirect('/login'); }
    $domains = Connection::all('SELECT name FROM domains WHERE user_id = :u ORDER BY name', ['u' => (int)$me['id']]);
    $want = trim((string)$req->query('domain', ''));
    $current = null;
    foreach ($domains as $d) { if ($want !== '' && (string)$d['name'] === $want) { $current = $d; break; } }
    $report = $current !== null ? DomainLogs::visitorRows((string)$current['name'], 1000) : null;
    return $page('visitors', [
        'active' => '/metrics-overview', 'title' => 'Visitors',
        'domains' => $domains, 'current' => $current, 'report' => $report,
    ]);
});
$router->get('/bandwidth', function (Request $req) use ($page, $auth): Response {
    $me = $auth->user();
    if ($me === null) { return Response::redirect('/login'); }
    return $page('bandwidth', [
        'active' => '/metrics-overview', 'title' => 'Bandwidth',
        'report' => Bandwidth::report((string)$me['username']),
    ]);
});
$router->get('/errors', function (Request $req) use ($page, $auth): Response {
    $me = $auth->user();
    if ($me === null) { return Response::redirect('/login'); }
    $domains = Connection::all('SELECT name FROM domains WHERE user_id = :u ORDER BY name', ['u' => (int)$me['id']]);
    $lines = [];
    foreach ($domains as $d) {
        $t = DomainLogs::tail((string)$d['name'], 'error', 100);
        foreach ((array)($t['lines'] ?? []) as $ln) { $lines[] = '[' . $d['name'] . '] ' . $ln; }
    }
    return $page('errors', [
        'active' => '/metrics-overview', 'title' => 'Errors',
        'errorLog' => implode("\n", array_slice($lines, -300)),
        'suexecLog' => '',
    ]);
});
$rawPrefs = static function (int $userId): array {
    $row = Connection::one('SELECT prefs_json FROM user_preferences WHERE user_id = :u', ['u' => $userId]);
    $all = json_decode((string)($row['prefs_json'] ?? '{}'), true);
    return is_array($all) ? $all : [];
};
$rawUserDomains = static function (int $uid): array {
    $doms = Connection::all('SELECT id, name FROM domains WHERE user_id = :u ORDER BY name', ['u' => $uid]);
    $names = [];
    foreach ($doms as $d) { $names[(int)$d['id']] = (string)$d['name']; }
    return [$doms, $names];
};
$rawAccessView = static function (Request $req, ?string $err = null, ?string $ok = null) use ($page, $auth, $rawPrefs): Response {
    $me = $auth->user();
    if ($me === null) { return Response::redirect('/login'); }
    $uid = (int)$me['id'];
    $doms = Connection::all('SELECT id, name FROM domains WHERE user_id = :u ORDER BY name', ['u' => $uid]);
    $names = [];
    foreach ($doms as $d) { $names[(int)$d['id']] = (string)$d['name']; }
    $rows = []; $archives = [];
    foreach ($doms as $d) {
        $name = (string)$d['name'];
        $p = DomainLogs::logPath($name, 'access');
        $linked = Connection::all('SELECT a.name FROM domain_aliases a JOIN domains dd ON dd.id = a.domain_id WHERE dd.id = :i', ['i' => (int)$d['id']]);
        $linkedStr = implode(', ', array_map(static fn ($x) => (string)$x['name'], $linked));
        $size = $p !== null ? (int)@filesize($p) : 0;
        $upd = $p !== null ? date('D M j H:i:s Y', (int)@filemtime($p)) : '';
        $rows[] = ['domain' => $name, 'ssl' => false, 'updated' => $upd, 'size' => $size, 'linked' => $linkedStr];
        if ($p !== null) {
            foreach (glob($p . '.*') ?: [] as $f) {
                if (!str_ends_with($f, '.gz')) { continue; }
                $archives[] = ['file' => basename($f), 'name' => basename($f), 'date' => date('M j, Y', (int)@filemtime($f)), 'path' => $f];
            }
        }
    }
    usort($archives, static fn ($a, $b) => strcmp($b['file'], $a['file']));
    $prefs = $rawPrefs($uid);
    $qErr = $req->query('err'); $qOk = $req->query('ok');
    if ($qErr !== null && $qErr !== '') { $err = (string)$qErr; }
    if ($qOk !== null && $qOk !== '') { $ok = (string)$qOk; }
    return $page('raw-access', [
        'active' => '/metrics-overview', 'title' => 'Raw Access',
        'rows' => $rows, 'archives' => $archives,
        'settings' => (array)($prefs['raw_access'] ?? []),
        'error' => $err, 'ok' => $ok,
    ]);
};
$router->get('/raw-access', fn (Request $req) => $rawAccessView($req));
$router->post('/raw-access/settings', function (Request $req) use ($auth, $rawPrefs): Response {
    $me = $auth->user();
    if ($me === null) { return Response::redirect('/login'); }
    if (!Csrf::check($req->cookie(Csrf::COOKIE), $req->post_('_csrf'))) { return Response::text('419 invalid CSRF', 419); }
    $all = $rawPrefs((int)$me['id']);
    $all['raw_access'] = [
        'archive' => $req->post_('archive') !== null,
        'remove_previous' => $req->post_('remove_previous') !== null,
        'custom_retention' => $req->post_('custom_retention') !== null,
    ];
    Connection::run('INSERT INTO user_preferences (user_id, prefs_json, updated_at) VALUES (:u, :p, datetime(\'now\'))
        ON CONFLICT(user_id) DO UPDATE SET prefs_json = excluded.prefs_json, updated_at = excluded.updated_at',
        ['u' => (int)$me['id'], 'p' => json_encode($all)]);
    return Response::redirect('/raw-access?ok=' . rawurlencode('Raw Access log settings saved.'));
});
$router->get('/raw-access/download', function (Request $req) use ($auth): Response {
    $me = $auth->user();
    if ($me === null) { return Response::redirect('/login'); }
    $uid = (int)$me['id'];
    $doms = Connection::all('SELECT name FROM domains WHERE user_id = :u', ['u' => $uid]);
    $owned = array_map(static fn ($d) => (string)$d['name'], $doms);
    $file = (string)$req->query('file', '');
    if ($file !== '') {
        $file = basename($file);
        $base = null;
        foreach ($owned as $n) {
            if (str_starts_with($file, $n . '.access.log.')) { $base = DomainLogs::DIR . '/' . $file; break; }
        }
        if ($base === null || !is_file($base) || !str_ends_with($base, '.gz')) { return Response::text('Log archive not found.', 404); }
        return Response::download($base, $file, 'application/gzip');
    }
    $domain = (string)$req->query('domain', '');
    if (!in_array($domain, $owned, true)) { return Response::text('Domain not found.', 404); }
    $p = DomainLogs::logPath($domain, 'access');
    if ($p === null) { return Response::text('No log file for this domain yet.', 404); }
    $tmp = tempnam(sys_get_temp_dir(), 'rawlog_');
    @copy($p, $tmp);
    return Response::download($tmp, $domain . '.access.log', 'text/plain');
});
$router->post('/raw-access/archive/delete', function (Request $req) use ($auth): Response {
    $me = $auth->user();
    if ($me === null) { return Response::redirect('/login'); }
    if (!Csrf::check($req->cookie(Csrf::COOKIE), $req->post_('_csrf'))) { return Response::text('419 invalid CSRF', 419); }
    $uid = (int)$me['id'];
    $file = basename((string)$req->post_('file', ''));
    $doms = Connection::all('SELECT name FROM domains WHERE user_id = :u', ['u' => $uid]);
    $ok = false;
    foreach ($doms as $d) {
        if (str_starts_with($file, (string)$d['name'] . '.access.log.')) {
            $abs = DomainLogs::DIR . '/' . $file;
            if (is_file($abs) && !str_contains($file, '..')) { $ok = @unlink($abs); }
            break;
        }
    }
    return Response::redirect('/raw-access?' . ($ok ? 'ok=' . rawurlencode('Archived log deleted.') : 'err=' . rawurlencode('Archived log not found.')));
});

// PostgreSQL Manager (optional service): Databases / Users / Privileges / SQL Query
$pgView = static function (Request $req, ?string $err = null, ?string $ok = null, ?array $queryResult = null, string $querySql = '', int $queryDbId = 0, ?string $tabIn = null) use ($page, $auth): Response {
    $me = $auth->user();
    if ($me === null) { return Response::redirect('/login'); }
    $u = (string)$me['username'];
    $tab = $tabIn ?? (string)$req->query('tab', 'databases');
    if (!in_array($tab, ['databases', 'users', 'privileges', 'sql'], true)) { $tab = 'databases'; }
    $active = Postgres::serviceActive();
    return $page('postgres', [
        'active' => '/databases', 'title' => 'PostgreSQL Databases',
        'active_service' => $active,
        'version' => $active ? Postgres::serverVersion() : '',
        'tab' => $tab,
        'dbs' => $active ? Postgres::listing($u) : [],
        'roles' => $active ? Postgres::roles($u) : [],
        'grants' => $active ? Postgres::grants($u) : [],
        'prefix' => Postgres::prefix($u),
        'queryResult' => $queryResult, 'querySql' => $querySql, 'queryDbId' => $queryDbId,
        'error' => $err, 'ok' => $ok,
    ]);
};
$pgRedirect = static fn (string $tab, bool $ok, string $msg): Response => Response::redirect('/postgres?tab=' . $tab . '&' . ($ok ? 'ok=' : 'err=') . rawurlencode($msg));
$router->get('/postgres', fn (Request $req) => $pgView($req,
    $req->query('err') !== null && $req->query('err') !== '' ? (string)$req->query('err') : null,
    $req->query('ok') !== null && $req->query('ok') !== '' ? (string)$req->query('ok') : null));

$router->post('/postgres/service', function (Request $req) use ($pgView, $auth): Response {
    $me = $auth->user();
    if ($me === null) { return Response::redirect('/login'); }
    if (!Csrf::check($req->cookie(Csrf::COOKIE), $req->post_('_csrf'))) { return Response::text('419 invalid CSRF', 419); }
    if (($me['role'] ?? '') !== 'admin') { return Response::text('403 admins only', 403); }
    $r = (string)$req->post_('act', 'start') === 'stop' ? Postgres::stop() : Postgres::start();
    return $pgView($req, $r['ok'] ? null : (string)$r['error'], $r['ok'] ? 'PostgreSQL service updated.' : null);
});

$router->post('/postgres/create', function (Request $req) use ($auth, $pgRedirect): Response {
    $me = $auth->user();
    if ($me === null) { return Response::redirect('/login'); }
    if (!Csrf::check($req->cookie(Csrf::COOKIE), $req->post_('_csrf'))) { return Response::text('419 invalid CSRF', 419); }
    $pass = (string)$req->post_('pass', '');
    if (trim($pass) === '') {
        $pass = 'Pg' . bin2hex(random_bytes(8)) . 'a1';
    }
    $r = Postgres::create((int)$me['id'], (string)$me['username'], (string)$req->post_('name', ''), $pass);
    return $pgRedirect('databases', $r['ok'], $r['ok'] ? 'Database ' . $r['db'] . ' created (user ' . $r['user'] . ').' : (string)$r['error']);
});

$router->post('/postgres/delete', function (Request $req) use ($auth, $pgRedirect): Response {
    $me = $auth->user();
    if ($me === null) { return Response::redirect('/login'); }
    if (!Csrf::check($req->cookie(Csrf::COOKIE), $req->post_('_csrf'))) { return Response::text('419 invalid CSRF', 419); }
    $r = Postgres::delete((int)$me['id'], (int)$req->post_('id', '0'));
    return $pgRedirect('databases', $r['ok'], $r['ok'] ? 'PostgreSQL database deleted.' : (string)$r['error']);
});

$router->post('/postgres/user', function (Request $req) use ($auth, $pgRedirect): Response {
    $me = $auth->user();
    if ($me === null) { return Response::redirect('/login'); }
    if (!Csrf::check($req->cookie(Csrf::COOKIE), $req->post_('_csrf'))) { return Response::text('419 invalid CSRF', 419); }
    $uid = (int)$me['id']; $u = (string)$me['username'];
    $act = (string)$req->post_('act', 'create');
    if ($act === 'password') {
        $role = (string)$req->post_('role', '');
        $r = Postgres::setPassword($uid, $u, $role, (string)$req->post_('pass', ''));
        return $pgRedirect('users', $r['ok'], $r['ok'] ? 'Password updated for ' . $role . '.' : (string)$r['error']);
    }
    if ($act === 'delete') {
        $role = (string)$req->post_('role', '');
        $r = Postgres::dropUser($uid, $u, $role);
        return $pgRedirect('users', $r['ok'], $r['ok'] ? 'User ' . $role . ' deleted.' : (string)$r['error']);
    }
    $pass = (string)$req->post_('pass', '');
    $pass2 = $req->post_('pass2');
    if ($pass2 !== null && (string)$pass2 !== $pass) {
        return $pgRedirect('users', false, 'The two passwords do not match.');
    }
    $r = Postgres::createUser($uid, $u, (string)$req->post_('name', ''), $pass);
    return $pgRedirect('users', $r['ok'], $r['ok'] ? 'User ' . (string)$r['role'] . ' created.' : (string)$r['error']);
});

$router->post('/postgres/privilege', function (Request $req) use ($auth, $pgRedirect): Response {
    $me = $auth->user();
    if ($me === null) { return Response::redirect('/login'); }
    if (!Csrf::check($req->cookie(Csrf::COOKIE), $req->post_('_csrf'))) { return Response::text('419 invalid CSRF', 419); }
    $grant = (string)$req->post_('act', 'grant') !== 'revoke';
    $r = Postgres::privilege((int)$me['id'], (string)$me['username'], $grant, (int)$req->post_('db_id', '0'),
        (string)$req->post_('role', ''), (string)$req->post_('priv', ''));
    if ($r['ok']) {
        Audit::log('pg.privilege', (int)$me['id'], (string)$me['username'], 'pg', (string)$req->post_('db_id', ''), $req->ip(), 'ok', ['grant' => $grant, 'priv' => (string)$req->post_('priv', '')]);
    }
    return $pgRedirect('privileges', $r['ok'], $r['ok'] ? ($grant ? 'Privilege granted.' : 'Privilege revoked.') : (string)$r['error']);
});

$router->post('/postgres/sync', function (Request $req) use ($auth, $pgRedirect): Response {
    $me = $auth->user();
    if ($me === null) { return Response::redirect('/login'); }
    if (!Csrf::check($req->cookie(Csrf::COOKIE), $req->post_('_csrf'))) { return Response::text('419 invalid CSRF', 419); }
    $r = Postgres::synchronizeGrants((string)$me['username']);
    return $pgRedirect('users', $r['ok'], $r['ok'] ? 'Grants synchronized (' . (int)($r['count'] ?? 0) . ').' : (string)$r['error']);
});

// PostgreSQL Database Wizard.
$router->get('/postgres-wizard', function (Request $req) use ($page, $auth): Response {
    $me = $auth->user();
    if ($me === null) { return Response::redirect('/login'); }
    return $page('postgres-wizard', [
        'active' => '/databases', 'title' => 'PostgreSQL Database Wizard',
        'step' => 1, 'prefix' => Postgres::prefix((string)$me['username']),
        'oldName' => '', 'oldUser' => '', 'newDb' => null, 'done' => null,
        'active_service' => Postgres::serviceActive(),
        'error' => null, 'ok' => null,
    ]);
});
$router->post('/postgres-wizard', function (Request $req) use ($page, $auth): Response {
    $me = $auth->user();
    if ($me === null) { return Response::redirect('/login'); }
    if (!Csrf::check($req->cookie(Csrf::COOKIE), $req->post_('_csrf'))) { return Response::text('419 invalid CSRF', 419); }
    $uid = (int)$me['id']; $u = (string)$me['username'];
    $prefix = Postgres::prefix($u);
    $step = (int)$req->post_('step', '1');
    $vars = ['active' => '/databases', 'title' => 'PostgreSQL Database Wizard', 'prefix' => $prefix,
             'oldName' => '', 'oldUser' => '', 'newDb' => null, 'done' => null,
             'active_service' => Postgres::serviceActive(), 'error' => null, 'ok' => null];
    if ($step === 1) {
        $name = (string)$req->post_('name', '');
        $pass = 'Pg' . bin2hex(random_bytes(8)) . 'a1';
        $r = Postgres::create($uid, $u, $name, $pass);
        if (!$r['ok']) {
            $vars['step'] = 1; $vars['oldName'] = $name; $vars['error'] = (string)$r['error'];
            return $page('postgres-wizard', $vars);
        }
        $vars['step'] = 2;
        $vars['newDb'] = ['name' => $name, 'db' => (string)$r['db']];
        return $page('postgres-wizard', $vars);
    }
    if ($step === 2) {
        $name = (string)$req->post_('user', '');
        $pass = (string)$req->post_('pass', '');
        $pass2 = (string)$req->post_('pass2', '');
        $dbName = (string)$req->post_('db_name', '');
        if ($pass !== $pass2) {
            $vars['step'] = 2; $vars['oldUser'] = $name; $vars['newDb'] = ['name' => $dbName, 'db' => $prefix . $dbName];
            $vars['error'] = 'The two passwords do not match.';
            return $page('postgres-wizard', $vars);
        }
        $r = Postgres::createUser($uid, $u, $name, $pass);
        if (!$r['ok']) {
            $vars['step'] = 2; $vars['oldUser'] = $name; $vars['newDb'] = ['name' => $dbName, 'db' => $prefix . $dbName];
            $vars['error'] = (string)$r['error'];
            return $page('postgres-wizard', $vars);
        }
        $role = (string)$r['role'];
        $grantNote = '';
        $dbRow = \Fpanel\Database\Connection::one('SELECT id FROM pg_databases WHERE user_id = :u AND dbname = :d',
            ['u' => $uid, 'd' => $prefix . $dbName]);
        if ($dbRow !== null) {
            $g = Postgres::privilege($uid, $u, true, (int)$dbRow['id'], $role, 'ALL');
            if ($g['ok']) { $grantNote = ' Granted ALL privileges on ' . $prefix . $dbName . '.'; }
        }
        $vars['step'] = 3;
        $vars['done'] = ['db' => $prefix . $dbName, 'user' => $role, 'note' => $grantNote];
        return $page('postgres-wizard', $vars);
    }
    return Response::redirect('/postgres-wizard');
});

$router->post('/postgres/query', function (Request $req) use ($pgView, $auth): Response {
    $me = $auth->user();
    if ($me === null) { return Response::redirect('/login'); }
    if (!Csrf::check($req->cookie(Csrf::COOKIE), $req->post_('_csrf'))) { return Response::text('419 invalid CSRF', 419); }
    $dbId = (int)$req->post_('db_id', '0');
    $sql = (string)$req->post_('sql', '');
    $r = Postgres::query((int)$me['id'], (string)$me['username'], $dbId, $sql);
    return $pgView($req, null, null, $r, $sql, $dbId, 'sql');
});

// Cache Services (Exclusive: Redis / Valkey / Memcached, off by default)
// Cache Services (Exclusive: Redis / Valkey / Memcached, off by default)
$router->get('/cache', function (Request $req) use ($page, $auth): Response {
    $me = $auth->user();
    if ($me === null) { return Response::redirect('/login'); }
    if (($me['role'] ?? '') !== 'admin') { return Response::text('403 admins only', 403); }
    return $page('cache', [
        'active' => '/dashboard', 'title' => 'Cache Services',
        'status' => CacheService::status(), 'available' => CacheService::available(),
        'error' => $req->query('err') !== null && $req->query('err') !== '' ? (string)$req->query('err') : null,
        'ok'    => $req->query('ok') !== null && $req->query('ok') !== '' ? (string)$req->query('ok') : null,
    ]);
});

$router->post('/cache', function (Request $req) use ($auth): Response {
    $me = $auth->user();
    if ($me === null) { return Response::redirect('/login'); }
    if (!Csrf::check($req->cookie(Csrf::COOKIE), $req->post_('_csrf'))) { return Response::text('419 invalid CSRF', 419); }
    if (($me['role'] ?? '') !== 'admin') { return Response::text('403 admins only', 403); }
    $svc = (string)$req->post_('svc', '');
    $on  = $req->post_('on', '0') === '1';
    $r   = CacheService::set($svc, $on);
    Audit::log('cache.toggle', (int)$me['id'], (string)$me['username'], 'cache', $svc, $req->ip(), $r['ok'] ? 'ok' : 'error', ['on' => $on]);
    return Response::redirect('/cache?' . ($r['ok'] ? 'ok=' . rawurlencode($svc . ($on ? ' started.' : ' stopped.')) : 'err=' . rawurlencode((string)$r['error'])));
});

// ---- Exclusive: per-account Redis / Valkey / Memcached --------------------
$userCacheView = static function (Request $req, string $svc, ?string $err = null, ?string $ok = null) use ($page, $auth): Response {
    $me = $auth->user();
    if ($me === null) { return Response::redirect('/login'); }
    if (!isset(UserCache::SVCS[$svc])) { return Response::redirect('/dashboard'); }
    return $page('usercache', [
        'active' => '/dashboard', 'title' => UserCache::SVCS[$svc]['label'] . ' Server',
        'svc' => $svc,
        'st' => UserCache::status((string)$me['username'], $svc),
        'memOptions' => UserCache::MEM_OPTIONS,
        'error' => $err, 'ok' => $ok,
    ]);
};
foreach (['redis', 'valkey', 'memcached'] as $usvc) {
    $router->get('/' . $usvc, fn (Request $req) => $userCacheView($req, $usvc,
        $req->query('err') !== null && $req->query('err') !== '' ? (string)$req->query('err') : null,
        $req->query('ok') !== null && $req->query('ok') !== '' ? (string)$req->query('ok') : null));
    $router->post('/' . $usvc, function (Request $req) use ($auth, $usvc): Response {
        $me = $auth->user();
        if ($me === null) { return Response::redirect('/login'); }
        if (!Csrf::check($req->cookie(Csrf::COOKIE), $req->post_('_csrf'))) { return Response::text('419 invalid CSRF', 419); }
        $u = (string)$me['username'];
        $act = (string)$req->post_('action', '');
        $mb = (int)$req->post_('memory_mb', '0');
        $label = UserCache::SVCS[$usvc]['label'];
        $msg = 'Done.';
        switch ($act) {
            case 'install':
                $r = $usvc === 'memcached' ? UserCache::installMemcached($u, $mb) : ['ok' => false, 'error' => 'Already available.'];
                $msg = $label . ' installed and started.';
                break;
            case 'start':
                $r = UserCache::start($u, $usvc);
                $msg = $label . ' started.';
                break;
            case 'stop':
                $r = UserCache::stop($u, $usvc);
                $msg = $label . ' stopped. Your data is kept.';
                break;
            case 'memory':
                $r = UserCache::setMemory($u, $usvc, $mb);
                $msg = 'Memory limit set to ' . $mb . ' MB (used the next time ' . $label . ' starts).';
                break;
            case 'flush':
                $r = UserCache::flush($u, $usvc);
                $msg = 'All ' . $label . ' data flushed.';
                break;
            case 'uninstall':
                $r = UserCache::uninstall($u, $usvc);
                $msg = $label . ' uninstalled. Configuration removed; your saved data stays.';
                break;
            default:
                $r = ['ok' => false, 'error' => 'Unknown action.'];
        }
        Audit::log('cache.account.' . $act, (int)$me['id'], $u, 'usercache', $usvc, $req->ip(), $r['ok'] ? 'ok' : 'error', ['memory_mb' => $mb]);
        return Response::redirect('/' . $usvc . '?' . ($r['ok'] ? 'ok=' . rawurlencode($msg) : 'err=' . rawurlencode((string)$r['error'])));
    });
}

// ---- Exclusive: WordPress Accelerator -------------------------------------
$wpAccView = static function (Request $req, ?string $err = null, ?string $ok = null) use ($page, $auth): Response {
    $me = $auth->user();
    if ($me === null) { return Response::redirect('/login'); }
    $u = (string)$me['username'];
    $domains = AccountDomains::forUser((int)$me['id']);
    foreach ($domains as &$d) {
        $d['wp_version'] = Wp::installedCore((string)$d['docroot']);
    }
    unset($d);
    $backends = [
        'valkey' => !empty(UserCache::status($u, 'valkey')['running']),
        'memcached' => !empty(UserCache::status($u, 'memcached')['running']),
    ];
    return $page('wordpress-accelerator', [
        'active' => '/dashboard', 'title' => 'WordPress Accelerator',
        'domains' => $domains,
        'backends' => $backends,
        'wpcli' => is_executable('/usr/local/bin/wp'),
        'error' => $err, 'ok' => $ok,
    ]);
};
$router->get('/wordpress-accelerator', fn (Request $req) => $wpAccView($req,
    $req->query('err') !== null && $req->query('err') !== '' ? (string)$req->query('err') : null,
    $req->query('ok') !== null && $req->query('ok') !== '' ? (string)$req->query('ok') : null));

$router->post('/wordpress-accelerator', function (Request $req) use ($auth, $wpAccView): Response {
    $me = $auth->user();
    if ($me === null) { return Response::redirect('/login'); }
    if (!Csrf::check($req->cookie(Csrf::COOKIE), $req->post_('_csrf'))) { return Response::text('419 invalid CSRF', 419); }
    $uid = (int)$me['id'];
    $act = (string)$req->post_('action', 'toggle');
    $domains = AccountDomains::forUser($uid);
    if ($act === 'enable_all') {
        $done = 0; $failed = 0;
        foreach ($domains as $d) {
            if (Wp::installedCore((string)$d['docroot']) === null) { continue; }
            if (!empty($d['page_cache'])) { continue; }
            $f = DomainManager::features((int)$d['id']);
            $f['page_cache'] = '1';
            $r = DomainManager::saveFeatures($uid, (int)$d['id'], $f);
            if ($r['ok']) { $done++; } else { $failed++; }
        }
        Audit::log('wordpress.accelerator.enable_all', $uid, (string)$me['username'], 'domain', 'all', $req->ip(), $failed === 0 ? 'ok' : 'error', ['enabled' => $done, 'failed' => $failed]);
        return Response::redirect('/wordpress-accelerator?' . ($failed === 0 ? 'ok=' . rawurlencode('Accelerator enabled on ' . $done . ' WordPress site(s).') : 'err=' . rawurlencode($done . ' enabled, ' . $failed . ' failed.')));
    }
    $id = (int)$req->post_('id', '0');
    $on = (string)$req->post_('on', '') === '1';
    $domain = null;
    foreach ($domains as $d) { if ((int)$d['id'] === $id) { $domain = $d; break; } }
    if ($domain === null) {
        return Response::redirect('/wordpress-accelerator?err=' . rawurlencode('Domain not found.'));
    }
    if (Wp::installedCore((string)$domain['docroot']) === null) {
        return Response::redirect('/wordpress-accelerator?err=' . rawurlencode('WordPress was not found in this domain\'s document root.'));
    }
    $f = DomainManager::features($id);
    $f['page_cache'] = $on ? '1' : '';
    $r = DomainManager::saveFeatures($uid, $id, $f);
    Audit::log('wordpress.accelerator.toggle', $uid, (string)$me['username'], 'domain', $id, $req->ip(), $r['ok'] ? 'ok' : 'error', ['on' => $on]);
    return Response::redirect('/wordpress-accelerator?' . ($r['ok'] ? 'ok=' . rawurlencode((string)$domain['name'] . ': accelerator ' . ($on ? 'enabled.' : 'disabled.')) : 'err=' . rawurlencode((string)$r['error'])));
});

// ---- Exclusive: Nginx Cache ----------------------------------------------
$nginxCacheView = static function (Request $req, ?string $err = null, ?string $ok = null) use ($page, $auth): Response {
    $me = $auth->user();
    if ($me === null) { return Response::redirect('/login'); }
    $counts = PageCache::countsByDomain();
    $domains = AccountDomains::forUser((int)$me['id']);
    $total = 0;
    foreach ($domains as &$d) {
        $n = (int)($counts[strtolower((string)$d['name'])] ?? 0);
        $d['cache_files'] = $n;
        $total += $n;
    }
    unset($d);
    $stats = PageCache::stats();
    return $page('nginx-cache', [
        'active' => '/dashboard', 'title' => 'Nginx Cache',
        'domains' => $domains, 'totals' => ['files' => $total, 'bytes' => (int)$stats['bytes']],
        'error' => $err, 'ok' => $ok,
    ]);
};
$router->get('/nginx-cache', fn (Request $req) => $nginxCacheView($req,
    $req->query('err') !== null && $req->query('err') !== '' ? (string)$req->query('err') : null,
    $req->query('ok') !== null && $req->query('ok') !== '' ? (string)$req->query('ok') : null));

$router->post('/nginx-cache/purge', function (Request $req) use ($auth): Response {
    $me = $auth->user();
    if ($me === null) { return Response::redirect('/login'); }
    if (!Csrf::check($req->cookie(Csrf::COOKIE), $req->post_('_csrf'))) { return Response::text('419 invalid CSRF', 419); }
    $domains = array_column(AccountDomains::forUser((int)$me['id']), 'name');
    $action = (string)$req->post_('action', '');
    if ($action === 'all') {
        $removed = PageCache::purgeMany($domains);
        Audit::log('nginx_cache.purge', (int)$me['id'], (string)$me['username'], 'domain', 'all', $req->ip(), 'ok', ['removed' => $removed]);
        return Response::redirect('/nginx-cache?ok=' . rawurlencode('All cached pages for your domains were purged (' . $removed . ' files).'));
    }
    $domain = trim((string)$req->post_('domain', ''));
    if ($domain === '' || !in_array($domain, $domains, true)) {
        return Response::redirect('/nginx-cache?err=' . rawurlencode('Domain not found.'));
    }
    $r = PageCache::purge($domain);
    Audit::log('nginx_cache.purge', (int)$me['id'], (string)$me['username'], 'domain', $domain, $req->ip(), 'ok', ['removed' => $r['removed']]);
    return Response::redirect('/nginx-cache?ok=' . rawurlencode('Cached pages for ' . $domain . ' purged (' . (int)$r['removed'] . ' files).'));
});

// IP Blocker (ufw deny, server-wide)
$ipBlockView = static function (Request $req, ?string $err = null, ?string $ok = null) use ($page, $auth) {
    $me = $auth->user();
    if ($me === null) { return Response::redirect('/login'); }
    if (($me['role'] ?? '') !== 'admin') { return Response::text('403 admins only', 403); }
    return $page('ip-blocker', [
        'active' => '/security', 'title' => 'IP Blocker',
        'ips' => IpBlocker::listing(), 'available' => IpBlocker::available(),
        'error' => $err, 'ok' => $ok,
    ]);
};
$router->get('/ip-blocker', fn (Request $req) => $ipBlockView($req,
    $req->query('err') !== null && $req->query('err') !== '' ? (string)$req->query('err') : null,
    $req->query('ok') !== null && $req->query('ok') !== '' ? (string)$req->query('ok') : null));

$router->post('/ip-blocker', function (Request $req) use ($ipBlockView, $auth): Response {
    $me = $auth->user();
    if ($me === null) { return Response::redirect('/login'); }
    if (!Csrf::check($req->cookie(Csrf::COOKIE), $req->post_('_csrf'))) { return Response::text('419 invalid CSRF', 419); }
    if (($me['role'] ?? '') !== 'admin') { return Response::text('403 admins only', 403); }
    $r = IpBlocker::add((string)$req->post_('ip', ''));
    return Response::redirect('/ip-blocker?' . ($r['ok'] ? 'ok=' . rawurlencode('IP blocked.') : 'err=' . rawurlencode((string)$r['error'])));
});

$router->post('/ip-blocker/remove', function (Request $req) use ($auth): Response {
    $me = $auth->user();
    if ($me === null) { return Response::redirect('/login'); }
    if (!Csrf::check($req->cookie(Csrf::COOKIE), $req->post_('_csrf'))) { return Response::text('419 invalid CSRF', 419); }
    if (($me['role'] ?? '') !== 'admin') { return Response::text('403 admins only', 403); }
    $r = IpBlocker::remove((string)$req->post_('ip', ''));
    return Response::redirect('/ip-blocker?' . ($r['ok'] ? 'ok=' . rawurlencode('IP unblocked.') : 'err=' . rawurlencode((string)$r['error'])));
});

// Server Status (uptime, load, memory, disk, services)
$router->get('/server-status', function (Request $req) use ($page, $auth): Response {
    $me = $auth->user();
    if ($me === null) { return Response::redirect('/login'); }
    return $page('server-status', ['active' => '/dashboard', 'title' => 'Server Status', 's' => ServerStatus::snapshot()]);
});

// User Manager (admin only): create/delete panel users
$userMgrView = static function (Request $req, ?string $err = null, ?string $ok = null, ?string $newPass = null) use ($page, $auth) {
    $me = $auth->user();
    if ($me === null) { return Response::redirect('/login'); }
    if (($me['role'] ?? '') !== 'admin') { return Response::text('403 admins only', 403); }
    return $page('user-manager', [
        'active' => '/account', 'title' => 'User Manager',
        'rows' => Connection::all('SELECT id, username, email, role, status, last_login_at FROM users ORDER BY id'),
        'error' => $err, 'ok' => $ok, 'newPass' => $newPass,
    ]);
};
$router->get('/user-manager', fn (Request $req) => $userMgrView($req,
    $req->query('err') !== null && $req->query('err') !== '' ? (string)$req->query('err') : null,
    $req->query('ok') !== null && $req->query('ok') !== '' ? (string)$req->query('ok') : null));

$router->post('/user-manager/create', function (Request $req) use ($userMgrView, $auth): Response {
    $me = $auth->user();
    if ($me === null) { return Response::redirect('/login'); }
    if (!Csrf::check($req->cookie(Csrf::COOKIE), $req->post_('_csrf'))) { return Response::text('419 invalid CSRF', 419); }
    if (($me['role'] ?? '') !== 'admin') { return Response::text('403 admins only', 403); }
    $u = strtolower(trim((string)$req->post_('username', '')));
    $email = trim((string)$req->post_('email', ''));
    $role  = (string)$req->post_('role', 'user') === 'admin' ? 'admin' : 'user';
    $pass  = (string)$req->post_('password', '');
    if (Validator::username($u) !== null) { return $userMgrView($req, 'Invalid username: 2–32 chars, lowercase letters, digits, dot, underscore, hyphen.'); }
    if (Validator::email($email) !== null) { return $userMgrView($req, 'Invalid email address.'); }
    if (($verr = Validator::password($pass)) !== null) { return $userMgrView($req, (string)$verr); }
    if (Connection::value('SELECT id FROM users WHERE username = :u OR email = :e', ['u' => $u, 'e' => $email]) !== null) {
        return $userMgrView($req, 'That username or email is already in use.');
    }
    $id = Connection::insert('users', [
        'username' => $u, 'email' => $email, 'password_hash' => PasswordHasher::hash($pass), 'role' => $role, 'status' => 'active',
    ]);
    Audit::log('user.create', (int)$me['id'], (string)$me['username'], 'user', $id, $req->ip(), 'ok', ['role' => $role]);
    return $userMgrView($req, null, "User $u created.", null);
});

$router->post('/user-manager/delete', function (Request $req) use ($userMgrView, $auth): Response {
    $me = $auth->user();
    if ($me === null) { return Response::redirect('/login'); }
    if (!Csrf::check($req->cookie(Csrf::COOKIE), $req->post_('_csrf'))) { return Response::text('419 invalid CSRF', 419); }
    if (($me['role'] ?? '') !== 'admin') { return Response::text('403 admins only', 403); }
    $id = (int)$req->post_('id', '0');
    if ($id === (int)$me['id']) { return $userMgrView($req, 'You cannot delete your own account.'); }
    $target = Connection::one('SELECT username, role FROM users WHERE id = :i', ['i' => $id]);
    if ($target === null) { return $userMgrView($req, 'User not found.'); }
    if ($target['role'] === 'admin' && (int)Connection::value("SELECT COUNT(*) FROM users WHERE role = 'admin'") <= 1) {
        return $userMgrView($req, 'Cannot delete the last admin user.');
    }
    Connection::run('DELETE FROM users WHERE id = :i', ['i' => $id]);
    Audit::log('user.delete', (int)$me['id'], (string)$me['username'], 'user', $id, $req->ip(), 'ok', ['username' => $target['username']]);
    return $userMgrView($req, null, 'User ' . $target['username'] . ' deleted.');
});

// How to Access SSH + Documentation (Exclusive For FPanel)
$router->get('/how-to-ssh', function (Request $req) use ($page, $auth): Response {
    $me = $auth->user();
    if ($me === null) { return Response::redirect('/login'); }
    $users = [];
    foreach (file('/etc/passwd', FILE_IGNORE_NEW_LINES) ?: [] as $line) {
        $c = explode(':', $line);
        if (count($c) >= 7 && (int)$c[2] === 0) { $users[] = $c[0]; continue; }
        if (count($c) >= 7 && (int)$c[2] >= 1000 && (int)$c[2] < 65000) { $users[] = $c[0]; }
    }
    $sshd = @file_get_contents('/etc/ssh/sshd_config') ?: '';
    $pwAuth = str_contains($sshd, 'PasswordAuthentication yes');
    foreach (glob('/etc/ssh/sshd_config.d/*.conf') ?: [] as $f) {
        if (str_contains((string)@file_get_contents($f), 'PasswordAuthentication yes')) { $pwAuth = true; }
    }
    $port = 22;
    if (preg_match('/^\s*Port\s+(\d+)/m', $sshd, $m)) { $port = (int)$m[1]; }
    return $page('how-to-ssh', [
        'active' => '/dashboard', 'title' => 'How to Access SSH',
        'ip' => \Fpanel\Service\Stats::publicIp(), 'port' => $port, 'users' => array_values(array_unique($users)),
        'passwordAuth' => $pwAuth, 'keyAuth' => is_file('/root/.ssh/authorized_keys'),
        'hostname' => (string)(gethostname() ?: 'fpanel'),
    ]);
});

$router->get('/documentation', function (Request $req) use ($page, $auth): Response {
    $me = $auth->user();
    if ($me === null) { return Response::redirect('/login'); }
    return $page('documentation', ['active' => '/dashboard', 'title' => 'Documentation', 'ip' => \Fpanel\Service\Stats::publicIp()]);
});

// Web Disk (WebDAV) — main account + additional account folders.
$webdiskView = static function (Request $req, ?string $err = null, ?string $ok = null) use ($page, $auth): Response {
    $me = $auth->user();
    if ($me === null) {
        return Response::redirect('/login');
    }
    $u = (string)$me['username'];
    $uid = (int)$me['id'];
    $configure = $req->query('configure');
    $home = FileManager::home($u);
    return $page('webdisk', [
        'active'    => '/files',
        'title'     => 'Web Disk',
        'running'   => WebDisk::enabled(),
        'available' => WebDisk::available(),
        'accounts'  => WebDisk::listing($uid),
        'domains'   => Connection::all('SELECT id, name, docroot FROM domains WHERE user_id = :u ORDER BY name', ['u' => $uid]),
        'home'      => $home,
        'publicIp'  => \Fpanel\Service\Stats::publicIp(),
        'configure' => $configure !== null ? (string)$configure : null,
        'error'     => $err ?? ($req->query('err') !== null && $req->query('err') !== '' ? (string)$req->query('err') : null),
        'ok'        => $ok ?? ($req->query('ok') !== null && $req->query('ok') !== '' ? (string)$req->query('ok') : null),
    ]);
};
$router->get('/webdisk', fn (Request $req) => $webdiskView($req));

$router->post('/webdisk/toggle', function (Request $req) use ($webdiskView, $auth): Response {
    $me = $auth->user();
    if ($me === null) { return Response::redirect('/login'); }
    if (!Csrf::check($req->cookie(Csrf::COOKIE), $req->post_('_csrf'))) { return Response::text('419 invalid CSRF', 419); }
    if (($me['role'] ?? '') !== 'admin') { return Response::text('403 admins only', 403); }
    $r = WebDisk::set($req->post_('on', '0') === '1');
    return Response::redirect('/webdisk?' . ($r['ok'] ? 'ok=' . rawurlencode('Web Disk updated.') : 'err=' . rawurlencode((string)$r['error'])));
});

$router->post('/webdisk/password', function (Request $req) use ($auth): Response {
    $me = $auth->user();
    if ($me === null) { return Response::redirect('/login'); }
    if (!Csrf::check($req->cookie(Csrf::COOKIE), $req->post_('_csrf'))) { return Response::text('419 invalid CSRF', 419); }
    $pass = (string)$req->post_('pass', '');
    $pass2 = (string)$req->post_('pass2', $pass);
    $r = WebDisk::setPassword((int)$me['id'], (string)$me['username'], '0', $pass, $pass2);
    return Response::redirect('/webdisk?' . ($r['ok'] ? 'ok=' . rawurlencode('Web Disk password saved.') : 'err=' . rawurlencode((string)$r['error'])));
});

$router->post('/user-manager/update', function (Request $req) use ($userMgrView, $auth): Response {
    $me = $auth->user();
    if ($me === null) { return Response::redirect('/login'); }
    if (($me['role'] ?? '') !== 'admin') { return Response::text('403 admins only', 403); }
    if (!Csrf::check($req->cookie(Csrf::COOKIE), $req->post_('_csrf'))) { return Response::text('419 invalid CSRF', 419); }
    $id = (int)$req->post_('id', '0');
    $target = Connection::one('SELECT * FROM users WHERE id = :i', ['i' => $id]);
    if ($target === null) { return $userMgrView($req, 'User not found.'); }
    $email = trim((string)$req->post_('email', ''));
    if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) { return $userMgrView($req, 'Enter a valid email address.'); }
    $taken = (int)Connection::value('SELECT COUNT(*) FROM users WHERE lower(email) = lower(:e) AND id <> :i', ['e' => $email, 'i' => $id]);
    if ($taken > 0) { return $userMgrView($req, 'That email address is already used.'); }
    $role = (string)$req->post_('role', 'user') === 'admin' ? 'admin' : 'user';
    $status = (string)$req->post_('status', 'active') === 'suspended' ? 'suspended' : 'active';
    if ($id === (int)$me['id'] && $role !== 'admin') { return $userMgrView($req, 'You cannot remove your own admin role.'); }
    Connection::run('UPDATE users SET email = :e, role = :r, status = :s, updated_at = datetime(\'now\') WHERE id = :i',
        ['e' => $email, 'r' => $role, 's' => $status, 'i' => $id]);
    return Response::redirect('/user-manager?ok=' . rawurlencode('User updated.'));
});
$router->post('/user-manager/password', function (Request $req) use ($userMgrView, $auth): Response {
    $me = $auth->user();
    if ($me === null) { return Response::redirect('/login'); }
    if (($me['role'] ?? '') !== 'admin') { return Response::text('403 admins only', 403); }
    if (!Csrf::check($req->cookie(Csrf::COOKIE), $req->post_('_csrf'))) { return Response::text('419 invalid CSRF', 419); }
    $id = (int)$req->post_('id', '0');
    $target = Connection::one('SELECT * FROM users WHERE id = :i', ['i' => $id]);
    if ($target === null) { return $userMgrView($req, 'User not found.'); }
    $pass = (string)$req->post_('password', '');
    if (($v = Validator::password($pass)) !== null) { return $userMgrView($req, (string)$v); }
    Connection::run('UPDATE users SET password_hash = :h, updated_at = datetime(\'now\') WHERE id = :i',
        ['h' => PasswordHasher::hash($pass), 'i' => $id]);
    Connection::run('DELETE FROM sessions WHERE user_id = :i', ['i' => $id]);
    Audit::log('user.password_admin', (int)$me['id'], (string)$me['username'], 'user', $id, $req->ip(), 'ok', []);
    return Response::redirect('/user-manager?ok=' . rawurlencode('Password changed for ' . $target['username'] . '.'));
});

$router->post('/webdisk/accounts/create', function (Request $req) use ($auth): Response {
    $me = $auth->user();
    if ($me === null) { return Response::redirect('/login'); }
    if (!Csrf::check($req->cookie(Csrf::COOKIE), $req->post_('_csrf'))) { return Response::text('419 invalid CSRF', 419); }
    $r = WebDisk::createAccount((int)$me['id'], (string)$me['username'],
        (string)$req->post_('domain_id', '0'), (string)$req->post_('user', ''),
        (string)$req->post_('pass', ''), (string)$req->post_('pass2', ''),
        (string)$req->post_('dir', ''), (string)$req->post_('permissions', 'rw'));
    return Response::redirect('/webdisk?' . ($r['ok']
        ? 'ok=' . rawurlencode('Web Disk account created: ' . (string)$r['login'])
        : 'err=' . rawurlencode((string)$r['error'])));
});

$router->post('/webdisk/accounts/pass', function (Request $req) use ($auth): Response {
    $me = $auth->user();
    if ($me === null) { return Response::redirect('/login'); }
    if (!Csrf::check($req->cookie(Csrf::COOKIE), $req->post_('_csrf'))) { return Response::text('419 invalid CSRF', 419); }
    $id = (int)$req->post_('id', '0');
    $r = WebDisk::setPassword((int)$me['id'], (string)$me['username'], (string)$id,
        (string)$req->post_('pass', ''), (string)$req->post_('pass2', ''));
    return Response::redirect('/webdisk?' . ($id > 0 ? 'configure=' . $id . '&' : '') . ($r['ok']
        ? 'ok=' . rawurlencode('Web Disk password saved.')
        : 'err=' . rawurlencode((string)$r['error'])));
});

$router->post('/webdisk/accounts/permissions', function (Request $req) use ($auth): Response {
    $me = $auth->user();
    if ($me === null) { return Response::redirect('/login'); }
    if (!Csrf::check($req->cookie(Csrf::COOKIE), $req->post_('_csrf'))) { return Response::text('419 invalid CSRF', 419); }
    $r = WebDisk::setPermissions((int)$me['id'], (int)$req->post_('id', '0'), (string)$req->post_('permissions', 'rw'));
    return Response::redirect('/webdisk?' . ($r['ok'] ? 'ok=' . rawurlencode('Permissions updated.') : 'err=' . rawurlencode((string)$r['error'])));
});

$router->post('/webdisk/accounts/directory', function (Request $req) use ($auth): Response {
    $me = $auth->user();
    if ($me === null) { return Response::redirect('/login'); }
    if (!Csrf::check($req->cookie(Csrf::COOKIE), $req->post_('_csrf'))) { return Response::text('419 invalid CSRF', 419); }
    $id = (int)$req->post_('id', '0');
    $r = WebDisk::setDirectory((int)$me['id'], (string)$me['username'], $id, (string)$req->post_('dir', ''));
    return Response::redirect('/webdisk?' . ($r['ok'] ? 'configure=' . $id . '&ok=' . rawurlencode('Directory updated.') : 'err=' . rawurlencode((string)$r['error'])));
});

$router->post('/webdisk/accounts/delete', function (Request $req) use ($auth): Response {
    $me = $auth->user();
    if ($me === null) { return Response::redirect('/login'); }
    if (!Csrf::check($req->cookie(Csrf::COOKIE), $req->post_('_csrf'))) { return Response::text('419 invalid CSRF', 419); }
    $r = WebDisk::delete((int)$me['id'], (int)$req->post_('id', '0'));
    return Response::redirect('/webdisk?' . ($r['ok'] ? 'ok=' . rawurlencode('Web Disk account deleted.') : 'err=' . rawurlencode((string)$r['error'])));
});

$router->get('/webdisk/config', function (Request $req) use ($auth): Response {
    $me = $auth->user();
    if ($me === null) { return Response::redirect('/login'); }
    $uid = (int)$me['id'];
    $u = (string)$me['username'];
    $login = (string)$req->query('login', 'main');
    $name = $u;
    $abs = realpath(FileManager::home($u)) ?: FileManager::home($u);
    $perm = 'rw';
    if ($login !== 'main') {
        $row = Connection::one('SELECT * FROM webdisk_accounts WHERE id = :i AND user_id = :u', ['i' => (int)$login, 'u' => $uid]);
        if ($row === null) { return Response::text('Web Disk account not found.', 404); }
        $name = (string)$row['name'];
        $perm = (string)$row['permissions'];
        $abs = WebDisk::homeFor($u, (string)$row['rel_dir']) ?: $abs;
    }
    $url = 'http://' . \Fpanel\Service\Stats::publicIp() . ':2078/';
    $body = "FPanel Web Disk connection\n"
        . "===========================\n"
        . "Web Disk URL : {$url}\n"
        . "Username     : {$name}\n"
        . "Directory    : {$abs}\n"
        . "Permissions  : " . ($perm === 'ro' ? 'Read-Only' : 'Read-Write') . "\n"
        . "Protocol     : WebDAV over HTTP, port 2078\n\n"
        . "Windows: Map network drive -> {$url}\n"
        . "macOS: Finder -> Go -> Connect to Server -> {$url}\n"
        . "Password: use the password set in FPanel for this Web Disk account.\n";
    $filename = 'webdisk-' . preg_replace('/[^a-z0-9_.-]+/i', '_', $name) . '.txt';
    return Response::text($body, 200)
        ->withHeader('Content-Type', 'text/plain; charset=utf-8')
        ->withHeader('Content-Disposition', 'attachment; filename="' . $filename . '"')
        ->withHeader('Cache-Control', 'private, no-store');
});

// MongoDB Server (Exclusive): per-account FerretDB on a private unix socket
$mongoView = static function (Request $req, ?string $err = null, ?string $ok = null) use ($page, $auth): Response {
    $me = $auth->user();
    if ($me === null) { return Response::redirect('/login'); }
    return $page('mongodb', [
        'active' => '/dashboard', 'title' => 'MongoDB Server',
        'st' => Ferret::status((string)$me['username']),
        'error' => $err ?? ($req->query('err') !== null && $req->query('err') !== '' ? (string)$req->query('err') : null),
        'ok' => $ok ?? ($req->query('ok') !== null && $req->query('ok') !== '' ? (string)$req->query('ok') : null),
    ]);
};
$router->get('/mongodb', fn (Request $req) => $mongoView($req));

$router->post('/mongodb', function (Request $req) use ($auth, $mongoView): Response {
    $me = $auth->user();
    if ($me === null) { return Response::redirect('/login'); }
    if (!Csrf::check($req->cookie(Csrf::COOKIE), $req->post_('_csrf'))) { return Response::text('419 invalid CSRF', 419); }
    $u = (string)$me['username'];
    $act = (string)$req->post_('action', '');
    $r = match ($act) {
        'activate'   => Ferret::activate($u),
        'start'      => Ferret::start($u),
        'stop'       => Ferret::stop($u),
        'deactivate' => Ferret::deactivate($u),
        default      => ['ok' => false, 'error' => 'Unknown action.'],
    };
    Audit::log('mongodb.' . $act, (int)$me['id'], $u, 'mongodb', $u, $req->ip(), $r['ok'] ? 'ok' : 'error', []);
    if (!$r['ok']) {
        return Response::redirect('/mongodb?err=' . rawurlencode((string)$r['error']));
    }
    $msg = match ($act) {
        'activate'   => 'MongoDB activated and running.',
        'start'      => 'MongoDB started.',
        'stop'       => 'MongoDB stopped. Your data is kept.',
        'deactivate' => 'MongoDB deactivated. Configuration removed; your saved data stays.',
        default      => 'Done.',
    };
    return Response::redirect('/mongodb?ok=' . rawurlencode($msg));
});

// FPanel Apps (one-click catalog) + ModSecurity status page
$router->get('/fpanel-apps', function (Request $req) use ($page, $auth): Response {
    $me = $auth->user();
    if ($me === null) { return Response::redirect('/login'); }
    return $page('fpanel-apps', ['active' => '/software', 'title' => 'FPanel Apps']);
});
$router->get('/modsecurity', function (Request $req) use ($page, $auth): Response {
    $me = $auth->user();
    if ($me === null) { return Response::redirect('/login'); }
    $domains = Connection::all(
        'SELECT d.id, d.name, COALESCE(f.modsec, 0) AS modsec FROM domains d
           LEFT JOIN domain_features f ON f.domain_id = d.id
          WHERE d.user_id = :u ORDER BY d.name', ['u' => (int)$me['id']]
    );
    return $page('modsecurity', [
        'active' => '/security-overview', 'title' => 'ModSecurity',
        'available' => is_file('/etc/modsecurity/fpanel-modsec.conf') && is_file('/usr/lib/nginx/modules/ngx_http_modsecurity_module.so'),
        'domains' => $domains,
        'error' => $req->query('err') !== null && $req->query('err') !== '' ? (string)$req->query('err') : null,
        'ok' => $req->query('ok') !== null && $req->query('ok') !== '' ? (string)$req->query('ok') : null,
    ]);
});
$modsecSet = static function (array $me, int $domainId, bool $on): array {
    $d = Connection::one('SELECT * FROM domains WHERE id = :i AND user_id = :u', ['i' => $domainId, 'u' => (int)$me['id']]);
    if ($d === null) { return ['ok' => false, 'error' => 'Domain not found.']; }
    $f = DomainManager::features($domainId);
    $f['modsec'] = $on ? '1' : '';
    foreach (['force_https','csp','hotlink','xmlrpc_block','autoindex','page_cache','modsec'] as $k) { $f[$k] = !empty($f[$k]) ? '1' : ''; }
    $r = DomainManager::saveFeatures((int)$me['id'], $domainId, $f);
    return ['ok' => $r['ok'], 'error' => $r['error'] ?? null];
};
$router->post('/modsecurity/toggle', function (Request $req) use ($auth, $modsecSet): Response {
    $me = $auth->user();
    if ($me === null) { return Response::redirect('/login'); }
    if (!Csrf::check($req->cookie(Csrf::COOKIE), $req->post_('_csrf'))) { return Response::text('419 invalid CSRF', 419); }
    $on = (string)$req->post_('state', '0') === '1';
    $r = $modsecSet($me, (int)$req->post_('id', '0'), $on);
    Audit::log('modsec.toggle', (int)$me['id'], (string)$me['username'], 'domain', (int)$req->post_('id', '0'), $req->ip(), $r['ok'] ? 'ok' : 'error', ['on' => $on]);
    return Response::redirect('/modsecurity?' . ($r['ok'] ? 'ok=' . rawurlencode('ModSecurity ' . ($on ? 'enabled' : 'disabled') . '.') : 'err=' . rawurlencode((string)$r['error'])));
});
$router->post('/modsecurity/toggle-all', function (Request $req) use ($auth, $modsecSet): Response {
    $me = $auth->user();
    if ($me === null) { return Response::redirect('/login'); }
    if (!Csrf::check($req->cookie(Csrf::COOKIE), $req->post_('_csrf'))) { return Response::text('419 invalid CSRF', 419); }
    $on = (string)$req->post_('state', '0') === '1';
    $domains = Connection::all('SELECT id FROM domains WHERE user_id = :u', ['u' => (int)$me['id']]);
    $done = 0; $lastErr = null;
    foreach ($domains as $d) {
        $r = $modsecSet($me, (int)$d['id'], $on);
        if ($r['ok']) { $done++; } else { $lastErr = $r['error']; }
    }
    Audit::log('modsec.toggle_all', (int)$me['id'], (string)$me['username'], 'domain', 'all', $req->ip(), $lastErr === null ? 'ok' : 'error', ['on' => $on, 'count' => $done]);
    if ($lastErr !== null && $done === 0) { return Response::redirect('/modsecurity?err=' . rawurlencode((string)$lastErr)); }
    return Response::redirect('/modsecurity?ok=' . rawurlencode('ModSecurity ' . ($on ? 'enabled' : 'disabled') . ' for ' . $done . ' domain(s).'));
});

// ---------- Runtime Manager: real install/remove via mise helper ----------
$runtimeView = static function (Request $req, array $extra = []) use ($page): Response {
    $refresh  = (string)$req->query('refresh', '') === '1';
    $versions = RuntimeManager::versions($refresh);
    $managed  = RuntimeManager::managed();
    $detected = Runtimes::detect();
    $system   = [];
    foreach (RuntimeManager::RUNTIMES as $k => $_meta) {
        $d = $detected[$k] ?? ['installed' => false, 'version' => '', 'path' => ''];
        $system[$k] = [
            'installed' => (bool)$d['installed'],
            'version'   => (string)$d['version'],
            'path'      => (string)$d['path'],
        ];
    }
    $verify = (string)$req->query('verify', '') === '1' ? RuntimeManager::verify() : null;
    $detail = !empty($extra['rtmDetail']);
    unset($extra['rtmDetail']);
    return $page($detail ? 'runtime-detail' : 'runtime-manager', $extra + [
        'active'      => '/apps',
        'title'       => 'Runtime Manager',
        'versions'    => $versions,
        'managed'     => $managed,
        'system'      => $system,
        'miseVersion' => RuntimeManager::miseVersion(),
        'verify'      => $verify,
        'ok'          => (string)$req->query('ok', ''),
        'err'         => (string)$req->query('err', ''),
    ]);
};

$router->get('/runtime-manager', function (Request $req) use ($auth, $runtimeView): Response {
    if ($auth->user() === null) {
        return Response::redirect('/login');
    }
    return $runtimeView($req);
});

$router->get('/runtime-manager/{slug}', function (Request $req, array $params) use ($auth, $runtimeView): Response {
    if ($auth->user() === null) {
        return Response::redirect('/login');
    }
    $slug = (string)($params['slug'] ?? '');
    $key  = RuntimeManager::keyForSlug($slug);
    if ($key === null) {
        return Response::redirect('/runtime-manager?err=' . rawurlencode('Unknown runtime.'));
    }
    $meta = RuntimeManager::RUNTIMES[$key];
    return $runtimeView($req, [
        'rtmDetail' => true,
        'rtmKey'    => $key,
        'slug'      => $slug,
        'title'     => $meta['title'],
        'active'    => '/apps',
    ]);
});

$runtimeAction = static function (string $route, callable $fn) use ($auth, $router): void {
    $router->post($route, function (Request $req) use ($auth, $fn): Response {
        $me = $auth->user();
        if ($me === null) {
            return Response::redirect('/login');
        }
        if (($me['role'] ?? '') !== 'admin') {
            return Response::text('403 admins only', 403);
        }
        if (!Csrf::check($req->cookie(Csrf::COOKIE), $req->post_('_csrf'))) {
            return Response::text('419 invalid CSRF', 419);
        }
        $r    = $fn($me, $req);
        $back = RuntimeManager::backUrl((string)($r['back'] ?? ''));
        if (!empty($r['ok'])) {
            return Response::redirect($back . '?ok=' . rawurlencode((string)($r['message'] ?? 'Done.')));
        }
        return Response::redirect($back . '?err=' . rawurlencode((string)($r['error'] ?? 'The operation failed.')));
    });
};

$runtimeAction('/runtime-manager/install', function (array $me, Request $req): array {
    $rt   = trim((string)$req->post_('runtime', ''));
    $ver  = trim((string)$req->post_('version', ''));
    $back = (string)$req->post_('back', '');
    $r    = RuntimeManager::install($rt, $ver);
    Audit::log('runtime.install', (int)$me['id'], (string)$me['username'], 'runtime',
        $rt . '@' . $ver, $req->ip(), $r['ok'] ? 'ok' : 'error',
        ['runtime' => $rt, 'version' => $ver]);
    return $r + ['back' => $back];
});

$runtimeAction('/runtime-manager/remove', function (array $me, Request $req): array {
    $rt   = trim((string)$req->post_('runtime', ''));
    $ver  = trim((string)$req->post_('version', ''));
    $back = (string)$req->post_('back', '');
    $r    = RuntimeManager::remove($rt, $ver);
    Audit::log('runtime.remove', (int)$me['id'], (string)$me['username'], 'runtime',
        $rt . '@' . $ver, $req->ip(), $r['ok'] ? 'ok' : 'error',
        ['runtime' => $rt, 'version' => $ver]);
    return $r + ['back' => $back];
});

$runtimeAction('/runtime-manager/update', function (array $me, Request $req): array {
    $rt   = trim((string)$req->post_('runtime', ''));
    $back = (string)$req->post_('back', '');
    $r    = RuntimeManager::updateToLatest($rt);
    Audit::log('runtime.update', (int)$me['id'], (string)$me['username'], 'runtime',
        $rt, $req->ip(), $r['ok'] ? 'ok' : 'error', ['runtime' => $rt]);
    return $r + ['back' => $back];
});

$runtimeAction('/runtime-manager/uninstall', function (array $me, Request $req): array {
    $r = RuntimeManager::uninstallAll();
    Audit::log('runtime.uninstall_all', (int)$me['id'], (string)$me['username'], 'runtime',
        'all', $req->ip(), $r['ok'] ? 'ok' : 'error', []);
    return $r + ['back' => ''];
});

// Terminal (ttyd, on demand, admin only)
$termView = static function (Request $req, ?string $err = null) use ($page, $auth): Response {
    $me = $auth->user();
    if ($me === null) { return Response::redirect('/login'); }
    if (($me['role'] ?? '') !== 'admin') { return Response::text('403 admins only', 403); }
    $running = Terminal::running();
    return $page('terminal', [
        'active' => '/dashboard', 'title' => 'Terminal',
        'running' => $running, 'available' => Terminal::available(),
        'url' => $running ? '/terminal/' . Terminal::token() . '/' : '',
        'error' => $err,
    ]);
};
$router->get('/terminal', fn (Request $req) => $termView($req));
$router->post('/terminal/start', function (Request $req) use ($termView, $auth): Response {
    $me = $auth->user();
    if ($me === null) { return Response::redirect('/login'); }
    if (!Csrf::check($req->cookie(Csrf::COOKIE), $req->post_('_csrf'))) { return Response::text('419 invalid CSRF', 419); }
    if (($me['role'] ?? '') !== 'admin') { return Response::text('403 admins only', 403); }
    $r = Terminal::start();
    Audit::log('terminal.start', (int)$me['id'], (string)$me['username'], 'terminal', 'ttyd', $req->ip(), $r['ok'] ? 'ok' : 'error', []);
    return $termView($req, $r['ok'] ? null : (string)$r['error']);
});
// Reconnect = restart ttyd with the same token so a stuck websocket gets a new session.
$router->post('/terminal/reload', function (Request $req) use ($termView, $auth): Response {
    $me = $auth->user();
    if ($me === null) { return Response::redirect('/login'); }
    if (!Csrf::check($req->cookie(Csrf::COOKIE), $req->post_('_csrf'))) { return Response::text('419 invalid CSRF', 419); }
    if (($me['role'] ?? '') !== 'admin') { return Response::text('403 admins only', 403); }
    $tok = Terminal::token();
    if ($tok === '') {
        $r = Terminal::start();
        return $termView($req, $r['ok'] ? null : (string)$r['error']);
    }
    $r = Terminal::start();
    return $termView($req, $r['ok'] ? null : (string)$r['error']);
});
$router->post('/terminal/stop', function (Request $req) use ($termView, $auth): Response {
    $me = $auth->user();
    if ($me === null) { return Response::redirect('/login'); }
    if (!Csrf::check($req->cookie(Csrf::COOKIE), $req->post_('_csrf'))) { return Response::text('419 invalid CSRF', 419); }
    if (($me['role'] ?? '') !== 'admin') { return Response::text('403 admins only', 403); }
    $r = Terminal::stop();
    return $termView($req, $r['ok'] ? null : (string)$r['error']);
});

// Speed Booster / Nginx Cache / WordPress Accelerator — page cache control
$speedView = static function (Request $req, ?string $err = null, ?string $ok = null) use ($page, $auth): Response {
    $me = $auth->user();
    if ($me === null) { return Response::redirect('/login'); }
    $domains = Connection::all(
        'SELECT d.id, d.name, d.type, COALESCE(f.page_cache, 0) AS page_cache
           FROM domains d LEFT JOIN domain_features f ON f.domain_id = d.id
          WHERE d.user_id = :u ORDER BY d.name', ['u' => (int)$me['id']]
    );
    foreach ($domains as &$d) { $d['ssl_live'] = LetsEncrypt::hasCert((string)$d['name']); }
    unset($d);
    return $page('speed', [
        'active' => '/domains', 'title' => 'Speed Booster / Nginx Cache',
        'domains' => $domains, 'stats' => PageCache::stats(),
        'error' => $err, 'ok' => $ok,
    ]);
};
$router->get('/speed', fn (Request $req) => $speedView(
    $req,
    $req->query('err') !== null && $req->query('err') !== '' ? (string)$req->query('err') : null,
    $req->query('ok') !== null && $req->query('ok') !== '' ? (string)$req->query('ok') : null
));

$router->post('/speed/toggle', function (Request $req) use ($auth, $speedView): Response {
    $me = $auth->user();
    if ($me === null) { return Response::redirect('/login'); }
    if (!Csrf::check($req->cookie(Csrf::COOKIE), $req->post_('_csrf'))) { return Response::text('419 invalid CSRF', 419); }
    $id = (int)$req->post_('id', '0');
    $on = $req->post_('on', '') === '1';
    $d = Connection::one('SELECT * FROM domains WHERE id = :i AND user_id = :u', ['i' => $id, 'u' => (int)$me['id']]);
    if ($d === null) { return $speedView($req, 'Domain not found.'); }
    $f = DomainManager::features($id);
    $f['page_cache'] = $on ? '1' : '';
    foreach (['force_https','csp','hotlink','xmlrpc_block','autoindex','modsec'] as $k) { $f[$k] = !empty($f[$k]) ? '1' : ''; }
    $r = DomainManager::saveFeatures((int)$me['id'], $id, $f);
    Audit::log('domain.page_cache', (int)$me['id'], (string)$me['username'], 'domain', $id, $req->ip(), $r['ok'] ? 'ok' : 'error', ['on' => $on]);
    return Response::redirect('/speed?' . ($r['ok'] ? 'ok=' . rawurlencode((string)$d['name'] . ($on ? ': page cache enabled.' : ': page cache disabled.')) : 'err=' . rawurlencode((string)$r['error'])));
});

$router->post('/speed/purge', function (Request $req) use ($auth): Response {
    $me = $auth->user();
    if ($me === null) { return Response::redirect('/login'); }
    if (!Csrf::check($req->cookie(Csrf::COOKIE), $req->post_('_csrf'))) { return Response::text('419 invalid CSRF', 419); }
    $dom = trim((string)$req->post_('domain', ''));
    if ($dom !== '') {
        $owns = Connection::value('SELECT id FROM domains WHERE name = :n AND user_id = :u', ['n' => $dom, 'u' => (int)$me['id']]);
        if ($owns === null) { return Response::redirect('/speed?err=' . rawurlencode('Domain not found.')); }
    }
    $r = PageCache::purge($dom === '' ? null : $dom);
    Audit::log('pagecache.purge', (int)$me['id'], (string)$me['username'], 'domain', $dom !== '' ? $dom : 'all', $req->ip(), 'ok', ['removed' => $r['removed']]);
    return Response::redirect('/speed?ok=' . rawurlencode(($dom === '' ? 'All cached pages' : 'Cached pages for ' . $dom) . ' purged (' . (int)$r['removed'] . ' files).'));
});

// Per-feature pages (Force HTTPS, XML-RPC, CSP, Hotlink, Directory Indexes)
$featureMeta = [
    'force_https'  => ['Force to HTTPS', 'Automatically redirect all HTTP traffic to HTTPS for your domains and subdomains.', 'lock-keyhole'],
    'csp'          => ['Content-Security-Policy', 'Add a strict CSP header to every response.', 'shield-check'],
    'hotlink'      => ['Hotlink Protection', 'Static files only load from your own site.', 'link'],
    'xmlrpc_block' => ['XML-RPC Access', 'Control access to xmlrpc.php per domain.', 'code-xml'],
    'autoindex'    => ['Indexes', 'Show a file listing when a folder has no index file.', 'list'],
];
$featureView = static function (Request $req, string $feature, ?string $err = null, ?string $ok = null) use ($page, $auth, $featureMeta): Response {
    $me = $auth->user();
    if ($me === null) { return Response::redirect('/login'); }
    if (!isset($featureMeta[$feature])) { return Response::redirect('/domains'); }
    [$title, $lead, $icon] = $featureMeta[$feature];
    $domains = AccountDomains::forUser((int)$me['id']);
    foreach ($domains as &$d) {
        $d['enabled'] = (int)($d[$feature] ?? 0);
    }
    unset($d);
    $view = $feature === 'force_https' ? 'force-https' : ($feature === 'xmlrpc_block' ? 'xmlrpc' : 'feature');
    return $page($view, [
        'active' => '/dashboard', 'title' => $title, 'lead' => $lead, 'icon' => $icon,
        'feature' => $feature, 'domains' => $domains, 'error' => $err, 'ok' => $ok,
    ]);
};
foreach (array_keys($featureMeta) as $feat) {
    $f = str_replace('_', '-', $feat);
    $router->get('/' . $f, fn (Request $req) => $featureView(
        $req, $feat,
        $req->query('err') !== null && $req->query('err') !== '' ? (string)$req->query('err') : null,
        $req->query('ok') !== null && $req->query('ok') !== '' ? (string)$req->query('ok') : null
    ));
}
$featurePath = static fn (string $feat): string => $feat === 'force_https' ? '/force-https' : ($feat === 'xmlrpc_block' ? '/xmlrpc-block' : '/' . str_replace('_', '-', $feat));
$router->post('/feature/toggle', function (Request $req) use ($auth, $featureMeta, $featureView, $featurePath): Response {
    $me = $auth->user();
    if ($me === null) { return Response::redirect('/login'); }
    if (!Csrf::check($req->cookie(Csrf::COOKIE), $req->post_('_csrf'))) { return Response::text('419 invalid CSRF', 419); }
    $id = (int)$req->post_('id', '0');
    $feat = (string)$req->post_('feature', '');
    if (!isset($featureMeta[$feat])) { return Response::redirect('/domains'); }
    $d = Connection::one('SELECT * FROM domains WHERE id = :i AND user_id = :u', ['i' => $id, 'u' => (int)$me['id']]);
    if ($d === null) { return $featureView($req, $feat, 'Domain not found.'); }
    $wantOn = $req->post_('on', '') === '1';
    if ($feat === 'force_https' && $wantOn && !LetsEncrypt::hasCert((string)$d['name'])) {
        return Response::redirect($featurePath($feat) . '?err=' . rawurlencode('An SSL certificate is required before Force to HTTPS can be activated for ' . $d['name'] . '.'));
    }
    $f = DomainManager::features($id);
    $f[$feat] = $wantOn ? '1' : '';
    foreach (['force_https','csp','hotlink','xmlrpc_block','autoindex','page_cache','modsec'] as $k) { $f[$k] = !empty($f[$k]) ? '1' : ''; }
    $r = DomainManager::saveFeatures((int)$me['id'], $id, $f);
    Audit::log('domain.feature.' . $feat, (int)$me['id'], (string)$me['username'], 'domain', $id, $req->ip(), $r['ok'] ? 'ok' : 'error', ['on' => $wantOn]);
    return Response::redirect($featurePath($feat) . '?' . ($r['ok'] ? 'ok=' . rawurlencode((string)$d['name'] . ($wantOn ? ': enabled.' : ': disabled.')) : 'err=' . rawurlencode((string)$r['error'])));
});

// SSL/TLS Certificates — cPanel-style tabs: Wizard, Status, Certificates,
// Keys, Requests, Installation, Settings. Real certbot + OpenSSL operations.
$sslTabs = [
    'wizard'       => 'Wizard',
    'status'       => 'Status',
    'certificates' => 'Certificates',
    'keys'         => 'Keys',
    'requests'     => 'Requests',
    'installation' => 'Installation',
    'settings'     => 'Settings',
];
$sslView = static function (Request $req) use ($page, $auth, $sslTabs): Response {
    $me = $auth->user();
    if ($me === null) {
        return Response::redirect('/login');
    }
    $uid = (int)$me['id'];
    try {
        SslManager::syncLetsEncrypt($uid);
    } catch (\Throwable $e) {
        // The page still works with stored data when certbot is unavailable.
    }
    $tab = (string)$req->query('tab', 'wizard');
    if (!isset($sslTabs[$tab])) {
        $tab = 'wizard';
    }
    $domains = Connection::all(
        'SELECT id, name, type, docroot,
                COALESCE(ssl_status, "none") AS ssl_status,
                COALESCE(ssl_error, "") AS ssl_error,
                COALESCE(ssl_issued_at, "") AS ssl_issued_at,
                updated_at
           FROM domains WHERE user_id = :u ORDER BY name COLLATE NOCASE',
        ['u' => $uid]
    );
    $certs = SslManager::certsFor($uid);
    $keys = SslManager::keysFor($uid);
    $csrs = SslManager::csrsFor($uid);
    $hosts = SslManager::installedHosts($uid);
    $statusRows = SslManager::statusRows($uid);

    $certById = [];
    foreach ($certs as $c) {
        $certById[(int)$c['id']] = $c;
    }
    $csrById = [];
    foreach ($csrs as $c) {
        $csrById[(int)$c['id']] = $c;
    }
    $hostByDomain = [];
    $certInstalledOn = [];
    foreach ($hosts as $h) {
        $hostByDomain[(int)$h['domain_id']] = $h;
        if (!empty($h['cert_id'])) {
            $certInstalledOn[(int)$h['cert_id']][] = (string)$h['name'];
        }
    }
    $installCertId = (int)$req->query('install', 0);
    $installDomainId = (int)$req->query('domain', 0);
    $editCertId = (int)$req->query('edit', 0);
    $editCsrId = (int)$req->query('edit_csr', 0);
    $detailsDomainId = (int)$req->query('details', 0);

    return $page('ssl', [
        'active'             => '/domains',
        'title'              => 'SSL/TLS Certificates',
        'tab'                => $tab,
        'tabs'               => $sslTabs,
        'domains'            => $domains,
        'statusRows'         => $statusRows,
        'certs'              => $certs,
        'keys'               => $keys,
        'csrs'               => $csrs,
        'hosts'              => $hosts,
        'hostByDomain'       => $hostByDomain,
        'certInstalledOn'    => $certInstalledOn,
        'settingsKey'        => SslManager::getDefaultKeyType($uid),
        'keyTypes'           => SslManager::KEY_TYPES,
        'form'               => (string)$req->query('form', ''),
        'installCertId'      => $installCertId,
        'installDomainId'    => $installDomainId,
        'installCert'        => $certById[$installCertId] ?? null,
        'editCert'           => $certById[$editCertId] ?? null,
        'editCsr'            => $csrById[$editCsrId] ?? null,
        'detailsDomainId'    => $detailsDomainId,
        'detailsHost'        => $hostByDomain[$detailsDomainId] ?? null,
        'error'              => $req->query('err') !== null && $req->query('err') !== '' ? (string)$req->query('err') : null,
        'ok'                 => $req->query('ok') !== null && $req->query('ok') !== '' ? (string)$req->query('ok') : null,
    ]);
};
$router->get('/ssl', fn (Request $req) => $sslView($req));

$router->post('/ssl', function (Request $req) use ($auth): Response {
    $me = $auth->user();
    if ($me === null) {
        return Response::redirect('/login');
    }
    if (!Csrf::check($req->cookie(Csrf::COOKIE), $req->post_('_csrf'))) {
        return Response::text('419 invalid CSRF', 419);
    }
    $uid  = (int)$me['id'];
    $user = (string)$me['username'];
    $ip   = $req->ip();
    $act  = (string)$req->post_('action', '');
    $tab  = 'wizard';
    $res  = ['ok' => false, 'message' => 'Unknown SSL action.'];

    switch ($act) {
        case 'wizard_issue':
            $tab = 'wizard';
            $ids = $req->post_('domains', []);
            if (!is_array($ids)) {
                $ids = [$ids];
            }
            $res = SslManager::wizardIssue($uid, $user, $ids, $ip);
            break;
        case 'cert_upload':
            $tab = 'certificates';
            $res = SslManager::uploadCertificate(
                $uid, $user,
                (string)$req->post_('certificate', ''),
                (string)$req->post_('private_key', ''),
                (string)$req->post_('chain', ''),
                (string)$req->post_('description', ''),
                $ip
            );
            break;
        case 'cert_selfsigned':
            $tab = 'certificates';
            $res = SslManager::generateSelfSigned(
                $uid, $user,
                $req->post_('domains', ''),
                (string)$req->post_('key_type', 'system'),
                (int)$req->post_('days', '365'),
                (string)$req->post_('description', ''),
                $ip
            );
            break;
        case 'cert_edit':
            $tab = 'certificates';
            $res = SslManager::editCertificate($uid, $user, (int)$req->post_('id', '0'), (string)$req->post_('description', ''), $ip);
            break;
        case 'cert_delete':
            $tab = 'certificates';
            $res = SslManager::deleteCertificate($uid, $user, (int)$req->post_('id', '0'), $ip);
            break;
        case 'cert_install':
        case 'install_update':
            $tab = 'installation';
            $res = SslManager::installCertificate(
                $uid, $user,
                (int)$req->post_('domain_id', '0'),
                (int)$req->post_('cert_id', '0'),
                $ip
            );
            break;
        case 'host_uninstall':
            $tab = 'installation';
            $res = SslManager::uninstallDomain($uid, $user, (int)$req->post_('domain_id', '0'), $ip);
            break;
        case 'key_generate':
            $tab = 'keys';
            $res = SslManager::generateKey($uid, $user, (string)$req->post_('key_type', 'system'), (string)$req->post_('description', ''), $ip);
            break;
        case 'key_delete':
            $tab = 'keys';
            $res = SslManager::deleteKey($uid, $user, (int)$req->post_('id', '0'), $ip);
            break;
        case 'csr_generate':
            $tab = 'requests';
            $res = SslManager::generateCsr(
                $uid, $user,
                $req->post_('domains', ''),
                (string)$req->post_('description', ''),
                (string)$req->post_('key_choice', 'new:rsa-2048'),
                $ip
            );
            break;
        case 'csr_update':
            $tab = 'requests';
            $res = SslManager::updateCsr(
                $uid, $user,
                (int)$req->post_('id', '0'),
                $req->post_('domains', ''),
                (string)$req->post_('description', ''),
                (string)$req->post_('key_choice', 'keep'),
                $ip
            );
            break;
        case 'csr_delete':
            $tab = 'requests';
            $res = SslManager::deleteCsr($uid, $user, (int)$req->post_('id', '0'), $ip);
            break;
        case 'settings_save':
            $tab = 'settings';
            $res = SslManager::saveDefaultKeyType($uid, $user, (string)$req->post_('default_key_type', ''), $ip);
            break;
    }
    $params = ['tab' => $tab];
    if (!empty($res['ok'])) {
        $params['ok'] = (string)$res['message'];
    } else {
        $params['err'] = (string)$res['message'];
    }
    return Response::redirect('/ssl?' . http_build_query($params));
});

// Redirects overview
$router->get('/redirects', function (Request $req) use ($page, $auth): Response {
    $me = $auth->user();
    if ($me === null) { return Response::redirect('/login'); }
    $rows = Connection::all(
        'SELECT r.id, r.domain_id, r.path, r.target, r.code, d.name AS domain
           FROM domain_redirects r JOIN domains d ON d.id = r.domain_id
          WHERE d.user_id = :u ORDER BY d.name, r.id', ['u' => (int)$me['id']]
    );
    return $page('redirects', ['active' => '/domains', 'title' => 'Redirects', 'rows' => $rows, 'error' => null, 'ok' => null]);
});

// Site Quality Monitoring
$router->get('/site-quality', function (Request $req) use ($page, $auth): Response {
    $me = $auth->user();
    if ($me === null) { return Response::redirect('/login'); }
    $uid = (int)$me['id'];
    $domains = Connection::all('SELECT id, name FROM domains WHERE user_id = :u ORDER BY name', ['u' => $uid]);
    $project = Connection::one(
        'SELECT p.*, d.name AS domain_name FROM site_quality_projects p JOIN domains d ON d.id = p.domain_id
          WHERE p.user_id = :u ORDER BY p.id LIMIT 1', ['u' => $uid]
    );
    $rows = [];
    if ($project !== null) {
        $rows[] = SiteQuality::check((string)$project['domain_name']);
    }
    $qErr = $req->query('err'); $qOk = $req->query('ok');
    return $page('site-quality', [
        'active' => '/metrics-overview', 'title' => 'Site Quality Monitoring',
        'domains' => $domains, 'project' => $project, 'rows' => $rows,
        'error' => $qErr !== null && $qErr !== '' ? (string)$qErr : null,
        'ok' => $qOk !== null && $qOk !== '' ? (string)$qOk : null,
    ]);
});
$router->post('/site-quality', function (Request $req) use ($auth): Response {
    $me = $auth->user();
    if ($me === null) { return Response::redirect('/login'); }
    if (!Csrf::check($req->cookie(Csrf::COOKIE), $req->post_('_csrf'))) { return Response::text('419 invalid CSRF', 419); }
    $uid = (int)$me['id'];
    $domainId = (int)$req->post_('domain_id', '0');
    $d = Connection::one('SELECT id, name FROM domains WHERE id = :i AND user_id = :u', ['i' => $domainId, 'u' => $uid]);
    if ($d === null) { return Response::redirect('/site-quality?err=' . rawurlencode('Select one of your domains.')); }
    $email = trim((string)$req->post_('email', ''));
    if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) { return Response::redirect('/site-quality?err=' . rawurlencode('Enter a valid email address.')); }
    if ($req->post_('agree') === null) { return Response::redirect('/site-quality?err=' . rawurlencode('You must agree to receive notifications.')); }
    Connection::run('INSERT INTO site_quality_projects (user_id, domain_id, email) VALUES (:u, :d, :e)
        ON CONFLICT(user_id, domain_id) DO UPDATE SET email = excluded.email, created_at = datetime(\'now\')',
        ['u' => $uid, 'd' => $domainId, 'e' => $email]);
    Audit::log('sitequality.create', $uid, (string)$me['username'], 'domain', $domainId, $req->ip(), 'ok', ['email' => $email]);
    return Response::redirect('/site-quality?ok=' . rawurlencode('Monitoring project created for ' . $d['name'] . '. Initial check complete.'));
});

// Advanced › Apache Handlers (documented mappings on nginx).
$router->get('/apache-handlers', function (Request $req) use ($page, $auth): Response {
    $me = $auth->user();
    if ($me === null) { return Response::redirect('/login'); }
    $file = FPANEL_ROOT . '/var/apache-handlers.json';
    $custom = is_file($file) ? (json_decode((string)@file_get_contents($file), true) ?: []) : [];
    return $page('apache-handlers', [
        'active' => '/advanced-overview', 'title' => 'Apache Handlers',
        'custom' => is_array($custom) ? $custom : [],
        'error' => $req->query('err') ? (string)$req->query('err') : null,
        'ok' => $req->query('ok') ? (string)$req->query('ok') : null,
    ]);
});
$router->post('/apache-handlers', function (Request $req) use ($auth): Response {
    $me = $auth->user();
    if ($me === null) { return Response::redirect('/login'); }
    if (!Csrf::check($req->cookie(Csrf::COOKIE), $req->post_('_csrf'))) { return Response::text('419 invalid CSRF', 419); }
    if (($me['role'] ?? '') !== 'admin') { return Response::text('403 admins only', 403); }
    $h = trim((string)$req->post_('handler', ''));
    $ext = trim((string)$req->post_('ext', ''));
    if (!preg_match('/^[A-Za-z0-9_-]{1,40}$/', $h)) { return Response::redirect('/apache-handlers?err=' . rawurlencode('Handler name may contain letters, digits, dash and underscore.')); }
    if (!preg_match('/^[.\sA-Za-z0-9_-]{1,200}$/', $ext)) { return Response::redirect('/apache-handlers?err=' . rawurlencode('Extensions may contain letters, digits, dot, dash and spaces.')); }
    $file = FPANEL_ROOT . '/var/apache-handlers.json';
    $custom = is_file($file) ? (json_decode((string)@file_get_contents($file), true) ?: []) : [];
    if (!is_array($custom)) { $custom = []; }
    $custom[$h] = $ext;
    @file_put_contents($file, json_encode($custom, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), LOCK_EX);
    return Response::redirect('/apache-handlers?ok=' . rawurlencode('Handler saved (stored mapping; nginx does not execute CGI handlers).'));
});
$router->post('/apache-handlers/delete', function (Request $req) use ($auth): Response {
    $me = $auth->user();
    if ($me === null) { return Response::redirect('/login'); }
    if (!Csrf::check($req->cookie(Csrf::COOKIE), $req->post_('_csrf'))) { return Response::text('419 invalid CSRF', 419); }
    if (($me['role'] ?? '') !== 'admin') { return Response::text('403 admins only', 403); }
    $file = FPANEL_ROOT . '/var/apache-handlers.json';
    $custom = is_file($file) ? (json_decode((string)@file_get_contents($file), true) ?: []) : [];
    if (is_array($custom)) { unset($custom[(string)$req->post_('handler', '')]); }
    @file_put_contents($file, json_encode($custom, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), LOCK_EX);
    return Response::redirect('/apache-handlers?ok=' . rawurlencode('Handler deleted.'));
});

// Git Deploy Manager (Exclusive)
$gitView = static function (Request $req, ?string $err = null, ?string $ok = null, ?array $old = null) use ($page, $auth): Response {
    $me = $auth->user();
    if ($me === null) { return Response::redirect('/login'); }
    $uid = (int)$me['id'];
    $domains = Connection::all('SELECT id, name FROM domains WHERE user_id = :u ORDER BY name', ['u' => $uid]);
    $rows = GitDeploy::forUser($uid);
    $addOpen = ($req->query('add') ?? '') === '1' || $old !== null;
    return $page('git-deploy', [
        'active' => '/dashboard', 'title' => 'Git Deploy Manager',
        'domains' => $domains, 'rows' => $rows,
        'addOpen' => $addOpen,
        'oldRepo' => $old['repo'] ?? '', 'oldBranch' => $old['branch'] ?? 'main', 'oldDomain' => (int)($old['domain_id'] ?? 0),
        'error' => $err, 'ok' => $ok,
    ]);
};
$router->get('/git-deploy', fn (Request $req) => $gitView($req,
    $req->query('err') !== null && $req->query('err') !== '' ? (string)$req->query('err') : null,
    $req->query('ok') !== null && $req->query('ok') !== '' ? (string)$req->query('ok') : null));

$router->post('/git-deploy', function (Request $req) use ($gitView, $auth): Response {
    $me = $auth->user();
    if ($me === null) { return Response::redirect('/login'); }
    if (!Csrf::check($req->cookie(Csrf::COOKIE), $req->post_('_csrf'))) { return Response::text('419 invalid CSRF', 419); }
    $uid = (int)$me['id']; $u = (string)$me['username'];
    $act = (string)$req->post_('action', 'add');
    $domainId = (int)$req->post_('domain_id', '0');
    if ($act === 'add' || $act === 'deploy') {
        $repo = (string)$req->post_('repo', '');
        $branch = (string)$req->post_('branch', 'main');
        if ($act === 'deploy') {
            $r = GitDeploy::redeploy($uid, $u, $domainId);
            return Response::redirect('/git-deploy?' . ($r['ok'] ? 'ok=' . rawurlencode('Deployment finished.') : 'err=' . rawurlencode((string)$r['error'])));
        }
        $r = GitDeploy::deploy($uid, $u, $domainId, $repo, $branch);
        if ($r['ok']) {
            return Response::redirect('/git-deploy?ok=' . rawurlencode('Repository deployed.'));
        }
        return $gitView($req, (string)$r['error'], null, ['repo' => $repo, 'branch' => $branch, 'domain_id' => $domainId]);
    }
    if ($act === 'enable_ci') {
        $r = GitDeploy::enableCi($uid, $u, $domainId);
        return Response::redirect('/git-deploy?' . ($r['ok'] ? 'ok=' . rawurlencode('CI/CD enabled. Add the webhook URL to your repository.') : 'err=' . rawurlencode((string)$r['error'])));
    }
    if ($act === 'disable_ci') {
        $r = GitDeploy::disableCi($uid, $u, $domainId);
        return Response::redirect('/git-deploy?' . ($r['ok'] ? 'ok=' . rawurlencode('CI/CD disabled.') : 'err=' . rawurlencode((string)$r['error'])));
    }
    if ($act === 'remove') {
        $r = GitDeploy::remove($uid, $u, $domainId);
        return Response::redirect('/git-deploy?' . ($r['ok'] ? 'ok=' . rawurlencode('Deployment removed. Files in the document root remain.') : 'err=' . rawurlencode((string)$r['error'])));
    }
    return Response::redirect('/git-deploy?err=' . rawurlencode('Unknown action.'));
});

// Public webhook endpoint for CI/CD push-to-deploy (token authenticated).
$router->post('/git-deploy/hook/{token}', function (Request $req, array $params): Response {
    [$code, $payload] = GitDeploy::webhook((string)($params['token'] ?? ''), $req->json());
    return Response::json($payload, $code);
});

// Error Pages (cPanel: Advanced > Error Pages)
$errPageView = static function (Request $req, ?string $err = null, ?string $ok = null) use ($page, $auth) {
    $me = $auth->user();
    if ($me === null) { return Response::redirect('/login'); }
    $domains = Connection::all('SELECT id, name, docroot FROM domains WHERE user_id = :u ORDER BY name', ['u' => (int)$me['id']]);
    $want = (string)$req->query('domain', '');
    $domain = null;
    foreach ($domains as $d) { if ($want === '' || $d['name'] === $want) { $domain = $d; break; } }
    $key = (string)$req->query('key', '404');
    if (!isset(ErrorPages::PAGES[$key])) { $key = '404'; }
    return $page('error-pages', [
        'active' => '/advanced-overview', 'title' => 'Error Pages',
        'domains' => $domains, 'domain' => $domain, 'key' => $key,
        'body' => $domain ? (string)ErrorPages::read((string)$me['username'], $domain, $key) : '',
        'error' => $err, 'ok' => $ok,
    ]);
};
$router->get('/error-pages', fn (Request $req) => $errPageView($req,
    $req->query('err') !== null && $req->query('err') !== '' ? (string)$req->query('err') : null,
    $req->query('ok') !== null && $req->query('ok') !== '' ? (string)$req->query('ok') : null));

$router->post('/error-pages', function (Request $req) use ($errPageView, $auth): Response {
    $me = $auth->user();
    if ($me === null) { return Response::redirect('/login'); }
    if (!Csrf::check($req->cookie(Csrf::COOKIE), $req->post_('_csrf'))) { return Response::text('419 invalid CSRF', 419); }
    $d = Connection::one('SELECT id, name, docroot FROM domains WHERE id = :i AND user_id = :u',
        ['i' => (int)$req->post_('domain_id', '0'), 'u' => (int)$me['id']]);
    if ($d === null) { return Response::redirect('/error-pages?err=' . rawurlencode('Domain not found.')); }
    $key = (string)$req->post_('key', '404');
    $r = ErrorPages::save((string)$me['username'], $d, $key, (string)$req->post_('body', ''));
    return Response::redirect('/error-pages?domain=' . rawurlencode((string)$d['name']) . '&key=' . rawurlencode($key) . '&' .
        ($r['ok'] ? 'ok=' . rawurlencode('Error page saved.') : 'err=' . rawurlencode((string)$r['error'])));
});

// Advanced › Track DNS + MIME Types + Indexes + landing
$router->get('/track-dns', function (Request $req) use ($page, $auth): Response {
    $me = $auth->user();
    if ($me === null) { return Response::redirect('/login'); }
    $host = trim((string)$req->query('host', ''));
    $result = $host === '' ? null : Advanced::lookup($host);
    $trace = null;
    if ($host !== '' && (string)$req->query('trace', '') === '1') {
        $okHost = is_array($result) && !empty($result['ok']) ? (string)$result['host'] : '';
        if ($okHost === '') {
            $trace = 'Enter a valid domain to trace.';
        } else {
            $bin = is_executable('/usr/bin/traceroute') ? '/usr/bin/traceroute' : (is_executable('/usr/bin/tracepath') ? '/usr/bin/tracepath' : '');
            if ($bin === '') {
                $trace = 'traceroute is not installed on this server.';
            } else {
                $cmd = $bin === '/usr/bin/traceroute' ? [$bin, '-n', '-q', '1', '-w', '1', '-m', '12', $okHost] : [$bin, '-n', '-m', '12', $okHost];
                $proc = proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
                $out = '';
                if (is_resource($proc)) {
                    $out = (string)stream_get_contents($pipes[1]);
                    $err = (string)stream_get_contents($pipes[2]);
                    fclose($pipes[1]); fclose($pipes[2]); proc_close($proc);
                    $trace = trim($out . ($err !== '' ? "\n" . $err : ''));
                } else {
                    $trace = 'Could not run traceroute.';
                }
            }
        }
    }
    return $page('track-dns', [
        'active' => '/advanced-overview', 'title' => 'Track DNS',
        'host' => $host, 'result' => $result, 'trace' => $trace,
    ]);
});

$router->get('/mime-types', function (Request $req) use ($page, $auth): Response {
    $me = $auth->user();
    if ($me === null) { return Response::redirect('/login'); }
    if (($me['role'] ?? '') !== 'admin') { return Response::text('403 admins only', 403); }
    return $page('mime-types', [
        'active' => '/advanced-overview', 'title' => 'MIME Types',
        'mimes' => Advanced::mimeTypes(),
        'error' => $req->query('err') !== null && $req->query('err') !== '' ? (string)$req->query('err') : null,
        'ok'    => $req->query('ok') !== null && $req->query('ok') !== '' ? (string)$req->query('ok') : null,
    ]);
});
$router->post('/mime-types', function (Request $req) use ($auth): Response {
    $me = $auth->user();
    if ($me === null) { return Response::redirect('/login'); }
    if (!Csrf::check($req->cookie(Csrf::COOKIE), $req->post_('_csrf'))) { return Response::text('419 invalid CSRF', 419); }
    if (($me['role'] ?? '') !== 'admin') { return Response::text('403 admins only', 403); }
    $type = trim((string)$req->post_('type', ''));
    $ext  = trim((string)$req->post_('ext', ''));
    if (!preg_match('#^[A-Za-z0-9.+-]+/[A-Za-z0-9.+-]+$#', $type)) { return Response::redirect('/mime-types?err=' . rawurlencode('MIME type must look like type/subtype.')); }
    if (!preg_match('/^[a-z0-9 ]+$/', strtolower($ext))) { return Response::redirect('/mime-types?err=' . rawurlencode('Extensions may contain letters, digits and spaces only.')); }
    $map  = Advanced::mimeTypes();
    $map[$type] = $ext;
    $r = Advanced::saveMimeTypes($map);
    return Response::redirect('/mime-types?' . ($r['ok'] ? 'ok=' . rawurlencode('MIME type saved.') : 'err=' . rawurlencode((string)$r['error'])));
});
$router->post('/mime-types/delete', function (Request $req) use ($auth): Response {
    $me = $auth->user();
    if ($me === null) { return Response::redirect('/login'); }
    if (!Csrf::check($req->cookie(Csrf::COOKIE), $req->post_('_csrf'))) { return Response::text('419 invalid CSRF', 419); }
    if (($me['role'] ?? '') !== 'admin') { return Response::text('403 admins only', 403); }
    $type = trim((string)$req->post_('type', ''));
    $file = Advanced::MIME_CONF;
    $rows = is_file($file) ? file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] : [];
    $out = []; $removed = false;
    foreach ($rows as $ln) {
        if (trim($ln) === '') { continue; }
        if (str_starts_with(trim($ln), '#')) { $out[] = $ln; continue; }
        $parts = preg_split('/\s+/', trim($ln), 2);
        if (($parts[0] ?? '') === $type) { $removed = true; continue; }
        $out[] = $ln;
    }
    @file_put_contents($file, implode("\n", $out) . "\n", LOCK_EX);
    @chmod($file, 0644);
    return Response::redirect('/mime-types?' . ($removed ? 'ok=' . rawurlencode('MIME type deleted.') : 'err=' . rawurlencode('That MIME type is not user-defined.')));
});

// Advanced › Indexes (folder browser + per-folder index mode).
$indexView = static function (Request $req, ?string $err = null, ?string $ok = null) use ($page, $auth): Response {
    $me = $auth->user();
    if ($me === null) { return Response::redirect('/login'); }
    $u = (string)$me['username']; $uid = (int)$me['id'];
    $home = realpath(FileManager::home($u)) ?: FileManager::home($u);
    $pathIn = (string)$req->query('path', '');
    $abs = FileManager::resolve($u, $pathIn);
    if ($abs === null || !is_dir($abs)) { $abs = $home; }
    $absReal = realpath($abs) ?: $abs;
    if ($absReal !== $home && !str_starts_with($absReal, $home . '/')) { $absReal = $home; }
    $path = trim(substr($absReal, strlen($home)), '/');
    $domains = [];
    foreach (Connection::all('SELECT id, name, docroot FROM domains WHERE user_id = :u ORDER BY name', ['u' => $uid]) as $d) {
        $dr = realpath((string)$d['docroot']) ?: (string)$d['docroot'];
        $domains[] = ['id' => (int)$d['id'], 'name' => (string)$d['name'], 'docroot_rel' => trim(substr($dr, strlen($home)), '/')];
    }
    $typeFor = static function (string $rel) use ($u): array {
        $scope = DirectoryPrivacy::scopeFor($u, $rel);
        if ($scope === null) { return [null, 'inherit']; }
        $row = Connection::one('SELECT index_type FROM dir_indexes WHERE domain_id = :d AND path = :p',
            ['d' => (int)$scope['domain_id'], 'p' => (string)$scope['rel']]);
        return [$scope, (string)($row['index_type'] ?? 'inherit')];
    };
    $entries = [];
    foreach (@scandir($absReal, SCANDIR_SORT_ASCENDING) ?: [] as $name) {
        if ($name === '.' || $name === '..') { continue; }
        $childAbs = $absReal . '/' . $name;
        if (is_link($childAbs) || !is_dir($childAbs)) { continue; }
        $childRel = $path === '' ? $name : $path . '/' . $name;
        [, $it] = $typeFor($childRel);
        $entries[] = ['name' => $name, 'rel' => $childRel, 'type' => $it];
    }
    $edit = null;
    $editRel = trim((string)$req->query('edit', ''), '/');
    if ($editRel !== '' && $err === null) {
        $eAbs = FileManager::resolve($u, $editRel);
        $eAbsReal = $eAbs !== null ? (realpath($eAbs) ?: $eAbs) : '';
        if ($eAbsReal === '' || !is_dir($eAbsReal) || ($eAbsReal !== $home && !str_starts_with($eAbsReal, $home . '/'))) {
            $err = 'The selected folder does not exist.';
        } else {
            $eRel = trim(substr($eAbsReal, strlen($home)), '/');
            [$scope, $it] = $typeFor($eRel);
            $parent = dirname($eRel); if ($parent === '.' || $parent === '\\') { $parent = ''; }
            $edit = ['rel' => $eRel, 'abs' => $eAbsReal, 'scope' => $scope, 'type' => $it, 'parent' => $parent];
        }
    }
    $qErr = $req->query('err'); $qOk = $req->query('ok');
    if ($qErr !== null && $qErr !== '') { $err = (string)$qErr; }
    if ($qOk !== null && $qOk !== '') { $ok = (string)$qOk; }
    return $page('indexes', [
        'active' => '/advanced-overview', 'title' => 'Indexes',
        'path' => $edit !== null ? (string)$edit['parent'] : $path,
        'entries' => $entries, 'edit' => $edit, 'domains' => $domains, 'home' => $home,
        'error' => $err, 'ok' => $ok,
    ]);
};
$router->get('/indexes', fn (Request $req) => $indexView($req));
$router->post('/indexes/save', function (Request $req) use ($auth): Response {
    $me = $auth->user();
    if ($me === null) { return Response::redirect('/login'); }
    if (!Csrf::check($req->cookie(Csrf::COOKIE), $req->post_('_csrf'))) { return Response::text('419 invalid CSRF', 419); }
    $u = (string)$me['username'];
    $rel = trim((string)$req->post_('rel', ''), '/');
    $type = (string)$req->post_('index_type', 'inherit');
    if (!in_array($type, ['inherit', 'none', 'name', 'name_desc'], true)) { $type = 'inherit'; }
    $scope = DirectoryPrivacy::scopeFor($u, $rel);
    $parent = dirname($rel); if ($parent === '.') { $parent = ''; }
    $back = '/indexes?path=' . rawurlencode($parent) . '&edit=' . rawurlencode($rel);
    if ($scope === null) {
        return Response::redirect($back . '&err=' . rawurlencode('This folder is not inside a domain document root.'));
    }
    if ((string)$scope['rel'] === '' && $type !== 'inherit') {
        return Response::redirect($back . '&err=' . rawurlencode('The document root itself follows the domain Directory Indexes feature. Choose a subfolder.'));
    }
    if ((string)$scope['rel'] === '') {
        Connection::run('DELETE FROM dir_indexes WHERE domain_id = :d AND path = :p', ['d' => (int)$scope['domain_id'], 'p' => '']);
    } else {
        Connection::run('INSERT INTO dir_indexes (domain_id, path, index_type) VALUES (:d, :p, :t)
            ON CONFLICT(domain_id, path) DO UPDATE SET index_type = excluded.index_type',
            ['d' => (int)$scope['domain_id'], 'p' => (string)$scope['rel'], 't' => $type]);
    }
    $d = Connection::one('SELECT * FROM domains WHERE id = :i AND user_id = :u', ['i' => (int)$scope['domain_id'], 'u' => (int)$me['id']]);
    if ($d !== null) {
        try { DomainManager::rebuildFor($u, $d); }
        catch (\Throwable $e) { return Response::redirect($back . '&err=' . rawurlencode('Saved, but nginx reload failed: ' . $e->getMessage())); }
    }
    Audit::log('indexes.save', (int)$me['id'], $u, 'domain', (int)$scope['domain_id'], $req->ip(), 'ok', ['path' => $scope['rel'], 'type' => $type]);
    return Response::redirect($back . '&ok=' . rawurlencode('Index settings saved.'));
});
$router->get('/server-info', function (Request $req) use ($page, $auth): Response {
    $me = $auth->user();
    if ($me === null) { return Response::redirect('/login'); }
    $uid = (int)$me['id'];
    $pkg = Connection::one('SELECT p.name FROM users u LEFT JOIN packages p ON p.id = u.package_id WHERE u.id = :i', ['i' => $uid]);
    $version = trim((string)@file_get_contents(FPANEL_ROOT . '/app/public/assets/VERSION') ?: '0');
    $dbVer = '';
    $r = MariaDb::helper(['version']);
    if ($r['ok']) { $dbVer = trim((string)($r['out'] ?? '')); }
    if ($dbVer === '') { $dbVer = trim((string)@shell_exec('mariadb --version 2>/dev/null')); }
    $nginx = trim((string)@shell_exec('nginx -v 2>&1'));
    $os = '';
    foreach (@file('/etc/os-release') ?: [] as $ln) { if (str_starts_with($ln, 'PRETTY_NAME=')) { $os = trim(explode('=', $ln, 2)[1] ?? '', " \n\r\t\""); } }
    $perl = is_executable('/usr/bin/perl') ? trim((string)@shell_exec('/usr/bin/perl -e \'print $^V\' 2>/dev/null')) : '';
    $rows = [
        'Hosting Package' => $pkg !== null && !empty($pkg['name']) ? (string)$pkg['name'] : 'unlimited / default',
        'Server Name' => (string)(gethostname() ?: 'fpanel'),
        'FPanel Version' => '0.1.0-dev (' . $version . ')',
        'Web Server Version' => $nginx !== '' ? preg_replace('/^nginx version:\s*/i', '', $nginx) : 'nginx',
        'Database Version' => $dbVer !== '' ? $dbVer : 'MariaDB',
        'Architecture' => php_uname('m'),
        'Operating System' => $os !== '' ? $os : php_uname('s'),
        'Shared IP Address' => \Fpanel\Service\Stats::publicIp(),
        'Path to Sendmail' => is_executable('/usr/sbin/sendmail') ? '/usr/sbin/sendmail' : 'Not installed (email not active)',
        'Path to Perl' => is_executable('/usr/bin/perl') ? '/usr/bin/perl' : 'Not installed',
        'Perl Version' => $perl !== '' ? $perl : 'Not installed',
        'Kernel Version' => php_uname('r'),
    ];
    return $page('server-info', ['active' => '/dashboard', 'title' => 'Server Information', 'rows' => $rows]);
});

$router->get('/advanced-overview', function (Request $req) use ($page, $auth): Response {
    $me = $auth->user();
    if ($me === null) { return Response::redirect('/login'); }
    return $page('advanced-overview', ['active' => '/advanced-overview', 'title' => 'Advanced']);
});

// Preferences: language + contact information (per user, stored in the users row)
$prefView = static function (Request $req, ?string $err = null, ?string $ok = null) use ($page, $auth) {
    $me = $auth->user();
    if ($me === null) { return Response::redirect('/login'); }
    return $page('preferences', [
        'active' => '/account', 'title' => 'Preferences',
        'lang' => (string)($me['language'] ?? 'en'),
        'contactEmail' => (string)($me['contact_email'] ?? $me['email']),
        'contactNotify' => (string)($me['contact_notify'] ?? '1'),
        'error' => $err, 'ok' => $ok,
    ]);
};
$router->get('/preferences', fn (Request $req) => $prefView(
    $req,
    $req->query('err') !== null && $req->query('err') !== '' ? (string)$req->query('err') : null,
    $req->query('ok') !== null && $req->query('ok') !== '' ? (string)$req->query('ok') : null
));

$router->post('/preferences/language', function (Request $req) use ($auth): Response {
    $me = $auth->user();
    if ($me === null) { return Response::redirect('/login'); }
    if (!Csrf::check($req->cookie(Csrf::COOKIE), $req->post_('_csrf'))) { return Response::text('419 invalid CSRF', 419); }
    $lang = (string)$req->post_('lang', 'en');
    if (!in_array($lang, ['en', 'id'], true)) { $lang = 'en'; }
    Connection::run('UPDATE users SET language = :l WHERE id = :i', ['l' => $lang, 'i' => (int)$me['id']]);
    return Response::redirect('/preferences?ok=' . rawurlencode('Language changed.'));
});

$router->post('/preferences/contact', function (Request $req) use ($auth): Response {
    $me = $auth->user();
    if ($me === null) { return Response::redirect('/login'); }
    if (!Csrf::check($req->cookie(Csrf::COOKIE), $req->post_('_csrf'))) { return Response::text('419 invalid CSRF', 419); }
    $email = trim((string)$req->post_('contact_email', ''));
    if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
        return Response::redirect('/preferences?err=' . rawurlencode('Enter a valid email address.'));
    }
    Connection::run('UPDATE users SET contact_email = :e WHERE id = :i', ['e' => $email, 'i' => (int)$me['id']]);
    return Response::redirect('/preferences?ok=' . rawurlencode('Contact information saved.'));
});

// --- Preferences pages (Account Preferences, Contact, Password, Language) ---
$prefGet = static function (int $userId): array {
    $row = Connection::one('SELECT prefs_json FROM user_preferences WHERE user_id = :u', ['u' => $userId]);
    $x = json_decode((string)($row['prefs_json'] ?? '{}'), true);
    return is_array($x) ? $x : [];
};
$prefPut = static function (int $userId, array $prefs): void {
    Connection::run('INSERT INTO user_preferences (user_id, prefs_json, updated_at) VALUES (:u, :p, datetime(\'now\'))
        ON CONFLICT(user_id) DO UPDATE SET prefs_json = excluded.prefs_json, updated_at = excluded.updated_at',
        ['u' => $userId, 'p' => json_encode($prefs)]);
};
$prefLangs = ['en' => 'English', 'id' => 'Bahasa Indonesia'];
$router->get('/preferences-overview', function (Request $req) use ($page, $auth): Response {
    $me = $auth->user();
    if ($me === null) { return Response::redirect('/login'); }
    return $page('preferences-overview', ['active' => '/preferences-overview', 'title' => 'Preferences']);
});
$prefAccountView = function (Request $req, ?string $err = null, ?string $ok = null) use ($page, $auth, $prefGet, $prefLangs): Response {
    $me = $auth->user();
    if ($me === null) { return Response::redirect('/login'); }
    $qErr = $req->query('err'); $qOk = $req->query('ok');
    if ($qErr !== null && $qErr !== '') { $err = (string)$qErr; }
    if ($qOk !== null && $qOk !== '') { $ok = (string)$qOk; }
    return $page('account-preferences', [
        'active' => '/preferences-overview', 'title' => 'Account Preferences',
        'prefs' => $prefGet((int)$me['id']), 'langs' => $prefLangs,
        'error' => $err, 'ok' => $ok,
    ]);
};
$router->get('/account-preferences', fn (Request $req) => $prefAccountView($req));
$router->post('/account-preferences/contact', function (Request $req) use ($auth, $prefGet, $prefPut): Response {
    $me = $auth->user();
    if ($me === null) { return Response::redirect('/login'); }
    if (!Csrf::check($req->cookie(Csrf::COOKIE), $req->post_('_csrf'))) { return Response::text('419 invalid CSRF', 419); }
    $uid = (int)$me['id'];
    $email = trim((string)$req->post_('email', ''));
    $secondary = trim((string)$req->post_('secondary', ''));
    if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) { return Response::redirect('/account-preferences?err=' . rawurlencode('Enter a valid primary email address.')); }
    if ($secondary !== '' && filter_var($secondary, FILTER_VALIDATE_EMAIL) === false) { return Response::redirect('/account-preferences?err=' . rawurlencode('Enter a valid secondary email address.')); }
    if (strtolower($email) !== strtolower((string)$me['email'])) {
        $cur = Connection::one('SELECT password_hash FROM users WHERE id = :i', ['i' => $uid]);
        if ($cur === null || !PasswordHasher::verify((string)$req->post_('password', ''), (string)$cur['password_hash'])) {
            return Response::redirect('/account-preferences?err=' . rawurlencode('The account password is required to change your primary email.'));
        }
        $taken = (int)Connection::value('SELECT COUNT(*) FROM users WHERE lower(email) = lower(:e) AND id <> :i', ['e' => $email, 'i' => $uid]);
        if ($taken > 0) { return Response::redirect('/account-preferences?err=' . rawurlencode('That email address is already used by another account.')); }
        Connection::run('UPDATE users SET email = :e, updated_at = datetime(\'now\') WHERE id = :i', ['e' => $email, 'i' => $uid]);
    }
    $prefs = $prefGet($uid);
    $prefs['secondary_email'] = $secondary;
    $prefPut($uid, $prefs);
    return Response::redirect('/account-preferences?ok=' . rawurlencode('Contact information saved.'));
});
$router->post('/account-preferences/notifications', function (Request $req) use ($auth, $prefGet, $prefPut): Response {
    $me = $auth->user();
    if ($me === null) { return Response::redirect('/login'); }
    if (!Csrf::check($req->cookie(Csrf::COOKIE), $req->post_('_csrf'))) { return Response::text('419 invalid CSRF', 419); }
    $uid = (int)$me['id'];
    $prefs = $prefGet($uid);
    $n = (array)($prefs['notifications'] ?? []);
    if ($req->post_('only_system') !== null) {
        $n['system_notifications'] = in_array((string)$req->post_('system_notifications', 'top-right'), ['top-right','top-left','bottom-right','bottom-left'], true)
            ? (string)$req->post_('system_notifications', 'top-right') : 'top-right';
    } else {
        foreach (['email_change','disk_quota','ssl_expiry','pass_change','external_link','two_factor'] as $k) {
            $posted = $req->post_('notify');
            $n[$k] = is_array($posted) && isset($posted[$k]);
        }
    }
    $as = (string)$req->post_('autossl', (string)($n['autossl'] ?? 'default'));
    if (in_array($as, ['default','failures','off'], true)) { $n['autossl'] = $as; }
    $prefs['notifications'] = $n;
    $prefPut($uid, $prefs);
    return Response::redirect('/account-preferences?ok=' . rawurlencode('Preferences saved.'));
});
$router->post('/account-preferences/language', function (Request $req) use ($auth): Response {
    $me = $auth->user();
    if ($me === null) { return Response::redirect('/login'); }
    if (!Csrf::check($req->cookie(Csrf::COOKIE), $req->post_('_csrf'))) { return Response::text('419 invalid CSRF', 419); }
    $lang = (string)$req->post_('lang', 'en');
    if (!in_array($lang, ['en', 'id'], true)) { $lang = 'en'; }
    Connection::run('UPDATE users SET language = :l, updated_at = datetime(\'now\') WHERE id = :i', ['l' => $lang, 'i' => (int)$me['id']]);
    return Response::redirect('/account-preferences?ok=' . rawurlencode('Language changed.'));
});
$router->post('/account-preferences/push', function (Request $req) use ($auth, $prefGet, $prefPut): Response {
    $me = $auth->user();
    if ($me === null) { return Response::redirect('/login'); }
    if (!Csrf::check($req->cookie(Csrf::COOKIE), $req->post_('_csrf'))) { return Response::text('419 invalid CSRF', 419); }
    $uid = (int)$me['id'];
    $token = trim((string)$req->post_('push_token', ''));
    if (strlen($token) > 255) { return Response::redirect('/account-preferences?err=' . rawurlencode('Access token is too long.')); }
    $prefs = $prefGet($uid);
    $prefs['push_token'] = $token;
    $prefPut($uid, $prefs);
    return Response::redirect('/account-preferences?ok=' . rawurlencode('Push notification settings saved.'));
});
$router->get('/contact-information', function (Request $req) use ($page, $auth, $prefGet): Response {
    $me = $auth->user();
    if ($me === null) { return Response::redirect('/login'); }
    return $page('contact-information', [
        'active' => '/preferences-overview', 'title' => 'Contact Information',
        'prefs' => $prefGet((int)$me['id']),
        'error' => $req->query('err') ? (string)$req->query('err') : null,
        'ok' => $req->query('ok') ? (string)$req->query('ok') : null,
    ]);
});
$router->post('/contact-information/save', function (Request $req) use ($auth, $prefGet, $prefPut): Response {
    $me = $auth->user();
    if ($me === null) { return Response::redirect('/login'); }
    if (!Csrf::check($req->cookie(Csrf::COOKIE), $req->post_('_csrf'))) { return Response::text('419 invalid CSRF', 419); }
    $uid = (int)$me['id'];
    $email = trim((string)$req->post_('email', ''));
    $secondary = trim((string)$req->post_('secondary', ''));
    if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) { return Response::redirect('/contact-information?err=' . rawurlencode('Enter a valid email address.')); }
    if ($secondary !== '' && filter_var($secondary, FILTER_VALIDATE_EMAIL) === false) { return Response::redirect('/contact-information?err=' . rawurlencode('Enter a valid secondary email address.')); }
    if (strtolower($email) !== strtolower((string)$me['email'])) {
        $cur = Connection::one('SELECT password_hash FROM users WHERE id = :i', ['i' => $uid]);
        if ($cur === null || !PasswordHasher::verify((string)$req->post_('password', ''), (string)$cur['password_hash'])) {
            return Response::redirect('/contact-information?err=' . rawurlencode('The account password is required to change the contact email.'));
        }
        $taken = (int)Connection::value('SELECT COUNT(*) FROM users WHERE lower(email) = lower(:e) AND id <> :i', ['e' => $email, 'i' => $uid]);
        if ($taken > 0) { return Response::redirect('/contact-information?err=' . rawurlencode('That email address is already used by another account.')); }
        Connection::run('UPDATE users SET email = :e, updated_at = datetime(\'now\') WHERE id = :i', ['e' => $email, 'i' => $uid]);
    }
    $prefs = $prefGet($uid);
    $prefs['secondary_email'] = $secondary;
    $prefs['push_token'] = trim((string)$req->post_('push_token', ''));
    $n = [];
    $posted = $req->post_('notify');
    foreach (['email_change','disk_quota','ssl_expiry','pass_change','external_link','two_factor'] as $k) {
        $n[$k] = is_array($posted) && isset($posted[$k]);
    }
    $n['autossl'] = in_array((string)$req->post_('autossl', 'default'), ['default','failures','off'], true) ? (string)$req->post_('autossl', 'default') : 'default';
    $prefs['notifications'] = $n;
    $prefPut($uid, $prefs);
    return Response::redirect('/contact-information?ok=' . rawurlencode('Contact information saved.'));
});
$router->get('/password-security', function (Request $req) use ($page, $auth): Response {
    $me = $auth->user();
    if ($me === null) { return Response::redirect('/login'); }
    return $page('password-security', [
        'active' => '/preferences-overview', 'title' => 'Password & Security',
        'error' => $req->query('err') ? (string)$req->query('err') : null,
        'ok' => $req->query('ok') ? (string)$req->query('ok') : null,
    ]);
});
$router->post('/password-security/save', function (Request $req) use ($auth): Response {
    $me = $auth->user();
    if ($me === null) { return Response::redirect('/login'); }
    if (!Csrf::check($req->cookie(Csrf::COOKIE), $req->post_('_csrf'))) { return Response::text('419 invalid CSRF', 419); }
    $uid = (int)$me['id'];
    $back = '/password-security';
    $b = trim((string)$req->post_('back', ''));
    if ($b === '/account-preferences') { $back = $b; }
    $cur = Connection::one('SELECT password_hash FROM users WHERE id = :i', ['i' => $uid]);
    if ($cur === null || !PasswordHasher::verify((string)$req->post_('old', ''), (string)$cur['password_hash'])) {
        return Response::redirect($back . '?err=' . rawurlencode('The current password is wrong.'));
    }
    $new = (string)$req->post_('new', '');
    $new2 = (string)$req->post_('new2', '');
    if ($new !== $new2) { return Response::redirect($back . '?err=' . rawurlencode('The two new passwords do not match.')); }
    if (($v = Validator::password($new)) !== null) { return Response::redirect($back . '?err=' . rawurlencode((string)$v)); }
    Connection::run('UPDATE users SET password_hash = :h, updated_at = datetime(\'now\') WHERE id = :i',
        ['h' => PasswordHasher::hash($new), 'i' => $uid]);
    Audit::log('user.password', $uid, (string)$me['username'], 'user', $uid, $req->ip(), 'ok', []);
    return Response::redirect($back . '?ok=' . rawurlencode('Password changed successfully.'));
});
$router->get('/change-language', function (Request $req) use ($page, $auth, $prefLangs): Response {
    $me = $auth->user();
    if ($me === null) { return Response::redirect('/login'); }
    return $page('change-language', [
        'active' => '/preferences-overview', 'title' => 'Change Language', 'langs' => $prefLangs,
        'error' => $req->query('err') ? (string)$req->query('err') : null,
        'ok' => $req->query('ok') ? (string)$req->query('ok') : null,
    ]);
});
$router->post('/change-language', function (Request $req) use ($auth): Response {
    $me = $auth->user();
    if ($me === null) { return Response::redirect('/login'); }
    if (!Csrf::check($req->cookie(Csrf::COOKIE), $req->post_('_csrf'))) { return Response::text('419 invalid CSRF', 419); }
    $lang = (string)$req->post_('lang', 'en');
    if (!in_array($lang, ['en', 'id'], true)) { $lang = 'en'; }
    Connection::run('UPDATE users SET language = :l, updated_at = datetime(\'now\') WHERE id = :i', ['l' => $lang, 'i' => (int)$me['id']]);
    return Response::redirect('/change-language?ok=' . rawurlencode('Language changed.'));
});

// Metrics: Visitors / Errors / Raw Access (cPanel Metrics group)
$router->get('/metrics', function (Request $req) use ($page, $auth): Response {
    $me = $auth->user();
    if ($me === null) { return Response::redirect('/login'); }
    $domains = Connection::all('SELECT name FROM domains WHERE user_id = :u ORDER BY name', ['u' => (int)$me['id']]);
    $want  = (string)$req->query('domain', '');
    $domain = null;
    foreach ($domains as $d) {
        if ($want === '' || $d['name'] === $want) { $domain = $d; break; }
    }
    $view = (string)$req->query('view', 'visitors');
    if (!in_array($view, ['visitors', 'errors', 'raw'], true)) { $view = 'visitors'; }
    $data = ['ok' => false, 'error' => 'No domain selected.'];
    if ($domain !== null) {
        $data = $view === 'visitors'
            ? DomainLogs::visitors((string)$domain['name'])
            : DomainLogs::tail((string)$domain['name'], $view === 'errors' ? 'error' : 'access', 200);
    }
    return $page('metrics', [
        'active' => '/dashboard', 'title' => 'Metrics',
        'domains' => $domains, 'domain' => $domain, 'view' => $view, 'data' => $data,
    ]);
});

$apiTokensView = static function (Request $req, ?string $err = null, ?string $ok = null, ?string $newToken = null) use ($page, $auth): Response {
    $me = $auth->user();
    if ($me === null) { return Response::redirect('/login'); }
    $uid = (int)$me['id'];
    $rows = ApiToken::listing($uid);
    $qErr = $req->query('err'); $qOk = $req->query('ok');
    if ($qErr !== null && $qErr !== '') { $err = (string)$qErr; }
    if ($qOk !== null && $qOk !== '') { $ok = (string)$qOk; }
    $manage = null;
    $mid = (int)$req->query('manage', '0');
    if ($mid > 0) {
        foreach ($rows as $r) { if ((int)$r['id'] === $mid) { $manage = $r; break; } }
    }
    return $page('api-tokens', [
        'active' => '/security-overview', 'title' => 'Manage API Tokens',
        'rows' => $rows, 'newToken' => $newToken,
        'createOpen' => $req->query('create') !== null, 'manage' => $manage,
        'error' => $err, 'ok' => $ok,
    ]);
};
$router->get('/api-tokens', fn (Request $req) => $apiTokensView($req));
$router->post('/api-tokens/create', function (Request $req) use ($apiTokensView, $auth): Response {
    $me = $auth->user();
    if ($me === null) { return Response::redirect('/login'); }
    if (!Csrf::check($req->cookie(Csrf::COOKIE), $req->post_('_csrf'))) { return Response::text('419 invalid CSRF', 419); }
    $days = (int)$req->post_('expires_days', '0');
    $r = ApiToken::create((int)$me['id'], (string)$me['username'], (string)$req->post_('name', ''), $days);
    if (!$r['ok']) {
        return $apiTokensView($req, (string)$r['error']);
    }
    return $apiTokensView($req, null, 'Token created. Copy it now.', (string)$r['token']);
});
$router->post('/api-tokens/revoke', function (Request $req) use ($auth): Response {
    $me = $auth->user();
    if ($me === null) { return Response::redirect('/login'); }
    if (!Csrf::check($req->cookie(Csrf::COOKIE), $req->post_('_csrf'))) { return Response::text('419 invalid CSRF', 419); }
    $ids = $req->post_('ids'); $ids = is_array($ids) ? $ids : [];
    $n = 0;
    foreach ($ids as $id) {
        $r = ApiToken::revoke((int)$me['id'], (int)$id);
        if ($r['ok']) { $n++; }
    }
    if ($n === 0) { return Response::redirect('/api-tokens?err=' . rawurlencode('Select at least one token.')); }
    return Response::redirect('/api-tokens?ok=' . rawurlencode($n . ' token(s) revoked.'));
});
$router->post('/api-tokens/delete', function (Request $req) use ($auth): Response {
    $me = $auth->user();
    if ($me === null) { return Response::redirect('/login'); }
    if (!Csrf::check($req->cookie(Csrf::COOKIE), $req->post_('_csrf'))) { return Response::text('419 invalid CSRF', 419); }
    $r = ApiToken::revoke((int)$me['id'], (int)$req->post_('id', '0'));
    return Response::redirect('/api-tokens?' . ($r['ok'] ? 'ok=' . rawurlencode('Token revoked.') : 'err=' . rawurlencode((string)$r['error'])));
});

// --- Hotlink Protection (per-domain settings) --------------------------------
$hotlinkView = static function (Request $req, ?string $err = null, ?string $ok = null) use ($page, $auth): Response {
    $me = $auth->user();
    if ($me === null) { return Response::redirect('/login'); }
    $uid = (int)$me['id'];
    $domains = Connection::all('SELECT d.id, d.name, COALESCE(f.hotlink,0) AS hotlink FROM domains d LEFT JOIN domain_features f ON f.domain_id=d.id WHERE d.user_id=:u ORDER BY d.name', ['u' => $uid]);
    $cur = null;
    $want = (int)$req->query('domain', '0');
    foreach ($domains as $d) { if ($want === 0 || (int)$d['id'] === $want) { $cur = $d; break; } }
    $qErr = $req->query('err'); $qOk = $req->query('ok');
    if ($qErr !== null && $qErr !== '') { $err = (string)$qErr; }
    if ($qOk !== null && $qOk !== '') { $ok = (string)$qOk; }
    return $page('hotlink', [
        'active' => '/security-overview', 'title' => 'Hotlink Protection',
        'domains' => $domains, 'current' => $cur,
        'cfg' => $cur ? Hotlink::forDomain((int)$cur['id']) : [],
        'enabled' => $cur ? ((int)$cur['hotlink'] === 1) : false,
        'error' => $err, 'ok' => $ok,
    ]);
};
$router->get('/hotlink', fn (Request $req) => $hotlinkView($req));
$hotlinkToggle = static function (Request $req, bool $enable) use ($auth): Response {
    $me = $auth->user();
    if ($me === null) { return Response::redirect('/login'); }
    if (!Csrf::check($req->cookie(Csrf::COOKIE), $req->post_('_csrf'))) { return Response::text('419 invalid CSRF', 419); }
    $domainId = (int)$req->post_('domain_id', '0');
    $d = Connection::one('SELECT * FROM domains WHERE id = :i AND user_id = :u', ['i' => $domainId, 'u' => (int)$me['id']]);
    if ($d === null) { return Response::redirect('/hotlink?err=' . rawurlencode('Domain not found.')); }
    $f = DomainManager::features($domainId);
    $f['hotlink'] = $enable ? '1' : '';
    foreach (['force_https','csp','hotlink','xmlrpc_block','autoindex','page_cache','modsec'] as $k) { $f[$k] = !empty($f[$k]) ? '1' : ''; }
    $r = DomainManager::saveFeatures((int)$me['id'], $domainId, $f);
    Audit::log('hotlink.toggle', (int)$me['id'], (string)$me['username'], 'domain', $domainId, $req->ip(), $r['ok'] ? 'ok' : 'error', ['on' => $enable]);
    return Response::redirect('/hotlink?domain=' . $domainId . '&' . ($r['ok'] ? 'ok=' . rawurlencode('Hotlink protection ' . ($enable ? 'enabled' : 'disabled') . '.') : 'err=' . rawurlencode((string)$r['error'])));
};
$router->post('/hotlink/toggle', function (Request $req) use ($hotlinkToggle): Response {
    return $hotlinkToggle($req, (string)$req->post_('enabled', '0') === '1');
});
$router->post('/hotlink/save', function (Request $req) use ($auth): Response {
    $me = $auth->user();
    if ($me === null) { return Response::redirect('/login'); }
    if (!Csrf::check($req->cookie(Csrf::COOKIE), $req->post_('_csrf'))) { return Response::text('419 invalid CSRF', 419); }
    $domainId = (int)$req->post_('domain_id', '0');
    $r = Hotlink::save((int)$me['id'], $domainId, (string)$req->post_('urls', ''),
        (string)$req->post_('extensions', ''), $req->post_('allow_direct') !== null, (string)$req->post_('redirect_url', ''));
    if ($r['ok']) {
        $f = DomainManager::features($domainId);
        $f['hotlink'] = '1';
        foreach (['force_https','csp','hotlink','xmlrpc_block','autoindex','page_cache','modsec'] as $k) { $f[$k] = !empty($f[$k]) ? '1' : ''; }
        DomainManager::saveFeatures((int)$me['id'], $domainId, $f);
    }
    return Response::redirect('/hotlink?domain=' . $domainId . '&' . ($r['ok'] ? 'ok=' . rawurlencode('Hotlink protection settings saved.') : 'err=' . rawurlencode((string)$r['error'])));
});

// Dynamic DNS (public, token-authenticated): GET/POST /api/dyndns?token=&host=&ip=
$router->get('/api/dyndns', function (Request $req): Response {
    $token = (string)$req->query('token', '');
    if ($token === '') {
        $auth = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
        if (stripos($auth, 'Bearer ') === 0) { $token = trim(substr($auth, 7)); }
    }
    $who = ApiToken::verify($token);
    if ($who === null) {
        return Response::json(['ok' => false, 'error' => 'invalid token'], 401);
    }
    $host = (string)$req->query('host', '');
    $ip   = (string)$req->query('ip', '');
    if ($ip === '') { $ip = (string)($req->ip() ?? ''); }
    $r = Dns::setHostIp($host, $ip);
    return $r['ok'] ? Response::json(['ok' => true, 'host' => $r['host'], 'ip' => $r['ip']]) : Response::json(['ok' => false, 'error' => $r['error']], 400);
});

// Zone Editor (cPanel: Domains > Zone Editor) — authoritative NSD records.
$router->get('/zone-editor', function (Request $req) use ($page, $auth): Response {
    $me = $auth->user();
    if ($me === null) { return Response::redirect('/login'); }
    if (($me['role'] ?? '') !== 'admin') { return Response::text('403 admins only', 403); }
    $zones = Dns::zones();
    $want  = (int)$req->query('zone', 0);
    $zone  = null;
    foreach ($zones as $z) {
        if ($want === 0 || (int)$z['id'] === $want) { $zone = $z; break; }
    }
    return $page('zone-editor', [
        'active' => '/domains', 'title' => 'Zone Editor',
        'zones' => $zones, 'zone' => $zone,
        'records' => $zone ? Dns::records((int)$zone['id']) : [],
        'available' => Dns::available(),
        'error' => $req->query('err') !== null && $req->query('err') !== '' ? (string)$req->query('err') : null,
        'ok'    => $req->query('ok') !== null && $req->query('ok') !== '' ? (string)$req->query('ok') : null,
    ]);
});

$router->post('/zone-editor/record', function (Request $req) use ($auth): Response {
    $me = $auth->user();
    if ($me === null) { return Response::redirect('/login'); }
    if (!Csrf::check($req->cookie(Csrf::COOKIE), $req->post_('_csrf'))) { return Response::text('419 invalid CSRF', 419); }
    if (($me['role'] ?? '') !== 'admin') { return Response::text('403 admins only', 403); }
    $zid = (int)$req->post_('zone_id', '0');
    $prio = $req->post_('priority', '');
    $r = Dns::addRecord($zid, (string)$req->post_('name', ''), (string)$req->post_('type', 'A'),
        (string)$req->post_('content', ''), (int)$req->post_('ttl', '300'),
        $prio === '' ? null : (int)$prio);
    return Response::redirect('/zone-editor?zone=' . $zid . '&' . ($r['ok'] ? 'ok=' . rawurlencode('Record added.') : 'err=' . rawurlencode((string)$r['error'])));
});

$router->post('/zone-editor/delete', function (Request $req) use ($auth): Response {
    $me = $auth->user();
    if ($me === null) { return Response::redirect('/login'); }
    if (!Csrf::check($req->cookie(Csrf::COOKIE), $req->post_('_csrf'))) { return Response::text('419 invalid CSRF', 419); }
    if (($me['role'] ?? '') !== 'admin') { return Response::text('403 admins only', 403); }
    $zid = (int)$req->post_('zone_id', '0');
    $r = Dns::deleteRecord($zid, (int)$req->post_('record_id', '0'));
    return Response::redirect('/zone-editor?zone=' . $zid . '&' . ($r['ok'] ? 'ok=' . rawurlencode('Record deleted.') : 'err=' . rawurlencode((string)$r['error'])));
});

// FTP Accounts (pure-ftpd virtual users)
$ftpView = static function (Request $req) use ($page, $auth): Response {
    $me = $auth->user();
    if ($me === null) {
        return Response::redirect('/login');
    }
    $uid = (int)$me['id'];
    $quota = Connection::value(
        'SELECT COALESCE(p.max_disk_mb, 0) FROM users u LEFT JOIN packages p ON p.id = u.package_id WHERE u.id = :i',
        ['i' => $uid]
    );
    return $page('ftp-accounts', [
        'active'    => '/files',
        'title'     => 'FTP Accounts',
        'rows'      => Ftp::listing($uid),
        'domains'   => Connection::all('SELECT id, name, docroot FROM domains WHERE user_id = :u ORDER BY name', ['u' => $uid]),
        'available' => Ftp::available(),
        'tls'       => Ftp::tlsEnabled(),
        'home'      => FileManager::home((string)$me['username']),
        'publicIp'  => \Fpanel\Service\Stats::publicIp(),
        'quotaMb'   => (int)$quota,
        'config'    => $req->query('config') !== null ? (string)$req->query('config') : null,
        'error'     => $req->query('err') !== null && $req->query('err') !== '' ? (string)$req->query('err') : null,
        'ok'        => $req->query('ok') !== null && $req->query('ok') !== '' ? (string)$req->query('ok') : null,
    ]);
};
$router->get('/ftp-accounts', fn (Request $req) => $ftpView($req));

$router->post('/ftp-accounts', function (Request $req) use ($auth): Response {
    $me = $auth->user();
    if ($me === null) { return Response::redirect('/login'); }
    if (!Csrf::check($req->cookie(Csrf::COOKIE), $req->post_('_csrf'))) { return Response::text('419 invalid CSRF', 419); }
    $uid = (int)$me['id'];
    $domainId = (int)$req->post_('domain_id', '0');
    $sub = strtolower(trim((string)$req->post_('user', '')));
    $d = Connection::one('SELECT id, name FROM domains WHERE id = :i AND user_id = :u', ['i' => $domainId, 'u' => $uid]);
    if ($d === null) {
        return Response::redirect('/ftp-accounts?err=' . rawurlencode('Select one of your domains.'));
    }
    $login = $sub . '@' . strtolower((string)$d['name']);
    $quota = $req->post_('quota_mode', 'unlimited') === 'limited' ? (int)$req->post_('quota', '0') : 0;
    $r = Ftp::create($uid, (string)$me['username'], $login,
        (string)$req->post_('pass', ''), (string)$req->post_('pass2', ''),
        $domainId, (string)$req->post_('dir', ''), $quota);
    return Response::redirect('/ftp-accounts?' . ($r['ok']
        ? 'ok=' . rawurlencode('FTP account created: ' . $login)
        : 'err=' . rawurlencode((string)$r['error'])));
});

$router->post('/ftp-accounts/pass', function (Request $req) use ($auth): Response {
    $me = $auth->user();
    if ($me === null) { return Response::redirect('/login'); }
    if (!Csrf::check($req->cookie(Csrf::COOKIE), $req->post_('_csrf'))) { return Response::text('419 invalid CSRF', 419); }
    $r = Ftp::setPassword((int)$me['id'], (int)$req->post_('id', '0'), (string)$req->post_('pass', ''), (string)$req->post_('pass2', ''));
    return Response::redirect('/ftp-accounts?' . ($r['ok'] ? 'ok=' . rawurlencode('Password changed.') : 'err=' . rawurlencode((string)$r['error'])));
});

$router->post('/ftp-accounts/quota', function (Request $req) use ($auth): Response {
    $me = $auth->user();
    if ($me === null) { return Response::redirect('/login'); }
    if (!Csrf::check($req->cookie(Csrf::COOKIE), $req->post_('_csrf'))) { return Response::text('419 invalid CSRF', 419); }
    $r = Ftp::setQuota((int)$me['id'], (int)$req->post_('id', '0'), (int)$req->post_('quota', '0'));
    return Response::redirect('/ftp-accounts?' . ($r['ok'] ? 'ok=' . rawurlencode('Quota updated.') : 'err=' . rawurlencode((string)$r['error'])));
});

$router->post('/ftp-accounts/delete', function (Request $req) use ($auth): Response {
    $me = $auth->user();
    if ($me === null) { return Response::redirect('/login'); }
    if (!Csrf::check($req->cookie(Csrf::COOKIE), $req->post_('_csrf'))) { return Response::text('419 invalid CSRF', 419); }
    $r = Ftp::delete((int)$me['id'], (int)$req->post_('id', '0'));
    return Response::redirect('/ftp-accounts?' . ($r['ok'] ? 'ok=' . rawurlencode('FTP account deleted.') : 'err=' . rawurlencode((string)$r['error'])));
});

$router->get('/ftp-accounts/config', function (Request $req) use ($auth): Response {
    $me = $auth->user();
    if ($me === null) { return Response::redirect('/login'); }
    $uid = (int)$me['id'];
    $username = (string)$me['username'];
    $loginIn = (string)$req->query('login', 'primary');
    $format = (string)$req->query('format', 'txt');
    $login = $username;
    $path = realpath(FileManager::home($username)) ?: FileManager::home($username);
    if ($loginIn !== 'primary') {
        $row = Connection::one('SELECT * FROM ftp_accounts WHERE id = :i AND user_id = :u', ['i' => (int)$loginIn, 'u' => $uid]);
        if ($row === null) { return Response::text('FTP account not found.', 404); }
        $login = (string)$row['name'];
        $path = (string)$row['home'];
    }
    $host = \Fpanel\Service\Stats::publicIp();
    $tls = Ftp::tlsEnabled();
    if ($format === 'cyberduck') {
        $body = '<?xml version="1.0" encoding="UTF-8"?>' . "\n"
            . '<!DOCTYPE plist PUBLIC "-//Apple//DTD PLIST 1.0//EN" "http://www.apple.com/DTDs/PropertyList-1.0.dtd">' . "\n"
            . '<plist version="1.0"><dict>' . "\n"
            . '  <key>Protocol</key><string>ftp</string>' . "\n"
            . '  <key>Hostname</key><string>' . htmlspecialchars($host, ENT_XML1) . '</string>' . "\n"
            . '  <key>Port</key><integer>21</integer>' . "\n"
            . '  <key>Username</key><string>' . htmlspecialchars($login, ENT_XML1) . '</string>' . "\n"
            . '  <key>Path</key><string>' . htmlspecialchars($path, ENT_XML1) . '</string>' . "\n"
            . '  <key>FTP</key><dict><key>Use TLS</key>' . ($tls ? '<true/>' : '<false/>') . '</dict>' . "\n"
            . '  <key>Nickname</key><string>FPanel ' . htmlspecialchars($login, ENT_XML1) . '</string>' . "\n"
            . '</dict></plist>' . "\n";
        $filename = preg_replace('/[^A-Za-z0-9_.@-]+/', '_', $login) . '.cyberduckprofile';
        $mime = 'application/xml; charset=utf-8';
    } elseif ($format === 'coreftp') {
        $body = "; FPanel CoreFTP connection profile\n"
            . "host={$host}\nport=21\nuser={$login}\npass=\n"
            . "protocol=" . ($tls ? 'ftps' : 'ftp') . "\nauth=explicit\npassive=yes\ninitialdir={$path}\n";
        $filename = preg_replace('/[^A-Za-z0-9_.@-]+/', '_', $login) . '.ftp';
        $mime = 'text/plain; charset=utf-8';
    } else {
        $body = "FPanel FTP connection\n"
            . "FTP Username: {$login}\nFTP server: {$host}\nFTP & explicit FTPS port: 21\n"
            . "Directory: {$path}\nProtocol: " . ($tls ? 'FTP / explicit FTPS' : 'FTP') . "\n";
        $filename = preg_replace('/[^A-Za-z0-9_.@-]+/', '_', $login) . '.txt';
        $mime = 'text/plain; charset=utf-8';
    }
    return Response::text($body, 200)
        ->withHeader('Content-Type', $mime)
        ->withHeader('Content-Disposition', 'attachment; filename="' . $filename . '"')
        ->withHeader('Cache-Control', 'private, no-store');
});

// Backup Wizard (cPanel: Files > Backup Wizard) — Back Up / Restore flow.
$bwDbList = static function (int $uid): array {
    $row = Connection::one('SELECT username FROM users WHERE id = :i', ['i' => $uid]);
    if ($row === null) { return []; }
    $list = MariaDb::listing((string)$row['username']);
    return (array)($list['databases'] ?? []);
};
$router->get('/backup-wizard', function (Request $req) use ($page, $auth, $bwDbList): Response {
    $me = $auth->user();
    if ($me === null) { return Response::redirect('/login'); }
    if (($me['role'] ?? '') !== 'admin') { return Response::text('403 admins only', 403); }
    $step = (int)$req->query('step', '1');
    $action = (string)$req->query('action', 'backup') === 'restore' ? 'restore' : 'backup';
    return $page('backup-wizard', [
        'active' => '/files', 'title' => 'Backup Wizard',
        'step' => $step, 'action' => $action, 'kind' => '',
        'dbs' => $bwDbList((int)$me['id']), 'result' => null,
        'error' => $req->query('err') ? (string)$req->query('err') : null,
        'ok' => $req->query('ok') ? (string)$req->query('ok') : null,
    ]);
});

$router->post('/backup-wizard', function (Request $req) use ($page, $auth, $bwDbList): Response {
    $me = $auth->user();
    if ($me === null) { return Response::redirect('/login'); }
    if (!Csrf::check($req->cookie(Csrf::COOKIE), $req->post_('_csrf'))) { return Response::text('419 invalid CSRF', 419); }
    if (($me['role'] ?? '') !== 'admin') { return Response::text('403 admins only', 403); }
    $uid = (int)$me['id'];
    $username = (string)$me['username'];
    $step = (int)$req->post_('step', '3');
    $action = (string)$req->post_('action', 'backup') === 'restore' ? 'restore' : 'backup';
    $kind = (string)$req->post_('kind', 'home');
    $result = ['ok' => false, 'message' => 'Unknown operation.', 'download' => null];
    if ($action === 'backup') {
        if ($kind === 'full') {
            $r = Backup::create(Backup::KEEP);
            if ($r['ok']) {
                Audit::log('backup.wizard', $uid, $username, 'backup', 'full', $req->ip(), 'ok', []);
                $name = (string)($r['name'] ?? '');
                $result = ['ok' => true, 'message' => 'Full backup created: ' . $name,
                           'download' => '/backups/download?name=' . rawurlencode($name)];
            } else {
                $result['message'] = (string)$r['error'];
            }
        } elseif ($kind === 'home') {
            $r = PartialBackup::homeBackup($username);
            if ($r['ok']) {
                $result = ['ok' => true, 'message' => 'Home directory backup ready: ' . $r['name'],
                           'download' => '/backup-wizard/download?kind=home&name=' . rawurlencode((string)$r['name'])];
            } else {
                $result['message'] = (string)$r['error'];
            }
        } elseif ($kind === 'db') {
            $r = PartialBackup::dbBackup($username, (int)$req->post_('db', '0'));
            if ($r['ok']) {
                $result = ['ok' => true, 'message' => 'Database backup ready: ' . $r['name'],
                           'download' => '/backup-wizard/download?kind=db&name=' . rawurlencode((string)$r['name'])];
            } else {
                $result['message'] = (string)$r['error'];
            }
        }
    } else {
        if ($kind === 'home') {
            $r = PartialBackup::homeRestore($username, is_array($_FILES['archive'] ?? null) ? $_FILES['archive'] : []);
            $result = $r['ok']
                ? ['ok' => true, 'message' => 'Home directory backup restored (' . (int)($r['restored'] ?? 0) . ' file(s)).', 'download' => null]
                : ['ok' => false, 'message' => (string)$r['error'], 'download' => null];
        } elseif ($kind === 'db') {
            $r = PartialBackup::dbRestore($username, (int)$req->post_('db', '0'), is_array($_FILES['sqlfile'] ?? null) ? $_FILES['sqlfile'] : []);
            $result = $r['ok']
                ? ['ok' => true, 'message' => 'Database backup restored.', 'download' => null]
                : ['ok' => false, 'message' => (string)$r['error'], 'download' => null];
        }
    }
    return $page('backup-wizard', [
        'active' => '/files', 'title' => 'Backup Wizard',
        'step' => 3, 'action' => $action, 'kind' => $kind,
        'dbs' => $bwDbList($uid), 'result' => $result,
        'error' => null, 'ok' => null,
    ]);
});

$router->get('/backup-wizard/download', function (Request $req) use ($auth): Response {
    $me = $auth->user();
    if ($me === null) { return Response::redirect('/login'); }
    if (($me['role'] ?? '') !== 'admin') { return Response::text('403 admins only', 403); }
    $kind = (string)$req->query('kind', 'home') === 'db' ? 'db' : 'home';
    $name = basename((string)$req->query('name', ''));
    if (!preg_match('/^(home|db)-[A-Za-z0-9_.-]+\.tar\.gz$|^(home|db)-[A-Za-z0-9_.-]+\.sql\.gz$/', $name)) {
        return Response::text('Invalid backup name.', 400);
    }
    $path = PartialBackup::dirFor((string)$me['username']) . '/' . $name;
    if (!is_file($path)) { return Response::text('Backup not found.', 404); }
    $mime = str_ends_with($name, '.tar.gz') ? 'application/gzip' : 'application/gzip';
    return Response::download($path, $name, $mime);
});

$dirPrivView = static function (Request $req, ?string $err = null, ?string $ok = null) use ($page, $auth): Response {
    $me = $auth->user();
    if ($me === null) {
        return Response::redirect('/login');
    }
    $u = (string)$me['username'];
    $home = FileManager::home($u);
    $homeReal = realpath($home) ?: $home;
    $pathIn = (string)$req->query('path', '');
    $abs = FileManager::resolve($u, $pathIn);
    if ($abs === null || !is_dir($abs)) {
        $abs = $home;
    }
    $absReal = realpath($abs) ?: $abs;
    if ($absReal !== $homeReal && !str_starts_with($absReal, $homeReal . '/')) {
        $absReal = $homeReal;
    }
    $path = trim(substr($absReal, strlen($homeReal)), '/');

    $entries = [];
    $items = @scandir($absReal, SCANDIR_SORT_ASCENDING) ?: [];
    foreach ($items as $name) {
        if ($name === '.' || $name === '..') {
            continue;
        }
        $childAbs = $absReal . '/' . $name;
        if (is_link($childAbs) || !is_dir($childAbs)) {
            continue;
        }
        $childRel = $path === '' ? $name : $path . '/' . $name;
        $scope = DirectoryPrivacy::scopeFor($u, $childRel);
        $private = false;
        if ($scope !== null) {
            $private = DirectoryPrivacy::isProtected((int)$scope['domain_id'], (string)$scope['rel']);
        }
        $entries[] = ['name' => $name, 'rel' => $childRel, 'private' => $private, 'scope' => $scope];
    }

    $edit = null;
    $editRel = trim((string)$req->query('edit', ''), '/');
    if ($editRel !== '' && $err === null) {
        $eAbs = FileManager::resolve($u, $editRel);
        $eAbsReal = $eAbs !== null ? (realpath($eAbs) ?: $eAbs) : '';
        if ($eAbsReal === '' || !is_dir($eAbsReal)
            || ($eAbsReal !== $homeReal && !str_starts_with($eAbsReal, $homeReal . '/'))) {
            $err = 'The selected folder does not exist.';
        } else {
            $eRel = trim(substr($eAbsReal, strlen($homeReal)), '/');
            $scope = DirectoryPrivacy::scopeFor($u, $eRel);
            $protected = false;
            $label = '';
            $users = [];
            if ($scope !== null) {
                $did = (int)$scope['domain_id'];
                $srel = (string)$scope['rel'];
                $users = DirectoryPrivacy::usersFor($did, $srel);
                $direct = $users !== [];
                $protected = $direct || DirectoryPrivacy::isProtected($did, $srel);
                $label = DirectoryPrivacy::labelFor($did, $srel);
            }
            $parent = dirname($eRel);
            if ($parent === '.' || $parent === '\\') {
                $parent = '';
            }
            $edit = [
                'rel' => $eRel, 'abs' => $eAbsReal, 'scope' => $scope,
                'protected' => $protected, 'label' => $label, 'users' => $users, 'parent' => $parent,
            ];
        }
    }

    $qErr = trim((string)$req->query('err', ''));
    $qOk  = trim((string)$req->query('ok', ''));
    if ($qErr !== '') { $err = $qErr; }
    if ($qOk !== '')  { $ok = $qOk; }

    return $page('directory-privacy', [
        'active'  => '/files',
        'title'   => 'Directory Privacy',
        'path'    => $path,
        'entries' => $entries,
        'edit'    => $edit,
        'home'    => $homeReal,
        'error'   => $err,
        'ok'      => $ok,
    ]);
};

$router->get('/directory-privacy', fn (Request $req) => $dirPrivView($req));

$router->post('/directory-privacy', function (Request $req) use ($dirPrivView, $auth): Response {
    $me = $auth->user();
    if ($me === null) {
        return Response::redirect('/login');
    }
    if (!Csrf::check($req->cookie(Csrf::COOKIE), $req->post_('_csrf'))) {
        return Response::text('419 invalid CSRF', 419);
    }
    $u = (string)$me['username'];
    $uid = (int)$me['id'];

    // Legacy form (domain_id + path relative to docroot) kept for compatibility.
    if ($req->post_('domain_id') !== null && $req->post_('rel') === null) {
        $r = DirectoryPrivacy::protect($uid, $u, (int)$req->post_('domain_id', '0'),
            (string)$req->post_('path', ''), (string)$req->post_('user', ''), (string)$req->post_('pass', ''),
            (string)$req->post_('label', ''));
        return Response::redirect('/directory-privacy?' . ($r['ok']
            ? 'ok=' . rawurlencode('Folder protected.')
            : 'err=' . rawurlencode((string)$r['error'])));
    }

    $rel = trim((string)$req->post_('rel', ''), '/');
    $scope = DirectoryPrivacy::scopeFor($u, $rel);
    $parent = dirname($rel);
    if ($parent === '.' || $parent === '\\') {
        $parent = '';
    }
    $back = '/directory-privacy?path=' . rawurlencode($parent);
    if ($scope === null) {
        return Response::redirect($back . '&err=' . rawurlencode('This folder is not inside a domain document root.'));
    }
    $domainId = (int)$scope['domain_id'];
    $srel = (string)$scope['rel'];
    $label = trim((string)$req->post_('label', ''));
    $protect = $req->post_('protect') !== null;
    if (!$protect) {
        $r = DirectoryPrivacy::unprotect($uid, $domainId, $srel);
        if (!$r['ok'] && DirectoryPrivacy::isProtected($domainId, $srel)) {
            $r = ['ok' => false, 'error' => 'This folder is protected by a parent folder. Edit the parent folder to remove protection.'];
        }
    } else {
        $user = trim((string)$req->post_('user', ''));
        $pass = (string)$req->post_('pass', '');
        $existing = DirectoryPrivacy::usersFor($domainId, $srel);
        if ($user === '' && $pass === '') {
            if ($existing !== []) {
                $r = DirectoryPrivacy::setLabel($uid, $domainId, $srel, $label);
            } else {
                $r = ['ok' => false, 'error' => 'Enter a username and password to protect this folder.'];
            }
        } else {
            if ($user === '') {
                $user = (string)($existing[0]['user'] ?? 'visitor');
            }
            $r = DirectoryPrivacy::protect($uid, $u, $domainId, $srel, $user, $pass, $label);
        }
    }
    if ($r['ok']) {
        Audit::log('files.privacy', $uid, $u, 'domain', $domainId, $req->ip(), 'ok', ['path' => $srel, 'protect' => $protect ? 1 : 0]);
        return Response::redirect($back . '&ok=' . rawurlencode($protect ? 'Directory protection saved.' : 'Directory protection removed.'));
    }
    return Response::redirect($back . '&edit=' . rawurlencode($rel) . '&err=' . rawurlencode((string)$r['error']));
});

$router->post('/directory-privacy/remove', function (Request $req) use ($auth): Response {
    $me = $auth->user();
    if ($me === null) {
        return Response::redirect('/login');
    }
    if (!Csrf::check($req->cookie(Csrf::COOKIE), $req->post_('_csrf'))) {
        return Response::text('419 invalid CSRF', 419);
    }
    $r = DirectoryPrivacy::unprotect((int)$me['id'], (int)$req->post_('domain_id', '0'), (string)$req->post_('path', ''));
    return Response::redirect('/directory-privacy?' . ($r['ok']
        ? 'ok=' . rawurlencode('Protection removed.')
        : 'err=' . rawurlencode((string)$r['error'])));
});

$diskView = static function (Request $req) use ($page, $auth): Response {
    $me = $auth->user();
    if ($me === null) {
        return Response::redirect('/login');
    }
    $u = (string)$me['username'];
    $sort = (string)$req->query('sort', 'name') === 'usage' ? 'usage' : 'name';
    $quota = Connection::value(
        'SELECT COALESCE(p.max_disk_mb, 0) FROM users u LEFT JOIN packages p ON p.id = u.package_id WHERE u.id = :i',
        ['i' => (int)$me['id']]
    );
    return $page('disk-usage', [
        'active'  => '/files',
        'title'   => 'Disk Usage',
        'usage'   => DiskUsage::breakdown($u),
        'sort'    => $sort,
        'quotaMb' => (int)$quota,
        'domains' => Connection::all(
            'SELECT name, docroot FROM domains WHERE user_id = :u ORDER BY name',
            ['u' => (int)$me['id']]
        ),
    ]);
};
$router->get('/disk-usage', fn (Request $req) => $diskView($req));

$router->get('/disk-usage/children', function (Request $req) use ($auth): Response {
    $me = $auth->user();
    if ($me === null) {
        return Response::json(['ok' => false, 'error' => 'Login required', 'items' => []], 401);
    }
    $r = DiskUsage::children((string)$me['username'], (string)$req->query('path', ''));
    return Response::json($r, $r['ok'] ? 200 : 404);
});

$fileAction = function (string $route, callable $fn) use ($auth, $fileView, $router): void {
    $router->post($route, function (Request $req) use ($auth, $fileView, $fn): Response {
        $me = $auth->user();
        if ($me === null) {
            return Response::redirect('/login');
        }
        if (!Csrf::check($req->cookie(Csrf::COOKIE), $req->post_('_csrf'))) {
            return Response::text('419 invalid CSRF', 419);
        }
        $r = $fn($me, $req, $req->ip());
        return $fileView($req, $r['error'], $r['ok'] ? ($r['msg'] ?? null) : null);
    });
};

// copy/move:
//   path    = SOURCE folder (same as all other actions, from the main form)
//   name    = name of the item being moved
//   to      = DESTINATION folder ('' = source folder)
//   newname = new name when moved (optional)
$fileAction('/files/copy', function (array $me, Request $req): array {
    $from = (string)$req->post_('path', '');
    $to   = (string)$req->post_('to', '');
    $r = FileManager::copy((string)$me['username'], $from, (string)$req->post_('name', ''),
        $to, (string)$req->post_('newname', ''));
    Audit::log('files.copy', (int)$me['id'], (string)$me['username'], 'file',
        (string)$req->post_('name', ''), $req->ip(), $r['ok'] ? 'ok' : 'error', ['to' => $to]);
    return ['ok' => $r['ok'], 'error' => $r['error'],
            'msg' => $r['ok'] ? ('Copied to ' . ($to === '' ? 'this folder' : $to) . '.') : null];
});

$fileAction('/files/move', function (array $me, Request $req): array {
    $from = (string)$req->post_('path', '');
    $to   = (string)$req->post_('to', '');
    $r = FileManager::move((string)$me['username'], $from, (string)$req->post_('name', ''),
        $to, (string)$req->post_('newname', ''));
    Audit::log('files.move', (int)$me['id'], (string)$me['username'], 'file',
        (string)$req->post_('name', ''), $req->ip(), $r['ok'] ? 'ok' : 'error', ['to' => $to]);
    return ['ok' => $r['ok'], 'error' => $r['error'],
            'msg' => $r['ok'] ? ('Moved to ' . ($to === '' ? 'this folder' : $to) . '.') : null];
});

$fileAction('/files/zip', function (array $me, Request $req): array {
    $r = FileManager::zip((string)$me['username'], (string)$req->post_('path', ''), (string)$req->post_('name', ''));
    Audit::log('files.zip', (int)$me['id'], (string)$me['username'], 'file',
        (string)$req->post_('name', ''), $req->ip(), $r['ok'] ? 'ok' : 'error', []);
    return ['ok' => $r['ok'], 'error' => $r['error'], 'msg' => $r['ok'] ? ('Archive ' . $r['zip'] . ' created.') : null];
});

$fileAction('/files/unzip', function (array $me, Request $req): array {
    $r = FileManager::unzip((string)$me['username'], (string)$req->post_('path', ''),
        (string)$req->post_('name', ''), (string)$req->post_('to', ''));
    Audit::log('files.unzip', (int)$me['id'], (string)$me['username'], 'file',
        (string)$req->post_('name', ''), $req->ip(), $r['ok'] ? 'ok' : 'error', ['files' => $r['files'] ?? 0]);
    return ['ok' => $r['ok'], 'error' => $r['error'], 'msg' => $r['ok'] ? ($r['files'] . ' item(s) extracted to ' . $r['dest'] . '.') : null];
});

$fileAction('/files/chmod', function (array $me, Request $req): array {
    // The form sends "644" or "0644" as TEXT. It must be read as
    // octal (base 8): (int)'644' = decimal 644, while permission 644
    // octal = decimal 420. A wrong parse would reject actually valid modes.
    $raw = trim((string)$req->post_('mode', ''));
    if (!preg_match('/^0?[0-7]{3,4}$/', $raw)) {
        return ['ok' => false, 'error' => 'Mode must be octal 000-777.', 'msg' => null];
    }
    $mode = (int)octdec($raw);
    $r = FileManager::chmod((string)$me['username'], (string)$req->post_('path', ''),
        (string)$req->post_('name', ''), $mode);
    Audit::log('files.chmod', (int)$me['id'], (string)$me['username'], 'file',
        (string)$req->post_('name', ''), $req->ip(), $r['ok'] ? 'ok' : 'error', ['mode' => $r['mode'] ?? null]);
    return ['ok' => $r['ok'], 'error' => $r['error'], 'msg' => $r['ok'] ? ('Permissions changed to ' . $r['mode'] . '.') : null];
});

// Download via GET: $fileAction cannot be used because it is POST + CSRF.
// CSRF does not apply here because there are no side effects (read only).
$router->get('/files/download', function (Request $req) use ($auth): Response {
    $me = $auth->user();
    if ($me === null) {
        return Response::redirect('/login');
    }
    $d = FileManager::download((string)$me['username'],
        (string)$req->query('path', ''), (string)$req->query('name', ''));
    if ($d === null) {
        return Response::text('File not found or not downloadable.', 404);
    }
    return Response::download($d['path'], $d['name']);
});

// Read-only source view (cPanel's "View"), including PHP source.
$router->get('/files/view', function (Request $req) use ($auth): Response {
    $me = $auth->user();
    if ($me === null) {
        return Response::redirect('/login');
    }
    $u    = (string)$me['username'];
    $path = (string)$req->query('path', '');
    $name = (string)$req->query('name', '');
    $r    = FileManager::readText($u, $path, $name, 2097152);
    if (!$r['ok']) {
        return Response::html(
            '<!doctype html><meta charset="utf-8"><title>View</title>'
            . '<body style="font:14px/1.6 system-ui;padding:24px;background:#f7f9fb">'
            . '<p style="max-width:640px;padding:14px 16px;border:1px solid #f3c6c6;background:#fdf2f2;color:#a02525;border-radius:4px">'
            . htmlspecialchars((string)$r['error'], ENT_QUOTES) . '</p>'
            . '<p><a href="/files?path=' . rawurlencode($path) . '">Back to File Manager</a></p></body>',
            400
        );
    }
    $esc  = htmlspecialchars((string)$r['body'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $head = htmlspecialchars((string)$r['name'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    return Response::html(
        '<!doctype html><html><head><meta charset="utf-8"><title>' . $head . '</title>'
        . '<style>body{margin:0;background:#f7f9fb;font:13px/1.6 ui-monospace,Menlo,monospace;color:#24303b}'
        . 'header{display:flex;gap:12px;align-items:center;padding:9px 14px;background:#fff;border-bottom:1px solid #d9e1e8;'
        . 'font-family:system-ui,sans-serif;font-size:13px;font-weight:700}'
        . 'header a{color:#0b6fb8;font-weight:600;text-decoration:none}'
        . 'pre{margin:0;padding:16px 18px;white-space:pre-wrap;word-break:break-word}</style></head><body>'
        . '<header><span>' . $head . '</span>'
        . '<a style="margin-left:auto" href="/files?path=' . rawurlencode($path) . '">Close</a></header>'
        . '<pre>' . $esc . '</pre></body></html>'
    );
});

$fileAction('/files/mkdir', function (array $me, Request $req): array {
    $r = FileManager::mkdir((string)$me['username'], (string)$req->post_('path', ''), (string)$req->post_('name', ''));
    Audit::log('files.mkdir', (int)$me['id'], (string)$me['username'], 'dir',
        (string)$req->post_('name', ''), $req->ip(), $r['ok'] ? 'ok' : 'error', ['path' => $req->post_('path')]);
    return ['ok' => $r['ok'], 'error' => $r['error'], 'msg' => 'Folder created.'];
});

$fileAction('/files/newfile', function (array $me, Request $req): array {
    $r = FileManager::newFile((string)$me['username'], (string)$req->post_('path', ''), (string)$req->post_('name', ''));
    Audit::log('files.newfile', (int)$me['id'], (string)$me['username'], 'file',
        (string)$req->post_('name', ''), $req->ip(), $r['ok'] ? 'ok' : 'error', []);
    return ['ok' => $r['ok'], 'error' => $r['error'], 'msg' => 'File created.'];
});

$fileAction('/files/rename', function (array $me, Request $req): array {
    $r = FileManager::rename((string)$me['username'], (string)$req->post_('path', ''),
        (string)$req->post_('from', ''), (string)$req->post_('to', ''));
    Audit::log('files.rename', (int)$me['id'], (string)$me['username'], 'file',
        (string)$req->post_('from', ''), $req->ip(), $r['ok'] ? 'ok' : 'error', ['to' => $req->post_('to')]);
    return ['ok' => $r['ok'], 'error' => $r['error'], 'msg' => 'Name changed.'];
});

$fileAction('/files/save', function (array $me, Request $req): array {
    $r = FileManager::writeText((string)$me['username'], (string)$req->post_('path', ''),
        (string)$req->post_('name', ''), (string)$req->post_('body', ''));
    Audit::log('files.save', (int)$me['id'], (string)$me['username'], 'file',
        (string)$req->post_('name', ''), $req->ip(), $r['ok'] ? 'ok' : 'error', []);
    return ['ok' => $r['ok'], 'error' => $r['error'], 'msg' => 'File saved.'];
});

$fileAction('/files/delete', function (array $me, Request $req): array {
    $names = $req->post_('names');
    $names = is_array($names) ? array_map('strval', $names) : [(string)$req->post_('name', '')];
    $r = FileManager::trashDelete((string)$me['username'], (string)$req->post_('path', ''), $names);
    Audit::log('files.delete', (int)$me['id'], (string)$me['username'], 'file', null, $req->ip(),
        $r['ok'] ? 'ok' : 'error', ['count' => count($names), 'trash' => true]);
    return ['ok' => $r['ok'], 'error' => $r['error'], 'msg' => ($r['deleted'] ?? 0) . ' item(s) moved to Trash.'];
});

$fileAction('/files/trash/restore', function (array $me, Request $req): array {
    $ids = $req->post_('ids');
    $ids = is_array($ids) ? array_map('strval', $ids) : [(string)$req->post_('id', '')];
    $ids = array_values(array_filter($ids, static fn (string $v): bool => $v !== ''));
    $r = FileManager::trashRestore((string)$me['username'], $ids);
    Audit::log('files.restore', (int)$me['id'], (string)$me['username'], 'file', null, $req->ip(),
        $r['ok'] ? 'ok' : 'error', ['count' => count($ids)]);
    return ['ok' => $r['ok'], 'error' => $r['error'], 'msg' => ($r['restored'] ?? 0) . ' item(s) restored.'];
});

$fileAction('/files/trash/delete', function (array $me, Request $req): array {
    $ids = $req->post_('ids');
    $ids = is_array($ids) ? array_map('strval', $ids) : [(string)$req->post_('id', '')];
    $ids = array_values(array_filter($ids, static fn (string $v): bool => $v !== ''));
    $r = FileManager::trashPurge((string)$me['username'], $ids);
    Audit::log('files.trash.delete', (int)$me['id'], (string)$me['username'], 'file', null, $req->ip(),
        $r['ok'] ? 'ok' : 'error', ['count' => count($ids)]);
    return ['ok' => $r['ok'], 'error' => $r['error'], 'msg' => ($r['purged'] ?? 0) . ' item(s) permanently deleted.'];
});

$fileAction('/files/trash/empty', function (array $me, Request $req): array {
    $r = FileManager::emptyTrash((string)$me['username']);
    Audit::log('files.trash.empty', (int)$me['id'], (string)$me['username'], 'file', null, $req->ip(),
        $r['ok'] ? 'ok' : 'error', ['count' => $r['purged'] ?? 0]);
    return ['ok' => $r['ok'], 'error' => $r['error'], 'msg' => ($r['purged'] ?? 0) . ' item(s) permanently deleted from Trash.'];
});

$fileAction('/files/upload', function (array $me, Request $req): array {
    $u    = (string)$me['username'];
    $rel  = (string)$req->post_('path', '');
    $base = FileManager::resolve($u, $rel);
    $okN  = 0;
    $errs = [];
    $f    = $_FILES['files'] ?? null;
    if (is_array($f) && isset($f['name'])) {
        $n = is_array($f['name']) ? count($f['name']) : 1;
        for ($i = 0; $i < $n; $i++) {
            $name = is_array($f['name']) ? (string)$f['name'][$i] : (string)$f['name'];
            $tmp  = is_array($f['tmp_name']) ? (string)$f['tmp_name'][$i] : (string)$f['tmp_name'];
            $e    = is_array($f['error']) ? (int)$f['error'][$i] : (int)$f['error'];
            $sz   = is_array($f['size']) ? (int)$f['size'][$i] : (int)$f['size'];

            if ($e === UPLOAD_ERR_INI_SIZE || $e === UPLOAD_ERR_FORM_SIZE) {
                $errs[] = $name . ' (too large)';
                continue;
            }
            if ($e !== UPLOAD_ERR_OK) {
                $errs[] = $name . ' (upload failed)';
                continue;
            }
            if ($sz > FileManager::MAX_UPLOAD) {
                $errs[] = $name . ' (maks 64 MB)';
                continue;
            }
            $safe = FileManager::validName(basename($name));
            if ($safe === null) {
                $errs[] = $name . ' (invalid name)';
                continue;
            }
            if ($base === null || !is_dir($base)) {
                $errs[] = $safe . ' (destination folder does not exist)';
                continue;
            }
            $dest = $base . '/' . $safe;
            if (is_uploaded_file($tmp) && @move_uploaded_file($tmp, $dest)) {
                @chown($dest, 'www-data');
                @chmod($dest, 0644);
                $okN++;
            } else {
                $errs[] = $safe . ' (failed to save)';
            }
        }
    }
    Audit::log('files.upload', (int)$me['id'], (string)$me['username'], 'file', null, $req->ip(),
        $okN > 0 ? 'ok' : 'error', ['count' => $okN, 'path' => $rel]);
    $msg = $okN > 0 ? $okN . ' file(s) uploaded.' : null;
    if ($errs !== []) {
        $msg = ($msg ? $msg . ' ' : '') . 'Skipped: ' . implode('; ', array_slice($errs, 0, 3));
    }
    return [
        'ok'    => $okN > 0 || $errs === [],
        'error' => ($okN === 0 && $errs !== []) ? 'No files were uploaded.' : null,
        'msg'   => $msg,
    ];
});

// --- Software: real PHP & Node ---
$router->get('/software', function (Request $req) use ($page, $auth): Response {
    $rows = [];
    foreach (Panel::installedPhp() as $v) {
        $rows[] = ['PHP-FPM ' . $v, 'installed', $v === PHP_VERSION ? 'active (FPM default)' : 'available'];
    }
    $rows[] = ['Node.js', 'not yet', 'Node 22 / 24 — planned for a future release'];
    $rows[] = ['WP-CLI', trim((string)(shell_exec('wp --version --allow-root 2>/dev/null') ?: 'not yet')), 'app manager'];
    return $page('section', [
        'active' => '/software', 'title' => 'Software & Runtime',
        'lead' => 'Choose the runtime version per domain. Changes use a separate PHP-FPM pool.',
        'icon' => 'package', 'panel' => 'runtimes',
        'cols' => ['Runtime', 'Status', 'Keterangan'],
        'rows' => $rows, 'empty' => 'No runtimes yet.',
    ]);
});

// --- Security: real SSL (no certificate yet) ---
// Security page data is shared by the GET and the POST actions so the
// recovery codes (which exist only once) are not lost between renders.
$securityView = static function (array $me, array $extra = []) use ($auth): array {
    $u     = (string)$me['username'];
    $certs = Connection::all(
        'SELECT d.name AS domain, c.provider, c.status, c.expires_at FROM ssl_certs c
           JOIN domains d ON d.id = c.domain_id WHERE d.user_id = :u ORDER BY c.expires_at',
        ['u' => (int)$me['id']]
    );
    $secret = Totp::pendingSecret($u);
    return $extra + [
        'active'       => '/security',
        'title'        => 'Security',
        'lead'         => 'SSL certificates and two-factor authentication for your account.',
        'icon'         => 'shield',
        'certs'        => $certs,
        'totpEnabled'  => Totp::isEnabled($u),
        'totpSecret'   => $secret,
        'recovery'     => [],
        'recoveryLeft' => Totp::recoveryLeft($u),
        'totpNotice'   => Totp::securityNotice(),
        'devices'      => RememberDevice::listing((int)$me['id']),
        'currentDevice'=> RememberDevice::deviceId(
            (string)($_COOKIE[RememberDevice::COOKIE] ?? '')
        ),
        'error'        => null,
        'ok'           => null,
    ];
};

$router->get('/security', function (Request $req) use ($page, $auth, $securityView): Response {
    $me = $auth->user();
    if ($me === null) {
        return Response::redirect('/login');
    }
    $err = trim((string)$req->query('err', ''));
    $ok  = trim((string)$req->query('ok', ''));
    return $page('security', $securityView($me, [
        'error' => $err === '' ? null : $err,
        'ok'    => $ok === '' ? null : $ok,
    ]));
});

$router->get('/two-factor', function (Request $req) use ($page, $auth): Response {
    $me = $auth->user();
    if ($me === null) { return Response::redirect('/login'); }
    $u = (string)$me['username'];
    return $page('two-factor', [
        'active' => '/security-overview', 'title' => 'Two-Factor Authentication',
        'totpEnabled' => Totp::isEnabled($u),
        'recoveryLeft' => Totp::recoveryLeft($u),
        'error' => $req->query('err') ? (string)$req->query('err') : null,
        'ok' => $req->query('ok') ? (string)$req->query('ok') : null,
    ]);
});

// The QR is rendered on the server via the qrencode binary: the TOTP secret never leaves the server.
$router->get('/security/2fa/qr.svg', function (Request $req) use ($auth): Response {
    $me = $auth->user();
    if ($me === null) {
        return Response::text('401', 401);
    }
    $secret = Totp::pendingSecret((string)$me['username']);
    if ($secret === null || $secret === '') {
        return Response::text('404', 404);
    }
    $svg = Totp::qrSvg(Totp::provisioningUri($secret, (string)$me['username']));
    if ($svg === null) {
        return Response::text('The QR code cannot be rendered on this server', 500);
    }
    return Response::html($svg)->withHeader('Content-Type', 'image/svg+xml; charset=utf-8')
        ->withHeader('Cache-Control', 'no-store, private')
        ->withHeader('X-Content-Type-Options', 'nosniff');
});

/**
 * 2FA actions. When an action produces recovery codes, the page is rendered
 * directly so the codes are visible once and then gone (the DB stores hashes only).
 */
$totpAction = static function (string $route, callable $fn, string $audit)
    use ($auth, $page, $router, $securityView): void {
    $router->post($route, static function (Request $req) use ($auth, $page, $fn, $audit, $securityView): Response {
        $me = $auth->user();
        if ($me === null) {
            return Response::redirect('/login');
        }
        if (!Csrf::check($req->cookie(Csrf::COOKIE), $req->post_('_csrf'))) {
            return Response::text('419 invalid CSRF', 419);
        }
        $r = $fn((string)$me['username'], $req);
        Audit::log($audit, (int)$me['id'], (string)$me['username'], 'user',
            (int)$me['id'], $req->ip(), $r['ok'] ? 'ok' : 'error', []);
        if (!$r['ok']) {
            return Response::redirect('/security?err=' . rawurlencode((string)$r['error']));
        }
        $recovery = (array)($r['recovery'] ?? []);
        if ($recovery !== []) {
            return $page('security', $securityView($me, [
                'recovery' => $recovery,
                'ok'       => (string)$r['message'],
            ]));
        }
        return Response::redirect('/security?ok=' . rawurlencode((string)$r['message']));
    });
};

/**
 * "Remember this device" actions: revoke one device or all of them.
 * All devices are also revoked when the password or 2FA changes.
 */
$deviceAction = static function (string $route, callable $fn, string $audit)
    use ($auth, $page, $router, $securityView): void {
    $router->post($route, static function (Request $req) use ($auth, $page, $fn, $audit, $securityView): Response {
        $me = $auth->user();
        if ($me === null) {
            return Response::redirect('/login');
        }
        if (!Csrf::check($req->cookie(Csrf::COOKIE), $req->post_('_csrf'))) {
            return Response::text('419 invalid CSRF', 419);
        }
        $r = $fn($me, $req);
        Audit::log($audit, (int)$me['id'], (string)$me['username'], 'user',
            (int)$me['id'], $req->ip(), $r['ok'] ? 'ok' : 'error', []);
        if (!$r['ok']) {
            return Response::redirect('/security?err=' . rawurlencode((string)$r['error']));
        }
        // If the action produces show-once data (e.g. a login link), the page is
        // rendered directly. Otherwise that data would be lost after the redirect.
        $once = $r['once'] ?? null;
        if (is_array($once)) {
            return $page('security', $securityView($me, $once + [
                'ok' => (string)$r['message'],
            ]));
        }
        return Response::redirect('/security?ok=' . rawurlencode((string)$r['message']));
    });
};

$deviceAction('/security/devices/revoke', static function (array $me, Request $req): array {
    $id  = (int)$req->post_('id', '0');
    $own = RememberDevice::listing((int)$me['id']);
    // The ID is checked against this user's own list, so it is not possible to
    // revoke someone else's device just by guessing a number.
    if ($id < 1 || !in_array($id, array_column($own, 'id'), true)) {
        return ['ok' => false, 'error' => 'Device not found.'];
    }
    RememberDevice::revoke($id);
    return ['ok' => true, 'error' => null, 'message' => 'Device revoked.'];
}, 'device.revoke');

$deviceAction('/security/devices/revoke-all', static function (array $me, Request $req): array {
    $n = RememberDevice::revokeAll((int)$me['id']);
    return ['ok' => true, 'error' => null,
        'message' => $n . ' devices revoked from all devices.'];
}, 'device.revoke_all');

// Issue a one-time login link through the UI, then display the link.
// Any user may create a link for their own account, so there is no need to
// restrict it to admin: the issuance uses $me, not a username from the
// request, so a link cannot be created for someone else's account.
$deviceAction('/security/login-link', static function (array $me, Request $req): array {
    $r = LoginLink::issue((string)$me['username'], (string)$req->ip());
    if (empty($r['ok'])) {
        return ['ok' => false, 'error' => (string)$r['error']];
    }
    // The link is shown once, only in this response. It is not stored in the
    // HTML of other pages and not carried in the redirect query string, so it
    // does not leak through history or access logs. The DB stores only its hash.
    return ['ok' => true, 'error' => null,
        'message' => 'Link created. Valid for ' . LoginLink::TTL_MIN
            . ' minutes and expires after use.',
        'once'    => ['loginLink' => (string)$r['token'],
                      'loginLinkPath' => '/login/link/' . (string)$r['token']]];
}, 'login_link.issue');

$totpAction('/security/2fa/setup', static function (string $u, Request $req): array {
    $r = Totp::startSetup($u);
    if (!$r['ok']) {
        return $r + ['message' => null];
    }
    // The secret never goes through the query string: it is stored in the DB and read back.
    return ['ok' => true, 'error' => null, 'recovery' => [],
        'message' => 'Scan the QR code, then enter the code from your app to enable it.'];
}, 'totp.setup');

$totpAction('/security/2fa/activate', static function (string $u, Request $req): array {
    $r = Totp::activate($u, (string)$req->post_('code', ''));
    return $r + ['message' => $r['ok']
        ? '2FA is active. Save the recovery codes below.'
        : null];
}, 'totp.activate');

$totpAction('/security/2fa/recovery', static function (string $u, Request $req): array {
    if (!Totp::isEnabled($u)) {
        return ['ok' => false, 'error' => '2FA is not active yet.', 'message' => null, 'recovery' => []];
    }
    return ['ok' => true, 'error' => null, 'recovery' => Totp::regenerateRecovery($u),
        'message' => 'New recovery codes were generated. Save them now.'];
}, 'totp.recovery');

$totpAction('/security/2fa/disable', static function (string $u, Request $req): array {
    $row = Connection::one('SELECT password_hash FROM users WHERE username = :u', ['u' => $u]);
    if ($row === null
        || !PasswordHasher::verify((string)$req->post_('password', ''), (string)$row['password_hash'])) {
        return ['ok' => false, 'error' => 'Wrong password.', 'message' => null, 'recovery' => []];
    }
    return Totp::disable($u) + ['message' => '2FA disabled.', 'recovery' => []];
}, 'totp.disable');

// --- Email, Backups, Account ---
$router->get('/email', fn (Request $r) => $page('section', [
    'active' => '/email', 'title' => 'Email', 'lead' => 'Email hosting is waiting for a dedicated IP (port 25 is blocked on the shared IP).',
    'icon' => 'mail', 'panel' => '', 'cols' => [], 'rows' => [],
    'empty' => 'The email feature is not active on this server yet.',
]));

$accountView = static function (Request $req, ?string $emailErr = null, ?string $emailOk = null) use ($page, $auth): Response {
    $me = $auth->user();
    if ($me === null) { return Response::redirect('/login'); }
    return $page('section', [
        'active' => '/account', 'title' => 'Profile & Password', 'lead' => 'Manage your account and login security.',
        'icon' => 'user-round', 'panel' => 'form-account', 'err' => $req->query('error'), 'ok' => $req->query('ok'), 'cols' => [], 'rows' => [],
        'noTable' => true, 'empty' => '',
        'email' => (string)($me['email'] ?? ''),
        'emailErr' => $emailErr ?? ($req->query('email_err') !== null ? (string)$req->query('email_err') : null),
        'emailOk' => $emailOk ?? ($req->query('email_ok') !== null ? (string)$req->query('email_ok') : null),
        'emailIsPlaceholder' => str_ends_with(strtolower((string)($me['email'] ?? '')), '@example.tld'),
    ]);
};
$router->get('/account', fn (Request $req) => $accountView($req));

$router->post('/account/email', function (Request $req) use ($accountView, $auth): Response {
    $me = $auth->user();
    if ($me === null) { return Response::redirect('/login'); }
    if (!Csrf::check($req->cookie(Csrf::COOKIE), $req->post_('_csrf'))) {
        return Response::text('419 invalid CSRF', 419);
    }
    $email = strtolower(trim((string)$req->post_('email', '')));
    $v = Validator::email($email);
    if ($v !== null) {
        return $accountView($req, $v, null);
    }
    $taken = Connection::value('SELECT id FROM users WHERE lower(email) = :e AND id <> :i', ['e' => $email, 'i' => (int)$me['id']]);
    if ($taken !== null) {
        return $accountView($req, 'That email address is already used by another account.', null);
    }
    Connection::run('UPDATE users SET email = :e, updated_at = datetime(\'now\') WHERE id = :i', ['e' => $email, 'i' => (int)$me['id']]);
    Audit::log('auth.email_change', (int)$me['id'], (string)$me['username'], 'user', (int)$me['id'], $req->ip(), 'ok', ['email' => $email]);
    return $accountView($req, null, 'Email address updated.');
});

$router->post('/account/password', function (Request $req) use ($auth, $csrfToken): Response {
    $me = $auth->user();
    if ($me === null) {
        return Response::redirect('/login');
    }
    if (!Csrf::check($req->cookie(Csrf::COOKIE), $req->post_('_csrf'))) {
        return Response::text('419 invalid CSRF', 419);
    }
    $cur = (string)$req->post_('current_password', '');
    $new = (string)$req->post_('new_password', '');
    $cfm = (string)$req->post_('confirm_password', '');

    $hash = Connection::value('SELECT password_hash FROM users WHERE id = :u', ['u' => (int)$me['id']]);
    if (!is_string($hash) || !password_verify($cur, $hash)) {
        return Response::redirect('/account?error=' . rawurlencode('The current password is wrong.'));
    }
    if ($new !== $cfm) {
        return Response::redirect('/account?error=' . rawurlencode('The password confirmation does not match.'));
    }
    $v = Validator::password($new);           // null = passed, string = error message
    if ($v !== null) {
        return Response::redirect('/account?error=' . rawurlencode($v));
    }
    Connection::run('UPDATE users SET password_hash = :h, updated_at = datetime(\'now\') WHERE id = :u', [
        'h' => password_hash($new, PASSWORD_ARGON2ID), 'u' => (int)$me['id'],
    ]);
    Audit::log('auth.password_change', (int)$me['id'], (string)$me['username'], 'user', (int)$me['id'], $req->ip());
    return Response::redirect('/account?ok=' . rawurlencode('Password changed successfully.'));
});

// --- Billing: plan overview, real allowances, plan/invoice requests ---------
$billingView = static function (Request $req) use ($page, $auth): Response {
    $me = $auth->user();
    if ($me === null) {
        return Response::redirect('/login');
    }
    $uid = (int)$me['id'];
    Billing::ensureTables();
    $package = Billing::packageFor($uid);
    return $page('billing', [
        'active'     => '/billing',
        'title'      => 'Billing',
        'package'    => $package,
        'allowances' => Billing::allowances($uid, $package),
        'requests'   => Billing::requestsFor($uid),
        'error'      => $req->query('err') !== null && $req->query('err') !== '' ? (string)$req->query('err') : null,
        'ok'         => $req->query('ok') !== null && $req->query('ok') !== '' ? (string)$req->query('ok') : null,
    ]);
};
$router->get('/billing', fn (Request $req) => $billingView($req));
$router->post('/billing/request', static function (Request $req) use ($auth): Response {
    $me = $auth->user();
    if ($me === null) {
        return Response::redirect('/login');
    }
    if (!Csrf::check($req->cookie(Csrf::COOKIE), $req->post_('_csrf'))) {
        return Response::text('419 invalid CSRF', 419);
    }
    $res = Billing::createRequest(
        (int)$me['id'],
        (string)$me['username'],
        (string)$req->post_('kind', ''),
        (string)$req->post_('message', ''),
        $req->ip()
    );
    return Response::redirect('/billing?' . ($res['ok'] ? 'ok=' : 'err=') . rawurlencode($res['message']));
});

// ---- Exclusive: Security Headers ------------------------------------------
$secHeadersView = static function (Request $req, ?string $err = null, ?string $ok = null) use ($page, $auth): Response {
    $me = $auth->user();
    if ($me === null) { return Response::redirect('/login'); }
    $domains = AccountDomains::forUser((int)$me['id']);
    $names = [];
    foreach ($domains as &$d) {
        $cfg = SecurityHeaders::forDomain((int)$d['id']);
        $d['sec'] = $cfg;
        $d['active_headers'] = SecurityHeaders::activeCount($cfg);
        $names[] = (string)$d['name'];
    }
    unset($d);
    $configure = trim((string)$req->query('configure', ''));
    if ($configure !== '' && !in_array($configure, $names, true)) { $configure = ''; }
    return $page('security-headers', [
        'active' => '/dashboard', 'title' => 'Security Headers',
        'domains' => $domains, 'configure' => $configure, 'defs' => SecurityHeaders::DEFS,
        'error' => $err, 'ok' => $ok,
    ]);
};
$router->get('/security-headers', fn (Request $req) => $secHeadersView($req,
    $req->query('err') !== null && $req->query('err') !== '' ? (string)$req->query('err') : null,
    $req->query('ok') !== null && $req->query('ok') !== '' ? (string)$req->query('ok') : null));

$router->post('/security-headers/save', function (Request $req) use ($auth, $secHeadersView): Response {
    $me = $auth->user();
    if ($me === null) { return Response::redirect('/login'); }
    if (!Csrf::check($req->cookie(Csrf::COOKIE), $req->post_('_csrf'))) { return Response::text('419 invalid CSRF', 419); }
    $id = (int)$req->post_('domain_id', '0');
    $d = AccountDomains::find((int)$me['id'], $id);
    if ($d === null) { return Response::redirect('/security-headers?err=' . rawurlencode('Domain not found.')); }
    $enabled = $req->post_('enabled', []);
    $values = $req->post_('value', []);
    $r = SecurityHeaders::save((int)$me['id'], $id, [
        'enabled' => is_array($enabled) ? $enabled : [],
        'value' => is_array($values) ? $values : [],
    ]);
    $cfg = SecurityHeaders::forDomain($id);
    Audit::log('security_headers.save', (int)$me['id'], (string)$me['username'], 'domain', $id, $req->ip(), $r['ok'] ? 'ok' : 'error', ['headers' => array_keys(SecurityHeaders::enabledHeaders($cfg))]);
    if (!$r['ok']) {
        return Response::redirect('/security-headers?configure=' . urlencode((string)$d['name']) . '&err=' . rawurlencode((string)$r['error']));
    }
    return Response::redirect('/security-headers?configure=' . urlencode((string)$d['name']) . '&ok=' . rawurlencode('Security headers saved for ' . $d['name'] . ' and applied to nginx.'));
});

$router->post('/security-headers/remove', function (Request $req) use ($auth): Response {
    $me = $auth->user();
    if ($me === null) { return Response::redirect('/login'); }
    if (!Csrf::check($req->cookie(Csrf::COOKIE), $req->post_('_csrf'))) { return Response::text('419 invalid CSRF', 419); }
    $id = (int)$req->post_('domain_id', '0');
    $d = AccountDomains::find((int)$me['id'], $id);
    if ($d === null) { return Response::redirect('/security-headers?err=' . rawurlencode('Domain not found.')); }
    $r = SecurityHeaders::remove((int)$me['id'], $id);
    Audit::log('security_headers.remove', (int)$me['id'], (string)$me['username'], 'domain', $id, $req->ip(), $r['ok'] ? 'ok' : 'error', []);
    return Response::redirect('/security-headers?' . ($r['ok'] ? 'ok=' . rawurlencode('All custom security headers removed for ' . $d['name'] . '.') : 'err=' . rawurlencode((string)$r['error'])));
});

$res = $router->dispatch($request)
    ?? Response::html('<h1>404 Not Found</h1>', 404);
$res->withHeader('X-Frame-Options', 'SAMEORIGIN')
    ->withHeader('X-Content-Type-Options', 'nosniff')
    ->withHeader('Referrer-Policy', 'same-origin')
    ->send();
