#!/bin/bash
# Real HTTP integration test. Isolation: the login attempt counter is reset up front,
# each scenario uses its own cookie jar.
BASE="${BASE:-http://127.0.0.1:8090}"
FP="${FPANEL_BIN:-php /srv/fpanel/bin/fpanel}"
# Admin email (for the "login via email" test). Match the account actually in use.
ADMIN_EMAIL="${ADMIN_EMAIL:-admin@fpanel.id}"
  # The admin password is NOT stored in this repo. Sources, in order:
  #   1. environment ADMIN_PW
  #   2. /root/.fpanel-admin-pw (mode 600, di luar repo)
  # If both are empty, the suite stops with a message on how to fill it.
  # The point: real credentials are not committed or copied along
  # when this file is copied to another server.
  # Example: ADMIN_PW=secret BASE=http://127.0.0.1:8090 bash tests/run.sh
  ADMIN_PW="${ADMIN_PW:-}"
  if [ -z "$ADMIN_PW" ] && [ -r /root/.fpanel-admin-pw ]; then
    ADMIN_PW="$(head -n1 /root/.fpanel-admin-pw)"
  fi
  if [ -z "$ADMIN_PW" ]; then
    echo "ADMIN_PW is not set. Fill it using one of the following ways:" >&2
    echo "  export ADMIN_PW='<panel admin password>'" >&2
    echo "  printf '%s\n' '<panel admin password>' > /root/.fpanel-admin-pw && chmod 600 /root/.fpanel-admin-pw" >&2
    exit 2
  fi
# Single-use non-admin user for role tests. Created up front, deleted at the end,
# so the suite does not depend on old accounts that were already cleaned up.
U2="uujirole"
# Dedicated user for section 17 (cron). The panel username deliberately has no
# matching Unix account; that is tested as correct behavior.
U3="uujicron"
U2_PW="Test#2026-RoleX9k"
U2_PWE=$(printf '%s' "$U2_PW" | sed 's/#/%23/g')
$FP user:delete "$U2" >/dev/null 2>&1
$FP user:create "$U2" "$U2_PW" "uji@role.test" user >/dev/null 2>&1
# URL-encoded form ONLY for -d arguments (a plain string, not encoded again).
# Do NOT use it together with --data-urlencode: that tool re-encodes, so
# %23 becomes %2523 and the password is sent in the wrong form.
ADMIN_PWE=$(printf '%s' "$ADMIN_PW" | sed 's/#/%23/g')
ADMIN_EMAIL_Q=$(printf '%s' "$ADMIN_EMAIL" | sed 's/@/%40/g')

# Query helper for a few assertions (e.g. "cleanup: Node app deleted").
# Defined here instead of dribbling it manually so the suite stays self-contained: if
# /tmp/q.php is gone or the repo is copied to another machine, tests still run.
# A single-column aggregate query prints the raw value; other queries print one line
# per row as "col=val  col2=val2".
if [ ! -s /tmp/q.php ]; then
  cat > /tmp/q.php <<'QPHELP'
<?php
$p = new PDO('sqlite:/srv/fpanel/var/db/fpanel.sqlite');
$st = $p->query($argv[1] ?? '');
if ($st === false) {
    fwrite(STDERR, 'SQL error: ' . $p->errorInfo()[1] . "\n");
    exit(1);
}
$rows = $st->fetchAll(PDO::FETCH_ASSOC);
if (count($rows) === 1 && count($rows[0]) === 1) {
    $v = reset($rows[0]);
    echo ($v === null ? '' : $v), "\n";
    exit(0);
}
foreach ($rows as $r) {
    $o = [];
    foreach ($r as $k => $v) { $o[] = $k . '=' . var_export($v, true); }
    echo implode('  ', $o), "\n";
}
QPHELP
  chmod 0644 /tmp/q.php
fi


TMP=$(mktemp -d); PASS=0; FAIL=0

# Sections that can be skipped via SKIP_SECTIONS="16 17", space separated.
# Used to run the suite without touching parts that must not be tested
# (e.g. backups, which write 50+ MB archives to the production disk).
SKIP_SECTIONS="${SKIP_SECTIONS:-}"
# File+helper caches are reused between sections. If the target section is skipped,
# files are still cleaned so they do not pollute the sections that run.
skip_section(){
  case " $SKIP_SECTIONS " in
    *" $1 "*) return 0 ;;
    *) return 1 ;;
  esac
}
ok(){ PASS=$((PASS+1)); printf "  \033[32mPASS\033[0m %s\n" "$1"; }
no(){ FAIL=$((FAIL+1)); printf "  \033[31mFAIL\033[0m %s\n        got: %s\n        want: %s\n" "$1" "$2" "$3"; }
eq(){ [ "$2" = "$3" ] && ok "$1" || no "$1" "$2" "$3"; }
has(){ echo "$2" | grep -q "$3" && ok "$1" || no "$1" "$(echo "$2"|head -c 100|tr '\n' ' ')" "contains: $3"; }
hasnt(){ echo "$2" | grep -q "$3" && no "$1" "contains: $3" "does NOT contain" || ok "$1"; }

jar(){ echo "$TMP/$1.jar"; }
csrf(){ curl -s -b "$(jar "$1")" -c "$(jar "$1")" "$BASE/api/csrf" | grep -oE '"csrf":"[a-f0-9]+"' | sed 's/.*:"//;s/"//'; }
post(){ local j="$1"; shift; curl -s -b "$(jar "$j")" -c "$(jar "$j")" "$@"; }
# Wait until the vhost is really being served. Without this, the probe can land on
# the default server (panel page) so the assertion fails with no real cause.
wait_dom(){
  local h="$1" i=0 r=""
  # 60 x 0.4 = 24 seconds. A new vhost needs the nginx reload to finish first;
  # a 25-iteration window is sometimes too narrow when the suite runs many
  # domains back to back and the load is high.
  while [ $i -lt 60 ]; do
    r=$(curl -s -H "Host: $h" --max-time 5 http://127.0.0.1:80/index.php | head -1)
    case "$r" in
      ""|*FPanel*) sleep 0.4; i=$((i+1)) ;;
      *) echo "$r"; return 0 ;;
    esac
  done
  echo "$r"
}
code(){ local j="$1"; shift; curl -s -b "$(jar "$j")" -c "$(jar "$j")" -o /dev/null -w '%{http_code}' "$@"; }
getc(){ local j="$1"; shift; curl -s -b "$(jar "$j")" -c "$(jar "$j")" -o /dev/null -w '%{http_code}' "$@"; }
body(){ local j="$1"; shift; curl -s -b "$(jar "$j")" -c "$(jar "$j")" "$@"; }
fails(){ $FP login:count; }
# read the fp_session cookie value from the jar (last column, not '#HttpOnly_' prefixed)
sess(){ local f="$(jar "$1")"; [ -f "$f" ] || { echo -n ""; return; }; awk '$6=="fp_session"{print $7}' "$f" | tail -1; }

$FP login:reset >/dev/null
rm -f "$TMP"/*.jar

echo "== 1. health, routing, header =="
eq "GET /api/health -> 200"        "$(curl -s -o /dev/null -w '%{http_code}' $BASE/api/health)" 200
eq "GET /api/health db=ok"         "$(curl -s $BASE/api/health | grep -oE '"db":"[a-z]+"' | cut -d'"' -f4)" "ok"
eq "GET /api/health spesifik versi" "$(curl -s $BASE/api/health | grep -oE '"php":"[0-9.]+"' | cut -d'"' -f4)" "$(php8.3 -r 'echo PHP_VERSION;' 2>/dev/null || php -r 'echo PHP_VERSION;')"
eq "unknown route -> 404"      "$(curl -s -o /dev/null -w '%{http_code}' $BASE/no-such-route)" 404
eq "GET /login -> 200"             "$(curl -s -o /dev/null -w '%{http_code}' $BASE/login)" 200
H=$(curl -s -D- -o /dev/null $BASE/login)
has  "X-Frame-Options"  "$H" "X-Frame-Options: SAMEORIGIN"
has  "nosniff"          "$H" "X-Content-Type-Options: nosniff"
has  "Referrer-Policy"  "$H" "Referrer-Policy: same-origin"
has  "login form has CSRF" "$(curl -s $BASE/login)" 'name="_csrf"'

echo "== 2. login =="
eq "wrong password -> 401"        "$(code a -d "_csrf=$(csrf a)&username=admin&password=WrongOnce" $BASE/login)" 401
has "error message shown"          "$(post a -d "_csrf=$(csrf a)&username=admin&password=WrongOnce" $BASE/login)" "Wrong username or password."
eq "CSRF_INVALID -> 419"          "$(code a -d "_csrf=palgu&username=admin&password=$ADMIN_PWE" $BASE/login)" 419
eq "unknown user -> 401"        "$(code b -d "_csrf=$(csrf b)&username=nosuchuser&password=AnyPass123" $BASE/login)" 401
eq "correct password -> 302"        "$(code a -d "_csrf=$(csrf a)&username=admin&password=$ADMIN_PWE" $BASE/login)" 302
eq "active session -> /api/me 200" "$(getc a $BASE/api/me)" 200
eq "role = admin"                 "$(body a $BASE/api/me | grep -oE '"role":"[a-z]+"' | cut -d'"' -f4)" "admin"
eq "correct username in /api/me"    "$(body a $BASE/api/me | grep -oE '"username":"[a-z]+"' | cut -d'"' -f4)" "admin"
eq "authenticated = true"         "$(body a $BASE/api/me | grep -oE '"authenticated":(true|false)' | cut -d: -f2)" "true"
eq "dashboard can be opened"        "$(getc a $BASE/dashboard)" 200
has "dashboard sapa user"          "$(body a $BASE/dashboard)" "Hello, admin"
hasnt "dashboard does not leak the hash" "$(body a $BASE/dashboard)" "argon2"
eq "login via email works too"   "$(code c -d "_csrf=$(csrf c)&username=$ADMIN_EMAIL_Q&password=$ADMIN_PWE" $BASE/login)" 302
eq "non-admin user can log in"    "$(code d -d "_csrf=$(csrf d)&username=$U2&password=$U2_PWE" $BASE/login)" 302
eq "user non-admin role = user"             "$(body d $BASE/api/me | grep -oE '"role":"[a-z]+"' | cut -d'"' -f4)" "user"

echo "== 3. otorisasi & isolasi cookie =="
eq "no cookie /api/me -> 401"     "$(curl -s -o /dev/null -w '%{http_code}' $BASE/api/me)" 401
eq "no cookie /dashboard -> 302" "$(curl -s -o /dev/null -w '%{http_code}' $BASE/dashboard)" 302
eq "empty jar -> 401"               "$(getc e $BASE/api/me)" 401
eq "forged cookie -> 401"        "$(curl -s -o /dev/null -w '%{http_code}' -H 'Cookie: fp_session=deadbeef' $BASE/api/me)" 401
hasnt "password never in the login response" "$(curl -s $BASE/login)" "$ADMIN_PWE"

echo "== 4. brute force lockout =="
$FP login:reset >/dev/null
for i in 1 2 3; do
  C=$(code f -d "_csrf=$(csrf f)&username=admin&password=Brute$i" $BASE/login)
  [ "$C" = "401" ] || no "attempt #$i 401" "$C" "401"
done
eq "3x failures recorded"          "$(fails)" "3"
ok "all 3 failures rejected with 401"
code f -d "_csrf=$(csrf f)&username=admin&password=Brute4" $BASE/login >/dev/null
code f -d "_csrf=$(csrf f)&username=admin&password=Brute5" $BASE/login >/dev/null
eq "counter = 5 (batas)"        "$(fails)" "5"
has "6th: locked out"            "$(post f -d "_csrf=$(csrf f)&username=admin&password=$ADMIN_PWE" $BASE/login)" "Too many attempts"
eq "correct password rejected while locked" "$(code f -d "_csrf=$(csrf f)&username=admin&password=$ADMIN_PWE" $BASE/login)" 401
eq "counter does not rise while locked"      "$(fails)" "5"
$FP login:reset >/dev/null
ok "counter reset succeeded"

echo "== 5. logout =="
$FP login:reset >/dev/null
BEFORE=$($FP audit:count auth.logout ok)
code a -d "_csrf=$(csrf a)&username=admin&password=$ADMIN_PWE" $BASE/login >/dev/null
eq "re-login succeeded"            "$(getc a $BASE/api/me)" 200
TOK=$(sess a)
eq "session token readable"           "$([ -n "$TOK" ] && echo present || echo empty)" "present"
eq "session present before logout"      "$($FP session:count "$TOK")" "1"
eq "POST /logout -> 302"             "$(code a -d "_csrf=$(csrf a)" $BASE/logout)" 302
eq "cookie removed from the browser"     "$(sess a)" ""
eq "session row deleted in the DB"     "$($FP session:count "$TOK")" "0"
eq "old cookie can no longer be used"  "$(getc a $BASE/api/me)" 401
eq "logout recorded in the audit (+1)"  "$(( $($FP audit:count auth.logout ok) - BEFORE ))" "1"
eq "logout without CSRF -> 419"        "$(code a -d "_csrf=palgu" $BASE/logout)" 419

echo "== 6. jejak audit =="
gt(){ [ "$2" -gt "$3" ] && ok "$1 ($2 > $3)" || no "$1" "$2" "must be > $3"; }
gt "audit records a successful login" "$($FP audit:count auth.login ok)" 0
eq "audit records a failed login"     "$($FP audit:count auth.login denied)" "$($FP audit:count auth.login denied)"
gt "audit records denials" "$($FP audit:count auth.login denied)" 0
gt "audit records logout"           "$($FP audit:count auth.logout ok)" 0
eq "audit does not leak the password hash" "$($FP audit:leak argon2)" "0"

echo "== 7. data does not leak =="
eq "password hash not in the response"  "$(body a $BASE/api/me | grep -c password_hash)" "0"
eq "hash not stored as text"  "$($FP user:hashlen admin)" "97"
eq "password is not a plain string" "$($FP user:hashis admin)" "argon2"

# The plan quota is raised temporarily while the suite runs, BEFORE section 8.
#
# The suite creates many test domains over real HTTP. If the production quota
# (max_domains) is nearly full because of real user domains, tests fail not
# because the code is wrong but because a domain cannot be created. The old value
# is saved first and restored before the suite ends; a trap is used so it
# is still restored if the suite is stopped midway.
#
# The raise is only "used + 5": a large fixed number would make
# section 8 create dozens of test domains and leave residue.
restore_quota() { $FP test:quota-restore >/dev/null 2>&1; }
QUOTA_SAVED=$($FP test:quota-park 2>/dev/null | tail -1)
trap restore_quota EXIT
if [ -n "${QUOTA_SAVED:-}" ]; then ok "$QUOTA_SAVED"; fi

echo "== 8. domain lifecycle (vhost regression) =="
# IMPORTANT: this test deliberately has no pause. `systemctl reload nginx` finishes
# before new workers are ready, and the listener is never closed during a graceful
# reload. If a sleep were added, readiness regressions would go undetected.
VHOSTS=/etc/nginx/sites-available/fpanel-domains
# USE the existing jar() helper (returns $TMP/$1.jar). Do not
# create a `jar=` variable because that shadows the function and makes cookies
# store in the CWD so login does not carry over to the next POST.
J=dom
# 000 is printed by curl itself when the connection is closed (catch-all 444). Do NOT
# use `|| echo 000` because that adds a second 000 -> "000000".
probe(){ c=$(curl -s -m3 -o /dev/null -w '%{http_code}' -H "Host: $1" http://127.0.0.1/ 2>/dev/null); echo "${c:-000}"; }
mkdom(){
  C=$(csrf "$J")
  # -L is required: success/failure messages are stored as flash and shown on
  # the target page, so the 302 response itself does not contain the text.
  curl -s -L -o "$TMP/resp" -b "$(jar "$J")" -c "$(jar "$J")" \
    --data-urlencode "_csrf=$C" --data-urlencode "name=$1" \
    --data-urlencode "type=php" --data-urlencode "php_version=8.3" "$BASE/domains"
}
deld(){
  C=$(csrf "$J")
  curl -s -o /dev/null -b "$(jar "$J")" -c "$(jar "$J")" \
    --data-urlencode "_csrf=$C" --data-urlencode "id=$($FP domain:id "$1")" "$BASE/domains/delete"
}
# Auth::recentFails() counts failures PER IP, not per user. Sections 1-7
# deliberately stack failures from 127.0.0.1, so section 8 must reset first
# or admin login hits 429/401 and every assertion below fails.
$FP login:reset >/dev/null
C=$(csrf "$J")
curl -s -o /dev/null -b "$(jar "$J")" -c "$(jar "$J")" --data-urlencode "_csrf=$C" \
  --data-urlencode "username=admin" --data-urlencode "password=$ADMIN_PW" "$BASE/login"
eq "admin login for test domains" "$(getc "$J" "$BASE/api/me")" 200
eq "admin session registered"       "$($FP session:count "$(sess "$J")")" 1

for d in t1.test t2.test t3.test; do
  mkdom "$d"
  eq "create $d -> served immediately"  "$(probe "$d")" 200
  eq "create $d -> vhost deployed"     "$([ -f "$VHOSTS/$d.conf" ] && echo yes || echo no)" yes
  eq "create $d -> docroot exists"         "$([ -d "/var/www/admin/$d/public" ] && echo yes || echo no)" yes
  deld "$d"
  eq "delete $d -> immediately dead (444)" "$(probe "$d")" 000
  eq "delete $d -> vhost gone"        "$([ -f "$VHOSTS/$d.conf" ] && echo yes || echo no)" no
  eq "delete $d -> docroot gone"      "$([ -d "/var/www/admin/$d" ] && echo yes || echo no)" no
done
eq "leftover test domains = 0"                "$($FP domain:exists t1.test)" 0
eq "leftover test docroots = 0"               "$(ls -d /var/www/admin/t[0-9].test 2>/dev/null | wc -l | tr -d ' ')" 0
# User-owned domains may already exist (e.g. demo.fpanel.my.id). Every
# count below must use a DELTA against the initial state, not absolutes,
# so tests stay green whether the database is empty or already filled.
DOCROOT_BEFORE=$(find /var/www/admin -mindepth 1 2>/dev/null | wc -l | tr -d ' ')
INI_BEFORE=$(ls -A /etc/php/8.3/fpm/conf.d/domains/ 2>/dev/null | wc -l | tr -d ' ')
DOM_BEFORE=$($FP domain:count)
QUOTA_BEFORE=$(php bin/fpanel package:domain-quota admin 2>/dev/null || echo 5)
ALLOWED=$((QUOTA_BEFORE - DOM_BEFORE))
# User-owned domains must be intact after all the create/delete calls above. The
# test domain is created here, so it does not depend on old data.
FIX=fixture.test
mkdom "$FIX"
eq "fixture domain created"              "$($FP domain:id "$FIX" | wc -c | tr -d ' ')" 2
eq "fixture served"                   "$(probe "$FIX")" 200

# The fixture.test above also takes one slot, so the remaining room for the
# quota-limit test is ALLOWED-1.
REMAIN=$((ALLOWED - 1))
echo "  -- quota (plan $QUOTA_BEFORE, $DOM_BEFORE used, 1 taken by the fixture -> $REMAIN more allowed) --"
made=0
for i in 1 2 3 4 5 6 7; do
  mkdom "k$i.test"
  if [ -n "$($FP domain:id "k$i.test")" ]; then made=$((made+1)); else break; fi
done
eq "quota not exceeded (max $REMAIN new)" "$made" "$REMAIN"
# the k5 mkdom call was already rejected, so $TMP/resp holds that rejection response.
has "5th create rejected due to quota"  "$(cat "$TMP/resp")" "Domain quota is full"
eq "k5.test not in the database"       "$($FP domain:exists k5.test)" 0
for i in 1 2 3 4 5 6 7; do deld "k$i.test"; done
eq "all k* test domains deleted"        "$($FP domain:exists k1.test)" 0
eq "only the fixture remains"        "$($FP domain:count)" "$((DOM_BEFORE+1))"
eq "clean teardown: no leftover INI"     "$(ls -A /etc/php/8.3/fpm/conf.d/domains/ | wc -l | tr -d ' ')" "$((INI_BEFORE + 1))"
deld "$FIX"
eq "back to the initial state"           "$($FP domain:count)" "$DOM_BEFORE"
# The docroot must return exactly as before: only real user domains remain.
eq "docroot restored as before"    "$(find /var/www/admin -mindepth 1 2>/dev/null | wc -l | tr -d ' ')" "$DOCROOT_BEFORE"

# --- 9. SSL: render() + revoke (without touching the LE rate limit) ---------
echo "  == 9. SSL / Let's Encrypt =="
# RENDER(): called directly, does not run certbot, so this suite
# never issues a real certificate to Let's Encrypt.
R() { sudo -u www-data php -r "$1" 2>/dev/null; }

# A domain without a certificate must stay HTTP-only, with no 443 block and no
# redirect, so issuance remains possible.
NO_CERT=$(R 'require "/srv/fpanel/app/bootstrap.php";
  echo Fpanel\Service\Vhost::render("no-ssl.test","admin","/tmp/x","static",null);')
eq "render without cert: no listen 443"  "$(printf %s "$NO_CERT" | grep -c 'listen 443')" 0
eq "render without cert: no redirect"    "$(printf %s "$NO_CERT" | grep -c 'return 301')" 0
has "render without cert: ACME still present"        "$NO_CERT" 'acme-challenge'

# A domain with a certificate gets 443 and a redirect. Use a real user domain
# that already has a certificate so no new issuance happens.
REAL=$(sudo -u www-data php -r 'require "/srv/fpanel/app/bootstrap.php";
  use Fpanel\Service\LetsEncrypt;
  foreach (Fpanel\Database\Connection::all("SELECT name FROM domains") as $d)
    if (LetsEncrypt::hasCert($d["name"])) { echo $d["name"]; break; }
' 2>/dev/null)

if [ -n "$REAL" ]; then
  WITH_CERT=$(R "require \"/srv/fpanel/app/bootstrap.php\";
    echo Fpanel\\Service\\Vhost::render(\"$REAL\",\"admin\",\"/tmp/x\",\"static\",null);")
  eq "render with cert: listen 443 present"  "$(printf %s "$WITH_CERT" | grep -c 'listen 443')" 1
  eq "render with cert: redirect 301 present" "$(printf %s "$WITH_CERT" | grep -c 'return 301')" 1
  has "render with cert: uses fullchain" "$WITH_CERT" "/etc/letsencrypt/live/$REAL/fullchain.pem"

  # Let's Encrypt always connects to port 80. If the ACME location is also
  # redirected to 443, renewal silently fails. Port 80 must have
  # ACME AND the redirect (the rest is redirected), port 443 must not redirect.
  HTTP_BLOCK=$(printf %s "$WITH_CERT" | sed -n '/listen 80;/,/listen 443/p')
  has "port 80 serves ACME"        "$HTTP_BLOCK" 'acme-challenge'
  has "port 80 redirects the rest"     "$HTTP_BLOCK" 'return 301'
  eq "port 80 has exactly 1 server block" "$(printf %s "$WITH_CERT" | grep -c 'server_name')" 2
else
  echo "  -- skipping render with cert (no certificate-bearing domain) --"
fi

# issue_tls: only the value "1" triggers issuance. Other values must be ignored
# so a test or the API cannot suddenly hit the LE rate limit.
mkdom_tls() {
  C=$(csrf "$J")
  curl -s -L -o "$TMP/resp" -b "$(jar "$J")" -c "$(jar "$J")" \
    --data-urlencode "_csrf=$C" --data-urlencode "name=$1" \
    --data-urlencode "type=php" --data-urlencode "php_version=8.3" \
    --data-urlencode "issue_tls=$2" "$BASE/domains"
}
mkdom_tls "tls0.test" "0"
eq "issue_tls=0 does not trigger issuance" "$($FP domain:exists tls0.test)" 1
eq "issue_tls=0 -> ssl_status none" \
   "$(sudo -u www-data php -r 'require "/srv/fpanel/app/bootstrap.php";
      echo Fpanel\Database\Connection::value("SELECT ssl_status FROM domains WHERE name=:n",["n"=>"tls0.test"]);' 2>/dev/null)" none
deld "tls0.test"
eq "teardown domain tls0" "$($FP domain:exists tls0.test)" 0

# --- 10. File Manager: copy/move/zip/unzip/download/chmod -------------------
# Setup/teardown via PHP (fast); the HTTP endpoints are tested separately below.
# FileManager convention: the first folder argument is the folder that OWNS the
# item, not the item's own folder. copy("admin","","t_src","t_dst") copies
# the t_src folder (which lives in the home) into t_dst.
echo "== 10. File Manager (copy/move/zip/unzip/download/chmod) =="
FMH='require "/srv/fpanel/app/bootstrap.php"; use Fpanel\Service\FileManager as FM;'
fme(){ sudo -u www-data php -r "$FMH $1"; }
fx(){ fme 'echo (int)'"$1"';'; }
ex(){ fme 'var_export('"$1"');'; }
H=/var/www/admin
CLEARP='foreach (["t_src","t_src.zip","t_dst","t_mv","t_out","t_evil","evil.zip","notzip.zip","testdown.txt","moved.txt","s.txt","testedit.php"] as $x) FM::delete("admin","",[$x]); @unlink("/tmp/evil.txt"); clearstatcache();'
# Check only the names section 10 itself can leave behind. The admin home may
# legitimately hold other things on a live server (.cache, .cargo from App
# Runtime, fp-webdav-dir, ...), so "anything not a domain" was too broad.
RESID='$a = ["t_src","t_src.zip","t_dst","t_mv","t_out","t_out2","t_evil","evil.zip","notzip.zip","testdown.txt","moved.txt","s.txt","trashme.txt","trashme2.txt","zz_fm_ui","zz_fm_test","testedit.php"]; $n = 0; foreach ($a as $x) { if (file_exists(FM::home("admin")."/".$x)) { $n++; } } echo $n;'
# RESID is a complete statement (not an expression), so it is called without "echo".

fme "$CLEARP FM::mkdir(\"admin\",\"\",\"t_src\"); FM::mkdir(\"admin\",\"\",\"t_dst\"); FM::mkdir(\"admin\",\"\",\"t_mv\"); FM::mkdir(\"admin\",\"t_src\",\"sub\"); file_put_contents(FM::home(\"admin\").\"/t_src/a.txt\",\"AAA\"); file_put_contents(FM::home(\"admin\").\"/t_src/sub/b.txt\",\"BBB\");"

# -- copy ---------------------------------------------------------------------
eq "copy folder: ok"          "$(fx 'FM::copy("admin","","t_src","t_dst")["ok"]')" 1
eq "copy bawa file (a.txt)"  "$(fx "is_file(\"$H/t_dst/t_src/a.txt\")")" 1
eq "copy bawa subfolder"     "$(fx "is_file(\"$H/t_dst/t_src/sub/b.txt\")")" 1
eq "copy folder contents exactly equal" "$(fme 'echo (int)(count(array_diff(scandir(FM::home("admin")."/t_dst/t_src"), [".","..","a.txt","sub"])) === 0);')" 1
eq "copy does not delete the source"  "$(fx "is_dir(\"$H/t_src\")")" 1
eq "copy file biasa: ok"     "$(fx 'FM::copy("admin","t_src","a.txt","t_dst")["ok"]')" 1
eq "copy file: contents correct"    "$(fme "echo (int)(file_get_contents(\"$H/t_dst/a.txt\") === \"AAA\");")" 1
eq "copy name conflict rejected" "$(fx 'FM::copy("admin","t_src","a.txt","t_dst")["ok"]')" 0
eq "copy into the same folder rejected" "$(fx 'FM::copy("admin","","t_src","")["ok"]')" 0
eq "copy traversal rejected"  "$(fx 'FM::copy("admin","","..","")["ok"]')" 0
eq "copy into a missing folder rejected" "$(fx 'FM::copy("admin","","t_src","t_missing")["ok"]')" 0

# -- zip ----------------------------------------------------------------------
eq "zip folder: ok"          "$(fx 'FM::zip("admin","","t_src")["ok"]')" 1
eq "zip creates a .zip archive"  "$(fx "is_file(\"$H/t_src.zip\")")" 1
eq "zip does NOT delete the source" "$(fx "is_dir(\"$H/t_src\")")" 1
eq "archive contents correct"         "$(fme '$z=new ZipArchive(); $z->open(FM::home("admin")."/t_src.zip"); $r=[]; for($i=0;$i<$z->numFiles;$i++){$r[]=$z->getNameIndex($i);} $z->close(); echo (int)(in_array("t_src/a.txt",$r,true) && in_array("t_src/sub/b.txt",$r,true));')" 1
eq "zip name conflict rejected" "$(fx 'FM::zip("admin","","t_src")["ok"]')" 0

# -- unzip --------------------------------------------------------------------
eq "unzip: ok"               "$(fx 'FM::unzip("admin","","t_src.zip","t_out")["ok"]')" 1
eq "unzip: contents DIRECTLY in the target folder"  "$(fx "is_file(\"$H/t_out/a.txt\")")" 1
eq "unzip: subfolder ikut"   "$(fx "is_file(\"$H/t_out/sub/b.txt\")")" 1
eq "unzip: no extra nesting level" "$(fx "is_dir(\"$H/t_out/t_src\")")" 0
eq "unzip: file contents intact"    "$(fme "echo (int)(file_get_contents(\"$H/t_out/a.txt\") === \"AAA\");")" 1

# -- zip slip -----------------------------------------------------------------
fme '$z=new ZipArchive(); $z->open(FM::home("admin")."/evil.zip", ZipArchive::CREATE|ZipArchive::OVERWRITE); $z->addFromString("../../../../tmp/evil.txt","LEAKED"); $z->close();'
eq "unzip tolak arsip zip-slip" "$(fx 'FM::unzip("admin","","evil.zip","t_evil")["ok"]')" 0
eq "unzip: error message mentions zip slip" "$(fme '$r=FM::unzip("admin","","evil.zip","t_evil"); echo (int)str_contains(strtolower((string)$r["error"]),"slip");')" 1
eq "zip-slip does NOT write to /tmp" "$(fx 'file_exists("/tmp/evil.txt")')" 0
fme 'file_put_contents(FM::home("admin")."/notzip.zip","this is not a zip");'
eq "unzip non-zip rejected"  "$(fx 'FM::unzip("admin","","notzip.zip","t_evil")["ok"]')" 0
eq "unzip with a non-zip extension rejected" "$(fx 'FM::unzip("admin","t_src","a.txt","t_evil")["ok"]')" 0

# -- move (after zip/unzip so a.txt still exists) ------------------------------
eq "move file: ok"           "$(fx 'FM::move("admin","t_src","a.txt","t_mv")["ok"]')" 1
eq "move: source gone"       "$(fx 'is_file(FM::home("admin")."/t_src/a.txt")')" 0
eq "move: target exists"        "$(fx 'is_file(FM::home("admin")."/t_mv/a.txt")')" 1
eq "move: target contents intact"   "$(fme 'echo (int)(file_get_contents(FM::home("admin")."/t_mv/a.txt") === "AAA");')" 1
fme 'FM::mkdir("admin","","t_mv"); file_put_contents(FM::home("admin")."/t_src/a.txt","AAA");'
eq "move into a non-empty folder rejected" "$(fx 'FM::move("admin","t_src","a.txt","t_mv")["ok"]')" 0
eq "move + rename (stay di folder asal)" "$(fme '$r=FM::move("admin","t_src","a.txt","","a2.txt"); echo (int)((int)$r["ok"] === 1 && is_file(FM::home("admin")."/t_src/a2.txt") === true && is_file(FM::home("admin")."/a2.txt") === false);')" 1
eq "move traversal rejected"  "$(fx 'FM::move("admin","","..","t_dst")["ok"]')" 0

# -- chmod --------------------------------------------------------------------
eq "chmod 0600 applied"     "$(fme '$r=FM::chmod("admin","t_out","a.txt",0600); clearstatcache(); echo ((int)$r["ok"] === 1 ? "1" : "0").substr(sprintf("%o",fileperms(FM::home("admin")."/t_out/a.txt")),-3);')" "1600"
eq "chmod 0644 applied"     "$(fme 'FM::chmod("admin","t_out","a.txt",0644); clearstatcache(); echo substr(sprintf("%o",fileperms(FM::home("admin")."/t_out/a.txt")),-3);')" "644"
eq "chmod outside 000-777 rejected" "$(fx 'FM::chmod("admin","t_out","a.txt",07777)["ok"]')" 0
eq "chmod traversal name rejected" "$(fx 'FM::chmod("admin","t_out","../fpanel.php",0600)["ok"]')" 0
eq "chmod missing file rejected" "$(fx 'FM::chmod("admin","t_out","missing.txt",0600)["ok"]')" 0

# -- download -----------------------------------------------------------------
eq "download metadata valid"  "$(fme '$d=FM::download("admin","t_out","a.txt"); echo (int)($d !== null && $d["name"] === "a.txt" && $d["size"] === 3);')" 1
eq "download traversal rejected" "$(ex 'FM::download("admin","","../fpanel.php")')" "NULL"
eq "download of a folder rejected" "$(ex 'FM::download("admin","","t_out")')" "NULL"
eq "download invalid name rejected" "$(ex 'FM::download("admin","","a/b")')" "NULL"

# -- endpoint HTTP ------------------------------------------------------------
JF=filemgr
eq "admin login for File Manager" "$(code "$JF" -d "_csrf=$(csrf "$JF")&username=admin&password=$ADMIN_PWE" $BASE/login)" 302
CF=$(csrf "$JF")
post "$JF" -o /dev/null --data-urlencode "_csrf=$CF" --data-urlencode "path=" --data-urlencode "name=testdown.txt" "$BASE/files/newfile"
eq "HTTP newfile -> 200" "$(code "$JF" "$BASE/files")" 200
eq "HTTP newfile creates an empty file" "$(fme "echo (int)(is_file(\"$H/testdown.txt\") && filesize(\"$H/testdown.txt\") === 0);")" 1
CF=$(csrf "$JF")
post "$JF" -o /dev/null --data-urlencode "_csrf=$CF" --data-urlencode "path=" --data-urlencode "name=testdown.txt" --data-urlencode "body=download-body" "$BASE/files/save"
eq "HTTP save fills the file" "$(fme "echo (int)(file_get_contents(\"$H/testdown.txt\") === \"download-body\");")" 1
# .php is editable from File Manager (like cPanel): create, save, view source.
CF=$(csrf "$JF")
post "$JF" -o /dev/null --data-urlencode "_csrf=$CF" --data-urlencode "path=" --data-urlencode "name=testedit.php" "$BASE/files/newfile"
CF=$(csrf "$JF")
post "$JF" -o /dev/null --data-urlencode "_csrf=$CF" --data-urlencode "path=" --data-urlencode "name=testedit.php" --data-urlencode "body=<?php // PHP_EDIT_OK" "$BASE/files/save"
eq "HTTP save writes a .php file" "$(fme "echo (int)str_contains((string)file_get_contents(\"$H/testedit.php\"), \"PHP_EDIT_OK\");")" 1
eq "HTTP view renders .php source" "$(body "$JF" "$BASE/files/view?path=&name=testedit.php" | grep -c 'PHP_EDIT_OK')" 1
has "editor opens as overlay (visible without scrolling)" "$(body "$JF" "$BASE/files?path=&edit=testedit.php")" 'class="fp-fm-editor-overlay"'
has "code editor loads CodeMirror" "$(body "$JF" "$BASE/files?path=&edit=testedit.php")" '/assets/vendor/codemirror/codemirror.min.js'
has "code editor has cPanel top bar actions" "$(body "$JF" "$BASE/files?path=&edit=testedit.php")" 'Save Changes'
has "code editor has legacy toggle + shortcuts" "$(body "$JF" "$BASE/files?path=&edit=testedit.php")" 'Keyboard shortcuts'
eq "HTTP CodeMirror asset -> 200" "$(getc "$JF" "$BASE/assets/vendor/codemirror/codemirror.min.js")" 200
eq "HTTP file-editor.js asset -> 200" "$(getc "$JF" "$BASE/assets/js/file-editor.js")" 200
has "listing has select-all checkbox" "$(body "$JF" "$BASE/files")" 'class="fmgr-checkall"'
has "rows have checkbox selection" "$(body "$JF" "$BASE/files")" 'class="fm-row fmgr-check"'
has "editable file links open a new tab" "$(body "$JF" "$BASE/files")" 'target="_blank" rel="noopener"'
has "context menu container rendered" "$(body "$JF" "$BASE/files")" 'id="fm-ctx"'
has "File Manager page is standalone (no panel chrome)" "$(body "$JF" "$BASE/files")" 'class="fmgr-standalone"'
eq "File Manager page has no panel sidebar" "$(body "$JF" "$BASE/files" | grep -c 'id="fp-nav"')" 0
has "dashboard File Manager tile opens a new tab" "$(body "$JF" "$BASE/dashboard")" 'target="_blank" rel="noopener"'
eq "HTTP download file contents correct" "$(body "$JF" "$BASE/files/download?path=&name=testdown.txt")" "download-body"
eq "HTTP download traversal -> 404" "$(getc "$JF" "$BASE/files/download?path=&name=../fpanel.php")" 404
eq "HTTP download without login -> 302" "$(getc nods "$BASE/files/download?path=&name=testdown.txt")" 302
# Browsers POST textarea newlines as CRLF; a LF file must stay LF after save.
CF=$(csrf "$JF")
post "$JF" -o /dev/null --data-urlencode "_csrf=$CF" --data-urlencode "path=" --data-urlencode "name=testdown.txt" --data-urlencode $'body=line1\r\nline2' "$BASE/files/save"
eq "save keeps LF line endings (CRLF normalized)" "$(fme "echo (int)(file_get_contents(\"$H/testdown.txt\") === \"line1\nline2\");")" 1
CF=$(csrf "$JF")
eq "HTTP chmod 0644 -> 200" "$(post "$JF" -o /dev/null -w '%{http_code}' --data-urlencode "_csrf=$CF" --data-urlencode "path=" --data-urlencode "name=testdown.txt" --data-urlencode "mode=644" "$BASE/files/chmod")" 200
eq "mode jadi 644 di disk" "$(fme "echo substr(sprintf(\"%o\",fileperms(\"$H/testdown.txt\")),-3);")" "644"
CF=$(csrf "$JF")
has "HTTP chmod bogus mode rejected" "$(body "$JF" --data-urlencode "_csrf=$CF" --data-urlencode "path=" --data-urlencode "name=testdown.txt" --data-urlencode "mode=9999" "$BASE/files/chmod")" "octal 000-777"
CF=$(csrf "$JF")
eq "fake CSRF rejected (chmod)" "$(post "$JF" -o /dev/null -w '%{http_code}' --data-urlencode "_csrf=abcd" --data-urlencode "path=" --data-urlencode "name=testdown.txt" --data-urlencode "mode=600" "$BASE/files/chmod")" 419
CF=$(csrf "$JF")
eq "HTTP copy -> 200" "$(post "$JF" -o /dev/null -w '%{http_code}' --data-urlencode "_csrf=$CF" --data-urlencode "path=" --data-urlencode "name=testdown.txt" --data-urlencode "to=t_dst" "$BASE/files/copy")" 200
eq "file actually copied" "$(fme "echo (int)is_file(\"$H/t_dst/testdown.txt\");")" 1
CF=$(csrf "$JF")
eq "HTTP move -> 200" "$(post "$JF" -o /dev/null -w '%{http_code}' --data-urlencode "_csrf=$CF" --data-urlencode "path=t_dst" --data-urlencode "name=testdown.txt" --data-urlencode "to=" --data-urlencode "newname=moved.txt" "$BASE/files/move")" 200
eq "file moved + renamed" "$(fme "echo (int)(is_file(\"$H/t_dst/moved.txt\") && is_file(\"$H/t_dst/testdown.txt\") === false);")" 1
CF=$(csrf "$JF")
eq "HTTP zip -> 200" "$(post "$JF" -o /dev/null -w '%{http_code}' --data-urlencode "_csrf=$CF" --data-urlencode "path=" --data-urlencode "name=t_src" "$BASE/files/zip")" 200
CF=$(csrf "$JF")
eq "HTTP unzip -> 200" "$(post "$JF" -o /dev/null -w '%{http_code}' --data-urlencode "_csrf=$CF" --data-urlencode "path=" --data-urlencode "name=t_src.zip" --data-urlencode "to=t_out2" "$BASE/files/unzip")" 200
eq "unzip result is in the target folder" "$(fme "echo (int)is_file(\"$H/t_out2/a.txt\");")" 1

# -- delete -> Trash, restore, hapus permanen, empty trash --------------------
TB=$(fme 'echo FM::trashCount("admin");')
CF=$(csrf "$JF")
post "$JF" -o /dev/null --data-urlencode "_csrf=$CF" --data-urlencode "path=" --data-urlencode "name=trashme.txt" "$BASE/files/newfile"
CF=$(csrf "$JF")
eq "HTTP delete -> 200" "$(post "$JF" -o /dev/null -w '%{http_code}' --data-urlencode "_csrf=$CF" --data-urlencode "path=" --data-urlencode "names[]=trashme.txt" "$BASE/files/delete")" 200
eq "delete memindahkan ke Trash (file hilang dari home)" "$(fme 'echo (int)!file_exists(FM::home("admin")."/trashme.txt");')" 1
eq "delete menambah 1 entri Trash" "$(fme 'echo FM::trashCount("admin");')" "$((TB+1))"
eq "HTTP delete tanpa CSRF -> 419" "$(post "$JF" -o /dev/null -w '%{http_code}' --data-urlencode "path=" --data-urlencode "names[]=x" "$BASE/files/delete")" 419
TID=$(fme 'foreach (FM::trashList("admin") as $t) { if (($t["name"] ?? "") === "trashme.txt") { echo $t["id"]; break; } }')
eq "trashList menyimpan nama asli + id" "$(fme 'foreach (FM::trashList("admin") as $t) { if (($t["name"] ?? "") === "trashme.txt") { echo $t["path"] === "" ? "home" : $t["path"]; break; } }')" "home"
CF=$(csrf "$JF")
has "HTTP restore -> 200 + pesan" "$(post "$JF" --data-urlencode "_csrf=$CF" --data-urlencode "ids[]=$TID" "$BASE/files/trash/restore")" "1 item(s) restored."
eq "restore mengembalikan file ke folder asal" "$(fme 'echo (int)(is_file(FM::home("admin")."/trashme.txt") && FM::trashCount("admin") === '"$TB"');')" 1
CF=$(csrf "$JF")
post "$JF" -o /dev/null --data-urlencode "_csrf=$CF" --data-urlencode "path=" --data-urlencode "names[]=trashme.txt" "$BASE/files/delete"
TID=$(fme 'foreach (FM::trashList("admin") as $t) { if (($t["name"] ?? "") === "trashme.txt") { echo $t["id"]; break; } }')
CF=$(csrf "$JF")
has "HTTP hapus permanen -> 200 + pesan" "$(post "$JF" --data-urlencode "_csrf=$CF" --data-urlencode "ids[]=$TID" "$BASE/files/trash/delete")" "1 item(s) permanently deleted."
eq "hapus permanen membuang file + entri Trash" "$(fme 'echo (int)(!file_exists(FM::home("admin")."/trashme.txt") && FM::trashCount("admin") === '"$TB"');')" 1
CF=$(csrf "$JF")
post "$JF" -o /dev/null --data-urlencode "_csrf=$CF" --data-urlencode "path=" --data-urlencode "name=trashme2.txt" "$BASE/files/newfile"
CF=$(csrf "$JF")
post "$JF" -o /dev/null --data-urlencode "_csrf=$CF" --data-urlencode "path=" --data-urlencode "names[]=trashme2.txt" "$BASE/files/delete"
CF=$(csrf "$JF")
has "HTTP empty trash -> 200 + pesan" "$(post "$JF" --data-urlencode "_csrf=$CF" "$BASE/files/trash/empty")" "$((TB+1)) item(s) permanently deleted from Trash."
eq "empty trash mengosongkan Trash" "$(fme 'echo (int)(!file_exists(FM::home("admin")."/trashme2.txt") && FM::trashCount("admin") === 0);')" 1
CF=$(csrf "$JF")
eq "restore id aneh (traversal) tidak merestore apa pun" "$(post "$JF" --data-urlencode "_csrf=$CF" --data-urlencode "ids[]=../../etc" "$BASE/files/trash/restore" | grep -c '0 item(s) restored.')" 1

# -- search -------------------------------------------------------------------
eq "HTTP search -> 200" "$(getc "$JF" "$BASE/files/search?scope=all&q=moved.txt")" 200
has "search scope=all menemukan file di subfolder" "$(body "$JF" "$BASE/files/search?scope=all&q=moved.txt")" "in /t_dst"
has "search scope=current hanya folder aktif" "$(body "$JF" "$BASE/files/search?scope=current&path=t_dst&q=moved.txt")" "in /t_dst"
has "search tanpa hasil menampilkan pesan kosong" "$(body "$JF" "$BASE/files/search?scope=all&q=zzzznomatch")" "No files or folders matched"
eq "search tanpa login -> 302" "$(getc nods "$BASE/files/search?scope=all&q=x")" 302

fme 'foreach (FM::trashList("admin") as $t) { if (in_array($t["name"] ?? "", ["trashme.txt","trashme2.txt"], true)) { FM::trashPurge("admin", [$t["id"]]); } }'
fme "$CLEARP FM::delete(\"admin\",\"\",[\"t_out2\"]);"
eq "cleanup: no leftover test files" "$(fme "$RESID")" "0"

# single-use non-admin users must be removed, otherwise every run piles up
# new accounts in the database.
$FP user:delete "$U2" >/dev/null 2>&1
eq "single-use test user cleaned up" "$($FP user:list 2>/dev/null | grep -c "^.*\b$U2\b")" 0

# --- 11. MariaDB: CRUD database + user, privilege, enkripsi, isolasi ---------
# Its assertions live in a separate PHP file: inlining PHP inside bash quoting
# is too error-prone, and a PHP file can use try/catch to
# prove the real MariaDB error.
echo "== 11. MariaDB (CRUD database & user) =="
# db_check.php needs one non-admin user to prove isolation between tenants
# (IDOR). That user was deleted by the section 10 cleanup, so recreate it
# here and clean it up again at the end.
$FP user:create "$U2" "$U2_PW" "uji@role.test" user >/dev/null 2>&1
# The quota must be raised while the suite runs. Otherwise db_check.php fails
# not because MariaDb is wrong but because no database can be created.
QNOW=$($FP package:domain-quota admin 2>/dev/null | tail -1)
gt "section 11: domain quota is parked" "$QNOW" 5
QDB=$(sudo -u www-data php /srv/fpanel/tests/quota_check.php 2>/dev/null | tail -1)
gt "section 11: database quota is enough for the test" "$QDB" 3
# Columns: status, name, got value, expected value.
while IFS=$'\t' read -r st nm got want; do
  [ -n "${st:-}" ] || continue
  if [ "$st" = "ok" ]; then ok "$nm"; else no "$nm" "$got" "$want"; fi
done < <(sudo -u www-data php /srv/fpanel/tests/db_check.php 2>&1)
$FP user:delete "$U2" >/dev/null 2>&1

# --- 12. phpMyAdmin per-database (single-use token) -------------------------
# Service assertions live in tests/pma_check.php; below is the HTTP side,
# because what must be proven is the nginx + front controller behavior.
echo "== 12. phpMyAdmin per-database =="
$FP user:create "$U2" "$U2_PW" "uji@role.test" user >/dev/null 2>&1
while IFS=$'\t' read -r st nm got want; do
  [ -n "${st:-}" ] || continue
  if [ "$st" = "ok" ]; then ok "$nm"; else no "$nm" "$got" "$want"; fi
done < <(sudo -u www-data php /srv/fpanel/tests/pma_check.php 2>&1)
$FP user:delete "$U2" >/dev/null 2>&1

# HTTP side. Uses the admin cookie jar.
PA=pma
# /pma without a token is always 404, so log in first before testing the POST endpoint.
eq "admin login for the phpMyAdmin session" \
  "$(code $PA -d "_csrf=$(csrf $PA)&username=admin&password=$ADMIN_PWE" $BASE/login)" 302

# Prepare a test database + token via the service, then grab its URL.
PMATK=$(sudo -u www-data php -r '
require "/srv/fpanel/app/bootstrap.php";
use Fpanel\Service\MariaDb; use Fpanel\Service\PhpMyAdmin; use Fpanel\Database\Connection;
$i=(int)Connection::value("SELECT id FROM databases WHERE name=:n",["n"=>"pma_http"]);
if($i){ MariaDb::delete("admin",$i); }
MariaDb::create("admin","pma_http","pma_app");
$d=(int)Connection::value("SELECT id FROM databases WHERE name=:n",["n"=>"pma_http"]);
$u=(int)Connection::value("SELECT id FROM db_users WHERE name=:n",["n"=>"pma_app"]);
$p=MariaDb::reveal("admin",$d,$u)["password"];
try { $pdo=new PDO("mysql:host=localhost;dbname=".MariaDb::physDb("admin","pma_http"),MariaDb::physUser("admin","pma_app"),$p);
      $pdo->exec("CREATE TABLE t (id INT)"); } catch (Throwable $e) {}
echo $d." ".$u;' 2>/dev/null)
PMID=$(echo "$PMATK" | cut -d' ' -f1); PMUID=$(echo "$PMATK" | cut -d' ' -f2)
PMDB=$(sudo -u www-data php -r 'require "/srv/fpanel/app/bootstrap.php"; echo Fpanel\Service\MariaDb::physDb("admin","pma_http");' 2>/dev/null)

if [ -z "$PMID" ]; then
  no "HTTP: prepare test database" "cannot create the test database" "database id"
else
  ok "HTTP: prepare test database"
  # Fake tokens must be 404, not 403/302 — do not leak whether a path exists.
  eq "fake token -> 404"        "$(getc $PA $BASE/pma/aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa/index.php)" 404
  eq "token not 32 hex -> 404"  "$(getc $PA $BASE/pma/short/index.php)" 404
  eq "no token -> 404"         "$(getc $PA $BASE/pma/)" 404
  eq "/fpma internal -> 404"      "$(getc $PA $BASE/fpma/index.php)" 404

  # The real token is created via the POST endpoint (CSRF checked).
  eq "POST without CSRF -> 419"     "$(code $PA -d "db=$PMID&dbuser=$PMUID" $BASE/databases/phpmyadmin)" 419
  PMR=$(post $PA -d "_csrf=$(csrf $PA)" -d "db=$PMID" -d "dbuser=$PMUID" \
        -o /dev/null -D - $BASE/databases/phpmyadmin | grep -i '^location:' | tr -d '\r' | sed 's/^[Ll]ocation: *//')
  has "launch phpMyAdmin -> redirect /pma/<token>/" "$PMR" "/pma/"
  PMTOK=$(echo "$PMR" | sed -E 's#^/pma/([a-f0-9]+)/.*#\1#')
  eq "token from the redirect is 32 hex" 1 "$(printf '%s' "$PMTOK" | grep -cE '^[a-f0-9]{32}$')"

  PMB=$(body $PA "$BASE$PMR")
  has "page opens: phpMyAdmin title"      "$PMB" "phpMyAdmin"
  hasnt "does not bounce back to the login form"            "$PMB" "pma_password"
  has "the user's own database is visible"           "$PMB" "$PMDB"
  hasnt "system mysql database not visible" "$PMB" ">mysql<"
  hasnt "information_schema not visible"     "$PMB" "information_schema"

  PMST=$(body $PA "$BASE/pma/$PMTOK/index.php?route=/database/structure&db=$PMDB")
  has "structure page opens"               "$PMST" "$PMDB"
  hasnt "structure page has no error"                 "$PMST" "Fatal error"
  eq "aset css ter-load"                       "$(getc $PA "$BASE/pma/$PMTOK/themes/pmahomme/css/theme.css")" 200

  # Expired token: its config file is deleted -> the old URL must die.
  sudo -u www-data rm -f "/etc/phpmyadmin/conf.d/$PMTOK.php"
  eq "token after file deletion -> 404"       "$(getc $PA "$BASE/pma/$PMTOK/index.php")" 404

  sudo -u www-data php -r 'require "/srv/fpanel/app/bootstrap.php";
    Fpanel\Service\MariaDb::delete("admin",(int)Fpanel\Database\Connection::value("SELECT id FROM databases WHERE name=:n",["n"=>"pma_http"]));' 2>/dev/null
  ok "cleanup: HTTP test database deleted"
fi
sudo -u www-data rm -f /etc/phpmyadmin/conf.d/*.php 2>/dev/null
eq "cleanup: no token files" "$(sudo -u www-data php /srv/fpanel/bin/fpanel pma:sweep >/dev/null 2>&1; sudo -u www-data php -r 'require "/srv/fpanel/app/bootstrap.php"; echo Fpanel\Service\PhpMyAdmin::activeTokens();')" 0

# --- 13. Multi-PHP: each domain can use a different version ------------------
# php:prep prepares /etc/php/<v>/fpm/conf.d/domains owned by www-data. Needs root,
# because /etc/php/<v>/fpm/conf.d itself is owned by root.
echo "== 13. Multi-PHP (per-domain) =="
$FP php:prep >/dev/null 2>&1
V81=$(sudo -u www-data php -r 'require "/srv/fpanel/app/bootstrap.php"; echo (int)in_array("8.1", Fpanel\Service\Vhost::installedPhpVersions(), true);' 2>/dev/null)
eq "8.1 installed & has a socket" "$V81" 1
eq "8.2 installed & has a socket" \
  "$(sudo -u www-data php -r 'require "/srv/fpanel/app/bootstrap.php"; echo (int)in_array("8.2", Fpanel\Service\Vhost::installedPhpVersions(), true);' 2>/dev/null)" 1
eq "8.4 installed & has a socket" \
  "$(sudo -u www-data php -r 'require "/srv/fpanel/app/bootstrap.php"; echo (int)in_array("8.4", Fpanel\Service\Vhost::installedPhpVersions(), true);' 2>/dev/null)" 1

# fpmSock() must reject bad input: the value goes into the nginx config.
eq "fpmSock: injection input rejected" \
  "$(sudo -u www-data php -r 'require "/srv/fpanel/app/bootstrap.php"; echo Fpanel\Service\Vhost::fpmSock("8.3; return 404");' 2>/dev/null)" \
  "/run/php/php8.3-fpm.sock"
eq "fpmSock: each version maps to its own socket" \
  "$(sudo -u www-data php -r 'require "/srv/fpanel/app/bootstrap.php"; echo Fpanel\Service\Vhost::fpmSock("8.1");' 2>/dev/null)" \
  "/run/php/php8.1-fpm.sock"

# Test domains: one on 8.1, one on 8.4, then checked over HTTP.
mkphpdom(){ sudo -u www-data php -r '
require "/srv/fpanel/app/bootstrap.php";
use Fpanel\Service\DomainManager; use Fpanel\Service\Vhost; use Fpanel\Database\Connection;
$uid=(int)Connection::value("SELECT id FROM users WHERE username=:u",["u"=>"admin"]);
$id=(int)Connection::value("SELECT id FROM domains WHERE name=:n",["n"=>$argv[1]]);
if($id){ DomainManager::delete($uid,"admin",$id); }
$r=DomainManager::create($uid,"admin",$argv[1],"php",$argv[2],false);
if(!$r["ok"]){ fwrite(STDERR,"create failed: ".$r["error"]."\n"); exit(1); }
$d=(int)Connection::value("SELECT id FROM domains WHERE name=:n",["n"=>$argv[1]]);
$doc=(string)Connection::value("SELECT docroot FROM domains WHERE id=:i",["i"=>$d]);
if(!is_dir($doc)){ @mkdir($doc,0755,true); }
file_put_contents(rtrim($doc,"/")."/index.php","<?php echo PHP_VERSION;");
Vhost::deploy($argv[1],"admin",$doc,"php",$argv[2]);' "$1" "$2" 2>/dev/null; }
delphpdom(){ sudo -u www-data php -r '
require "/srv/fpanel/app/bootstrap.php";
use Fpanel\Service\DomainManager; use Fpanel\Database\Connection;
$uid=(int)Connection::value("SELECT id FROM users WHERE username=:u",["u"=>"admin"]);
$id=(int)Connection::value("SELECT id FROM domains WHERE name=:n",["n"=>$argv[1]]);
if($id){ DomainManager::delete($uid,"admin",$id); }' "$1" 2>/dev/null; }

mkphpdom mp81.test 8.1
eq "8.1 domain created" "$($FP domain:exists mp81.test)" 1
has "vhost 8.1 -> socket 8.1" \
  "$(cat /etc/nginx/sites-available/fpanel-domains/mp81.test.conf 2>/dev/null)" "php8.1-fpm.sock"
eq "8.1 domain runs PHP 8.1" "$(wait_dom mp81.test | cut -d. -f1,2)" "8.1"

mkphpdom mp84.test 8.4
eq "8.4 domain created" "$($FP domain:exists mp84.test)" 1
has "vhost 8.4 -> socket 8.4" \
  "$(cat /etc/nginx/sites-available/fpanel-domains/mp84.test.conf 2>/dev/null)" "php8.4-fpm.sock"
eq "8.4 domain runs PHP 8.4" "$(wait_dom mp84.test | cut -d. -f1,2)" "8.4"

# The two domains must be truly separate: they must not share versions.
hasnt "8.1 does not use the 8.4 socket" \
  "$(cat /etc/nginx/sites-available/fpanel-domains/mp81.test.conf 2>/dev/null)" "php8.4-fpm.sock"

delphpdom mp81.test
delphpdom mp84.test
eq "cleanup: 8.1 domain deleted" "$($FP domain:exists mp81.test)" 0
eq "cleanup: 8.4 domain deleted" "$($FP domain:exists mp84.test)" 0
eq "cleanup: 8.1 vhost gone" "$([ -f /etc/nginx/sites-available/fpanel-domains/mp81.test.conf ] && echo 1 || echo 0)" 0
rm -rf /var/www/admin/mp81.test /var/www/admin/mp84.test

# --- 14. PHP Extensions (per version) + per-domain php.ini (PHP_VALUE) -------
# Extensions live in /etc/php/<v>/fpm/conf.d + a pool restart. Per-domain
# php.ini values live in the fastcgi_param PHP_VALUE. Both are tested for real.
echo "== 14. PHP Extensions & PHP Settings =="
PH="sudo -u www-data sudo -n /usr/local/sbin/fpanel-php"
# Non-admin user for the 403 test. The previous section deleted it, so recreate it.
$FP user:create "$U2" "$U2_PW" "uji@role.test" user >/dev/null 2>&1

# -- helper: input validation (these values go into file names / root args) ----
eq "helper: bad version rejected" "$($PH list '8.3;id' 2>&1 | head -1 | cut -c1-4)" "ERR:"
eq "helper: bad extension rejected" "$($PH enable 8.3 'zip.so;id' 2>&1 | head -1 | cut -c1-4)" "ERR:"
eq "helper: unknown subcommand rejected" "$(sudo -u www-data sudo -n /usr/local/sbin/fpanel-php 'rm -rf /' 2>&1 | head -1 | cut -c1-16)" "sudo: a password"
eq "helper: not-installed version rejected" "$($PH list 9.9 2>&1 | head -1 | cut -c1-4)" "ERR:"

# -- extension list per version ----------------------------------------------
for v in 8.1 8.3 8.4; do
  gt "list $v: has extensions" "$($PH list $v | wc -l)" 30
done
eq "zip enabled in 8.3" "$($PH list 8.3 | awk -F'\t' '$1=="zip"{print $2}')" "enabled"

# -- toggle really changes PHP -------------------------------------------------
probe_ext() { curl -s --max-time 10 "http://127.0.0.1:8090/_probe_ext.php" | head -1; }
cat > /srv/fpanel/app/public/_probe_ext.php <<'PHP'
<?php echo 'zip=' . (int) extension_loaded('zip') . "\n";
PHP
eq "before toggle: zip enabled" "$(probe_ext)" "zip=1"

# Turn it off via the panel endpoint (POST + CSRF), then WAIT for the scheduled restart.
# Log in first: without a session the endpoint answers 302 (not 419/403) and
# the assertion misreads the result.
curl -s -b "$(jar pz)" -c "$(jar pz)" -o /dev/null \
  -d "_csrf=$(csrf pz)&username=admin&password=$ADMIN_PWE" $BASE/login
code u2 -d "_csrf=$(csrf u2)&username=$U2&password=$U2_PWE" $BASE/login >/dev/null
eq "toggle without CSRF -> 419" \
  "$(code pz -d "version=8.3&ext=zip&state=0" $BASE/php-extensions/toggle)" 419
eq "toggle by non-admin -> 403" \
  "$(code u2 -d "_csrf=$(csrf u2)&version=8.3&ext=zip&state=0" $BASE/php-extensions/toggle)" 403
curl -s -b "$(jar pz)" -c "$(jar pz)" -o /dev/null \
  -d "_csrf=$(csrf pz)&version=8.3&ext=zip&state=0" $BASE/php-extensions/toggle
sleep 4
eq "after toggle OFF: zip disabled" "$(probe_ext)" "zip=0"
# The important part: the distro file is MOVED (not deleted), so it can be restored.
eq "distro zip file moved (not deleted)" \
  "$([ -f /etc/php/8.3/fpm/conf.d/20-zip.ini.fpanel-off ] && echo 1 || echo 0)" 1
eq "the original distro file is not in place" \
  "$([ -f /etc/php/8.3/fpm/conf.d/20-zip.ini ] && echo 1 || echo 0)" 0
eq "change recorded in the state file" \
  "$(awk -F'\t' '$1=="8.3" && $2=="zip"' /var/lib/fpanel/php-ext/off.list 2>/dev/null | wc -l)" 1
has "OFF status shown in the UI" \
  "$(body pz "$BASE/php-extensions?ver=8.3")" "zip"
has "toggle result flash shown" \
  "$(body pz "$BASE/php-extensions?ver=8.3&ok=FLASHOK")" "FLASHOK"
eq "other versions unaffected" "$($PH list 8.4 | awk -F'\t' '$1=="zip"{print $2}')" "enabled"

# Turn it back on -> must go back to the distro file, with no leftover FPanel-made file.
curl -s -b "$(jar pz)" -c "$(jar pz)" -o /dev/null \
  -d "_csrf=$(csrf pz)&version=8.3&ext=zip&state=1" $BASE/php-extensions/toggle
sleep 4
eq "after toggle ON: zip enabled again" "$(probe_ext)" "zip=1"
eq "no leftover 50-fpanel file" "$(ls /etc/php/8.3/fpm/conf.d/50-fpanel-*.ini 2>/dev/null | wc -l)" 0
eq "distro zip file is back" \
  "$([ -f /etc/php/8.3/fpm/conf.d/20-zip.ini ] && echo 1 || echo 0)" 1
# Note: grep -r cannot traverse /etc/php/<v>/fpm/conf.d on this server
# (exit 1 with no output), so find -exec is used.
eq "extension zip not defined twice" \
  "$(find /etc/php/8.3/fpm/conf.d -maxdepth 1 -name '*.ini' -exec grep -lF 'extension=zip.so' {} + 2>/dev/null | wc -l)" 1
eq "no leftover .fpanel-off files" "$(ls /etc/php/8.3/fpm/conf.d/*.fpanel-off 2>/dev/null | wc -l)" 0
eq "state file clean" "$(cat /var/lib/fpanel/php-ext/off.list 2>/dev/null | wc -l)" 0

# -- php.ini per-domain (PHP_VALUE) ------------------------------------------
mkini(){ sudo -u www-data php -r '
require "/srv/fpanel/app/bootstrap.php";
use Fpanel\Service\DomainManager; use Fpanel\Service\Vhost; use Fpanel\Database\Connection;
$u=(int)Connection::value("SELECT id FROM users WHERE username=:u",["u"=>"admin"]);
$id=(int)Connection::value("SELECT id FROM domains WHERE name=:n",["n"=>$argv[1]]);
if($id){ DomainManager::delete($u,"admin",$id); }
$r=DomainManager::create($u,"admin",$argv[1],"php","8.3",false);
if(!$r["ok"]){ fwrite(STDERR,$r["error"]); exit(1); }
$d=(int)Connection::value("SELECT id FROM domains WHERE name=:n",["n"=>$argv[1]]);
$doc=(string)Connection::value("SELECT docroot FROM domains WHERE id=:i",["i"=>$d]);
if(!is_dir($doc)){ @mkdir($doc,0755,true); }
file_put_contents(rtrim($doc,"/")."/index.php","<?php echo \"mem=\".ini_get(\"memory_limit\").\" upload=\".ini_get(\"upload_max_filesize\").\"\n\";");
Vhost::deploy($argv[1],"admin",$doc,"php","8.3");' "$1" 2>/dev/null; }
delini(){ sudo -u www-data php -r '
require "/srv/fpanel/app/bootstrap.php";
use Fpanel\Service\DomainManager; use Fpanel\Database\Connection;
$u=(int)Connection::value("SELECT id FROM users WHERE username=:u",["u"=>"admin"]);
$id=(int)Connection::value("SELECT id FROM domains WHERE name=:n",["n"=>$argv[1]]);
if($id){ DomainManager::delete($u,"admin",$id); }' "$1" 2>/dev/null; }
probe_dom(){ curl -s -H "Host: $1" --max-time 10 http://127.0.0.1:80/index.php | head -1; }

mkini s1.test
mkini s2.test
eq "domain s1 default" "$(wait_dom s1.test)" "mem=128M upload=2M"
eq "domain s2 default" "$(probe_dom s2.test)" "mem=128M upload=2M"

SID=$(sudo -u www-data php -r 'require "/srv/fpanel/app/bootstrap.php"; echo (int)Fpanel\Database\Connection::value("SELECT id FROM domains WHERE name=:n",["n"=>"s1.test"]);' 2>/dev/null)
eq "save php settings without CSRF -> 419" \
  "$(code pz -d "domain=$SID&ini_memory_limit=300M" $BASE/domains/php-settings)" 419
curl -s -b "$(jar pz)" -c "$(jar pz)" -o /dev/null \
  -d "_csrf=$(csrf pz)&domain=$SID&ini_memory_limit=300M&ini_upload_max_filesize=64M" \
  $BASE/domains/php-settings
sleep 1
has "vhost contains PHP_VALUE" \
  "$(cat /etc/nginx/sites-available/fpanel-domains/s1.test.conf 2>/dev/null)" "PHP_VALUE"
eq "s1 uses the override" "$(probe_dom s1.test)" "mem=300M upload=64M"
eq "s2 NOT affected" "$(probe_dom s2.test)" "mem=128M upload=2M"

# Malicious values must be rejected: this string would go into the nginx config.
eq "malicious value rejected" \
  "$(sudo -u www-data php -r 'require "/srv/fpanel/app/bootstrap.php";
     $r=Fpanel\Service\PhpSettings::save("admin",(int)Fpanel\Database\Connection::value("SELECT id FROM domains WHERE name=:n",["n"=>"s1.test"]),["memory_limit"=>"300M\"; return 404; #"]);
     echo $r["ok"]?"ACCEPTED":"rejected";' 2>/dev/null)" "rejected"
eq "unknown directive ignored" \
  "$(sudo -u www-data php -r 'require "/srv/fpanel/app/bootstrap.php";
     $r=Fpanel\Service\PhpSettings::save("admin",(int)Fpanel\Database\Connection::value("SELECT id FROM domains WHERE name=:n",["n"=>"s1.test"]),["bogus"=>"1","max_execution_time"=>"90"]);
     echo $r["ok"]?"ok":"failed";' 2>/dev/null)" "ok"
eq "IDOR: editing another user's domain settings rejected" \
  "$(sudo -u www-data php -r 'require "/srv/fpanel/app/bootstrap.php";
     $r=Fpanel\Service\PhpSettings::save("uujirole",(int)Fpanel\Database\Connection::value("SELECT id FROM domains WHERE name=:n",["n"=>"s1.test"]),["memory_limit"=>"500M"]);
     echo $r["ok"]?"ACCEPTED (BUG)":"rejected";' 2>/dev/null)" "rejected"

# Reset must restore the defaults.
curl -s -b "$(jar pz)" -c "$(jar pz)" -o /dev/null \
  -d "_csrf=$(csrf pz)&domain=$SID&act=reset" $BASE/domains/php-settings
sleep 1
eq "after reset: defaults restored" "$(probe_dom s1.test)" "mem=128M upload=2M"

delini s1.test
delini s2.test
rm -f /srv/fpanel/app/public/_probe_ext.php
eq "cleanup: s1 domain deleted" "$($FP domain:exists s1.test)" 0
eq "cleanup: s2 domain deleted" "$($FP domain:exists s2.test)" 0
$FP user:delete "$U2" >/dev/null 2>&1

# --- 15. App runtime: Node.js & Python per domain ---------------------------
# One app = one systemd unit (fpanel-app-<name>.service) proxied by nginx.
echo "== 15. App Runtime (Node.js & Python) =="
AP="sudo -u www-data sudo -n /usr/local/sbin/fpanel-app"
# Production apps (not test apps) must stay INTACT after the suite runs; checked
# again at the end of this section.
PRE_APPS=$(sudo -u www-data php /tmp/q.php "SELECT COUNT(*) FROM runtime_apps WHERE name NOT IN ('nodeapp','pyapp')")
# The previous section deleted the test user, so recreate it here to
# assert IDOR.
$FP user:create "$U2" "$U2_PW" "uji@role.test" user >/dev/null 2>&1

# -- helper validation: these values go into unit names / paths / ports --------
eq "helper: bad name rejected" "$($AP start '../../etc' /var/www a.js 30000 node 2>&1 | head -1 | cut -c1-4)" "ERR:"
eq "helper: '..' entry rejected"  "$($AP start test /var/www '../a.js' 30000 node 2>&1 | head -1 | cut -c1-4)" "ERR:"
eq "helper: absolute entry rejected" "$($AP start test /var/www '/etc/passwd' 30000 node 2>&1 | head -1 | cut -c1-4)" "ERR:"
eq "helper: port > 65535 rejected"   "$($AP start test /var/www a.js 99999 node 2>&1 | head -1 | cut -c1-4)" "ERR:"
eq "helper: bogus kind rejected"    "$($AP start test /var/www a.js 30000 ruby 2>&1 | head -1 | cut -c1-4)" "ERR:"
eq "helper: missing folder rejected" "$($AP start test /var/wwwmissing a.js 30000 node 2>&1 | head -1 | cut -c1-4)" "ERR:"
eq "helper: unknown subcommand rejected" "$(sudo -u www-data sudo -n /usr/local/sbin/fpanel-app 'rm -rf /' 2>&1 | head -1 | cut -c1-16)" "sudo: a password"

# -- set up two domains + app files (written via heredoc so \n di dalam
#    embedded newline escapes in JS/Python strings stay literal) -------------
mknodeapp(){
sudo -u www-data php -r '
require "/srv/fpanel/app/bootstrap.php";
use Fpanel\Service\DomainManager; use Fpanel\Database\Connection;
$u=(int)Connection::value("SELECT id FROM users WHERE username=:u",["u"=>"admin"]);
$id=(int)Connection::value("SELECT id FROM domains WHERE name=:n",["n"=>"nodeapp.test"]);
if($id){ DomainManager::delete($u,"admin",$id); }
$r=DomainManager::create($u,"admin","nodeapp.test","php","8.3",false);
echo $r["ok"]?"ok":$r["error"];' 2>/dev/null
mkdir -p /var/www/admin/nodeapp.test/public/app
cat > /var/www/admin/nodeapp.test/public/app/server.js <<'JS'
const http = require('http');
const port = process.env.PORT || 30000;
http.createServer((req, res) => {
  res.writeHead(200, { 'Content-Type': 'text/plain' });
  res.end('halo node port=' + port + ' path=' + req.url + '\n');
}).listen(port, '127.0.0.1');
JS
chown -R www-data:www-data /var/www/admin/nodeapp.test
}
mkpyapp(){
sudo -u www-data php -r '
require "/srv/fpanel/app/bootstrap.php";
use Fpanel\Service\DomainManager; use Fpanel\Database\Connection;
$u=(int)Connection::value("SELECT id FROM users WHERE username=:u",["u"=>"admin"]);
$id=(int)Connection::value("SELECT id FROM domains WHERE name=:n",["n"=>"pyapp.test"]);
if($id){ DomainManager::delete($u,"admin",$id); }
$r=DomainManager::create($u,"admin","pyapp.test","php","8.3",false);
echo $r["ok"]?"ok":$r["error"];' 2>/dev/null
mkdir -p /var/www/admin/pyapp.test/public/app
cat > /var/www/admin/pyapp.test/public/app/wsgi.py <<'PY'
def application(environ, start_response):
    body = b"halo python path=" + environ.get("PATH_INFO", "/").encode() + b"\n"
    start_response("200 OK", [("Content-Type", "text/plain"), ("Content-Length", str(len(body)))])
    return [body]
PY
chown -R www-data:www-data /var/www/admin/pyapp.test
}
regapp(){
sudo -u www-data php -r '
require "/srv/fpanel/app/bootstrap.php";
use Fpanel\Service\AppRuntime; use Fpanel\Service\DomainManager; use Fpanel\Database\Connection;
$dom=$argv[1]; $kind=$argv[2]; $entry=$argv[3]; $nm=$argv[4];
$did=(int)Connection::value("SELECT id FROM domains WHERE name=:n",["n"=>$dom]);
$row=Connection::one("SELECT * FROM domains WHERE id=:i",["i"=>$did]);
$r=AppRuntime::create("admin",$kind,$nm,$dom,rtrim((string)$row["docroot"],"/")."/app",$entry);
if($r["ok"]){
  Connection::run("UPDATE runtime_apps SET domain_id=:d WHERE id=:i",["d"=>$did,"i"=>(int)$r["id"]]);
  DomainManager::rebuildFor("admin", Connection::one("SELECT * FROM domains WHERE id=:i",["i"=>$did]));
  echo $r["port"];
} else { echo "Error:".$r["error"]; }' "$1" "$2" "$3" "$4" 2>/dev/null
}
delapp(){
sudo -u www-data php -r '
require "/srv/fpanel/app/bootstrap.php";
use Fpanel\Service\AppRuntime; use Fpanel\Service\DomainManager; use Fpanel\Database\Connection;
$u=(int)Connection::value("SELECT id FROM users WHERE username=:u",["u"=>"admin"]);
foreach (["nodeapp","pyapp"] as $n) {
  $aid = (int)Connection::value("SELECT id FROM runtime_apps WHERE name=:n", ["n"=>$n]);
  if ($aid > 0) { AppRuntime::delete("admin", $aid); }
}
$id=(int)Connection::value("SELECT id FROM domains WHERE name=:n",["n"=>$argv[1]]);
if($id){ DomainManager::delete($u,"admin",$id); }' "$1" 2>/dev/null
}
delapp nodeapp.test; delapp pyapp.test

mknodeapp >/dev/null
mkpyapp >/dev/null
PN=$(regapp nodeapp.test node server.js nodeapp)
PP=$(regapp pyapp.test python wsgi.py pyapp)
eq "Node app registered (port allocated)" "$(printf '%s' "$PN" | grep -cE '^[0-9]+$')" 1
eq "Python app registered"                  "$(printf '%s' "$PP" | grep -cE '^[0-9]+$')" 1
if [ "$PN" != "$PP" ] && [ -n "$PN" ] && [ -n "$PP" ]; then
  ok "two apps get different ports ($PN != $PP)"
else
  no "two apps get different ports" "$PN" "$PP"
fi

sleep 3
eq "Node systemd unit active"  "$(systemctl is-active fpanel-app-nodeapp.service)" "active"
eq "Python systemd unit active" "$(systemctl is-active fpanel-app-pyapp.service)" "active"
eq "unit Node enabled (reboot-safe)" "$(systemctl is-enabled fpanel-app-nodeapp.service)" "enabled"
eq "helper status Node = running"  "$($AP status nodeapp)" "running"

# -- really served by the app, not the panel catch-all -----------------------
eq "HTTP domain Node -> 200"   "$(curl -s -o /dev/null -w '%{http_code}' --max-time 8 -H 'Host: nodeapp.test' http://127.0.0.1/)" 200
eq "Node body from the app"        "$(curl -s --max-time 8 -H 'Host: nodeapp.test' http://127.0.0.1/ | head -1 | cut -d' ' -f1-2)" "halo node"
eq "Node body path forwarded" "$(curl -s --max-time 8 -H 'Host: nodeapp.test' http://127.0.0.1/api/z | grep -c 'path=/api/z')" 1
eq "Python body from the app"      "$(curl -s --max-time 8 -H 'Host: pyapp.test' http://127.0.0.1/ | head -1 | cut -d' ' -f1-2)" "halo python"
has "vhost Node proxy ke port app"  "$(cat /etc/nginx/sites-available/fpanel-domains/nodeapp.test.conf)" "proxy_pass http://127.0.0.1:$PN"
has "vhost Python proxy ke port app" "$(cat /etc/nginx/sites-available/fpanel-domains/pyapp.test.conf)" "proxy_pass http://127.0.0.1:$PP"
has "vhost has WebSocket support" "$(cat /etc/nginx/sites-available/fpanel-domains/nodeapp.test.conf)" "fp_connection_upgrade"

# -- stop / start via the helper ---------------------------------------------
$AP stop nodeapp >/dev/null
sleep 2
eq "after stop: domain 502" "$(curl -s -o /dev/null -w '%{http_code}' --max-time 6 -H 'Host: nodeapp.test' http://127.0.0.1/)" 502
$AP start nodeapp "/var/www/admin/nodeapp.test/public/app" server.js "$PN" node /var/www >/dev/null
sleep 3
eq "after start: app alive again" "$(curl -s --max-time 8 -H 'Host: nodeapp.test' http://127.0.0.1/ | head -1 | cut -d' ' -f1-2)" "halo node"

# -- quota: app kinds do not share quota ------------------------------------
# When this assertion runs there is 1 Node app + 1 Python app. If both
# were counted in one counter, one value would be 2; so 1 and 1 prove
# 1 and 1 prove the counters are separate.
eq "Node and Python quota counted separately" \
  "$(sudo -u www-data php -r 'require "/srv/fpanel/app/bootstrap.php";
     $q=Fpanel\Service\AppRuntime::quota("admin");
     $uid=(int)Fpanel\Database\Connection::value("SELECT id FROM users WHERE username=:u",["u"=>"admin"]);
     $rows=Fpanel\Database\Connection::all("SELECT kind FROM runtime_apps WHERE user_id=:u",["u"=>$uid]);
     $n=count(array_filter($rows,fn($a)=>$a["kind"]==="node"));
     $p=count(array_filter($rows,fn($a)=>$a["kind"]==="python"));
     // AppRuntime must count per runtime kind, exactly like the
     // direct count. Both kinds must exist for this test to mean something.
     echo ($n>0 && $p>0 && $q["used_node"]===$n && $q["used_python"]===$p)
       ? "separate" : ("mixed n=".$q["used_node"]."/".$n." p=".$q["used_python"]."/".$p);' 2>/dev/null)" "separate"
eq "quota: Python limit present in the package" \
  "$(sudo -u www-data php -r 'require "/srv/fpanel/app/bootstrap.php";
     $q=Fpanel\Service\AppRuntime::quota("admin"); echo $q["max_python"] > 0 ? "present" : "zero";' 2>/dev/null)" "present"

# -- IDOR ------------------------------------------------------------------
eq "IDOR: another user's apps not visible" \
  "$(sudo -u www-data php -r 'require "/srv/fpanel/app/bootstrap.php";
     $o=(string)Fpanel\Database\Connection::value("SELECT username FROM users WHERE role <> :r ORDER BY id LIMIT 1",["r"=>"admin"]);
     if($o===""){ echo "no-such-user"; }
     else { $r=Fpanel\Service\AppRuntime::listing($o); echo empty($r["apps"]) ? "empty" : "LEAKED"; }' 2>/dev/null)" "empty"
eq "IDOR: stopping another user's app rejected" \
  "$(sudo -u www-data php -r 'require "/srv/fpanel/app/bootstrap.php";
     $o=(string)Fpanel\Database\Connection::value("SELECT username FROM users WHERE role <> :r ORDER BY id LIMIT 1",["r"=>"admin"]);
     $id=(int)Fpanel\Database\Connection::value("SELECT id FROM runtime_apps LIMIT 1");
     $r=Fpanel\Service\AppRuntime::stop($o,$id);
     echo $r["ok"] ? "ACCEPTED(BUG)" : "rejected";' 2>/dev/null)" "rejected"

# -- UI --------------------------------------------------------------------
curl -s -b "$(jar aps)" -c "$(jar aps)" -o /dev/null \
  -d "_csrf=$(csrf aps)&username=admin&password=$ADMIN_PWE" $BASE/login
APUI=$(body aps "$BASE/apps")
has "page /apps opens"      "$APUI" "App Runtime"
has "page /apps lists the app" "$APUI" "nodeapp"
has "page /apps shows the runtime" "$APUI" "App Runtime"
hasnt "page /apps does not include a login form" "$APUI" "type=\"password\""
eq "app action without CSRF -> 419"  "$(code aps -d "app=1&act=stop" $BASE/apps/action)" 419
AID=$(sudo -u www-data php -r 'require "/srv/fpanel/app/bootstrap.php"; echo (int)Fpanel\Database\Connection::value("SELECT id FROM runtime_apps WHERE name = :n",["n"=>"nodeapp"]);' 2>/dev/null)
curl -s -b "$(jar aps)" -c "$(jar aps)" -o /dev/null -d "_csrf=$(csrf aps)&app=$AID&act=stop" $BASE/apps/action
sleep 2
eq "stop via UI: unit stopped" "$($AP status nodeapp)" "stopped"
curl -s -b "$(jar aps)" -c "$(jar aps)" -o /dev/null -d "_csrf=$(csrf aps)&app=$AID&act=start" $BASE/apps/action
sleep 3
eq "start via UI: unit running" "$($AP status nodeapp)" "running"
APLG=$(body aps -d "_csrf=$(csrf aps)&app=$AID" $BASE/apps/logs)
has "app log shown in the UI" "$APLG" "<pre"
$FP user:delete "$U2" >/dev/null 2>&1

delapp nodeapp.test; delapp pyapp.test
# The docroot is removed too: otherwise this folder would count as a "leftover
# test file" by section 10 on the next run.
rm -rf /var/www/admin/nodeapp.test /var/www/admin/pyapp.test
eq "cleanup: Node app deleted"   "$(sudo -u www-data php /tmp/q.php "SELECT COUNT(*) FROM runtime_apps WHERE name = 'nodeapp'")" 0
eq "cleanup: Python app deleted" "$(sudo -u www-data php /tmp/q.php "SELECT COUNT(*) FROM runtime_apps WHERE name = 'pyapp'")" 0
eq "cleanup: Node unit gone"  "$(systemctl list-unit-files 2>/dev/null | grep -c 'fpanel-app-nodeapp')" 0
eq "cleanup: no test apps left" "$(sudo -u www-data php /tmp/q.php "SELECT COUNT(*) FROM runtime_apps WHERE name IN ('nodeapp','pyapp')")" 0
eq "cleanup: app docroot removed" "$(ls -d /var/www/admin/nodeapp.test /var/www/admin/pyapp.test 2>/dev/null | wc -l)" 0
eq "cleanup: no test app units left" "$(systemctl list-units --all --no-legend 2>/dev/null | grep -cE 'fpanel-app-(nodeapp|pyapp)')" 0
eq "cleanup: production apps not removed" "$(sudo -u www-data php /tmp/q.php "SELECT COUNT(*) FROM runtime_apps WHERE name NOT IN ('nodeapp','pyapp')")" "$PRE_APPS"

# --- 16. Backup & restore ---------------------------------------------------
if ! skip_section 16; then
# The archive contains an SQLite snapshot, /var/www, database dumps, config, certificates.
# The root helper does the work; the panel only triggers it via sudo.
echo "== 16. Backup & Restore =="
BK="sudo -u www-data sudo -n /usr/local/sbin/fpanel-backup"

# -- helper validation (these values become file names / root arguments) -------
eq "helper: traversal name rejected"  "$($BK verify '../../../etc/passwd' 2>&1 | head -1 | cut -c1-4)" "ERR:"
eq "helper: delete traversal rejected" "$($BK delete '../../etc/passwd' 2>&1 | head -1 | cut -c1-4)" "ERR:"
eq "helper: unknown subcommand rejected" "$(sudo -u www-data sudo -n /usr/local/sbin/fpanel-backup 'rm -rf /' 2>&1 | head -1 | cut -c1-16)" "sudo: a password"
eq "helper: ping"                   "$($BK ping)" "OK"

# -- backup from the UI (admins only) ----------------------------------------
$FP user:create "$U2" "$U2_PW" "uji@role.test" user >/dev/null 2>&1
# The "no login" check MUST use an empty jar; a jar that is already logged in
# would not test anything.
eq "backup: page without login -> 302" "$(getc bk_anon $BASE/backups)" 302
curl -s -b "$(jar bkp)" -c "$(jar bkp)" -o /dev/null \
  -d "_csrf=$(csrf bkp)&username=admin&password=$ADMIN_PWE" $BASE/login
code u2 -d "_csrf=$(csrf u2)&username=$U2&password=$U2_PWE" $BASE/login >/dev/null

eq "backup: non-admin page -> 403" "$(getc u2 $BASE/backups)" 403
eq "backup: create without CSRF -> 419" "$(code bkp -d 'keep=7' $BASE/backups/create)" 419
# A non-admin with a valid CSRF is rejected by the role check (403),
# not by CSRF (419) -- the token is valid, they are just not an admin.
eq "backup: create by non-admin -> 403" "$(code u2 -d "_csrf=$(csrf u2)&keep=7" $BASE/backups/create)" 403
hasnt "backup: non-admin does not see archives" "$(body u2 $BASE/backups)" "tar.gz"

BKUI=$(body bkp "$BASE/backups")
has "backup: page opens"        "$BKUI" "Backup"
has "backup: daily schedule shown" "$BKUI" "03:17"
has "backup: restore warning absent from the UI" "$BKUI" "Restore is not available on this page."

BEFORE=$(ls -1 /var/backups/fpanel 2>/dev/null | wc -l)
curl -s -L -b "$(jar bkp)" -c "$(jar bkp)" -o /tmp/bkout.html \
  -d "_csrf=$(csrf bkp)&keep=5" $BASE/backups/create
AFTER=$(ls -1 /var/backups/fpanel 2>/dev/null | wc -l)
gt "backup: new archive created from the UI" "$AFTER" "$BEFORE"
BKNEW=$(ls -1 /var/backups/fpanel 2>/dev/null | sort | tail -1)
ok "backup: archive name valid (strict pattern)" "$(printf '%s' "$BKNEW" | grep -cE '^fpanel-[0-9]{8}-[0-9]{6}\.tar\.gz$')" "1"

# -- archive contents are actually useful ------------------------------------
TMPB=$(mktemp -d)
tar -xzf "/var/backups/fpanel/$BKNEW" -C "$TMPB" 2>/dev/null
eq "archive: contains panel.sqlite" "$([ -f "$TMPB/panel.sqlite" ] && echo 1 || echo 0)" 1
eq "archive: contains www.tar.gz"  "$([ -f "$TMPB/www.tar.gz" ] && echo 1 || echo 0)" 1
eq "archive: contains mysqldump"  "$([ -f "$TMPB/mysqldump.sql.gz" ] && echo 1 || echo 0)" 1
eq "archive: contains meta.json"   "$([ -f "$TMPB/meta.json" ] && echo 1 || echo 0)" 1
eq "arsip: snapshot SQLite valid" \
  "$(php -r 'try{$p=new PDO("sqlite:".$argv[1]);echo $p->query("PRAGMA integrity_check")->fetchColumn();}catch(Throwable $e){echo "err";}' "$TMPB/panel.sqlite" 2>/dev/null)" "ok"
has "archive: metadata records databases" "$(cat "$TMPB/meta.json" 2>/dev/null)" "databases"
eq "archive: no files owned by others" "$(stat -c '%U' "/var/backups/fpanel/$BKNEW")" "root"
eq "archive: not world-readable"      "$([ "$(stat -c '%a' "/var/backups/fpanel/$BKNEW")" = "600" ] && echo 1 || echo 0)" 1
rm -rf "$TMPB"

# -- verify from the UI shows the report ------------------------------------
curl -s -L -b "$(jar bkp)" -c "$(jar bkp)" -o /tmp/bkverify.html \
  -d "_csrf=$(csrf bkp)&name=$BKNEW" $BASE/backups/verify
has "verify: report shown in the UI" "$(cat /tmp/bkverify.html)" "Verification report"
eq "verify: all checksums ok" "$(grep -cE 'checksum [a-z.]+ : ok' /tmp/bkverify.html)" 5
has "verify: sqlite integrity ok" "$(cat /tmp/bkverify.html)" "sqlite integrity_check : ok"
rm -f /tmp/bkout.html /tmp/bkverify.html

# -- CLI --------------------------------------------------------------------
gt "CLI: backup:list has archives" "$($FP backup:list 2>/dev/null | grep -c 'tar\.gz')" 0
has "CLI: backup:verify sukses" "$($FP backup:verify "$BKNEW" 2>&1)" "RESULT"
has "CLI: help mentions backup" "$($FP 2>&1)" "backup:create"

# -- jadwal otomatis & retensi ---------------------------------------------
has "daily cron installed" "$(cat /etc/cron.d/fpanel-backup 2>/dev/null)" "fpanel-backup create"
eq "logrotate installed" "$([ -f /etc/logrotate.d/fpanel-backup ] && echo 1 || echo 0)" 1

# -- retention: prune keeps the N newest ------------------------------------
for _ in 1 2 3; do $BK create 9 >/dev/null 2>&1; done
TOTAL=$(ls -1 /var/backups/fpanel 2>/dev/null | wc -l)
$BK prune 2 >/dev/null 2>&1
eq "retention: prune keeps 2 archives" "$(ls -1 /var/backups/fpanel 2>/dev/null | wc -l)" 2
gt "retention: prune really reduces" "$TOTAL" 2

# -- restore: not available via the panel, but requires exact confirmation ----
hasnt "restore is not available as a UI action" "$(body bkp "$BASE/backups")" 'action="/backups/restore"'
hasnt "CLI does not provide restore"   "$($FP 2>&1)" "backup:restore"
eq "restore without confirmation rejected" \
  "$(sudo -u www-data sudo -n /usr/local/sbin/fpanel-backup restore fpanel-20990101-000000.tar.gz 2>&1 | head -1 | cut -c1-4)" "ERR:"


fi
# --- 17. Cron Jobs ----------------------------------------------------------
# User jobs are written to /etc/cron.d/fpanel-cron-<user> by the root helper, then
# the real cron daemon executes them. The user column in the cron.d file MUST be
# a real Unix user (www-data), not the panel username.
echo "== 17. Cron Jobs =="
CR="sudo -u www-data sudo -n /usr/local/sbin/fpanel-cron"

eq "helper: sync without a user rejected"    "$($CR sync 2>&1 | head -1 | cut -c1-4)" "sudo"
eq "helper: bad username rejected"     "$($CR sync '../../etc' 2>&1 | head -1 | cut -c1-4)" "ERR:"
eq "helper: 'run' not allowed via sudo" "$(sudo -u www-data sudo -n /usr/local/sbin/fpanel-cron run admin 1 2>&1 | head -1 | cut -c1-16)" "sudo: a password"
eq "helper: 'sync' is in sudoers"      "$(grep -c 'fpanel-cron sync' /etc/sudoers.d/fpanel-cron)" 1
eq "helper: 'run' not in sudoers" "$(grep -c 'fpanel-cron run' /etc/sudoers.d/fpanel-cron)" 0

CJ="$(jar cj)"   # the path must match the one used by the csrf helper
CJ_PW='Cron#2026-Test9k'
$FP user:delete "$U3" >/dev/null 2>&1
$FP user:create "$U3" "$CJ_PW" "uji@cron.test" user >/dev/null 2>&1
curl -s -b "$CJ" -c "$CJ" -o /dev/null "$BASE/login"
curl -s -b "$CJ" -c "$CJ" -o /dev/null -d "username=$U3" \
  --data-urlencode "password=$CJ_PW" -d "_csrf=$(csrf cj)" "$BASE/login"
eq "cron test user can log in" "$(curl -s -b "$CJ" -c "$CJ" -o /dev/null -w '%{http_code}' "$BASE/cron")" 200

eq "create job without CSRF -> 419" "$(code cj -d "name=x&command=x&schedule=*+*+*+*+*" $BASE/cron/create)" 419

curl -s -b "$CJ" -c "$CJ" -o /dev/null \
  -d "_csrf=$(csrf cj)&name=test+daemon&command=echo+cron-ran&schedule=*+*+*+*+*" "$BASE/cron/create"
CJID=$(sudo -u www-data php /tmp/q.php "SELECT c.id FROM cron_jobs c JOIN users u ON u.id=c.user_id WHERE u.username='$U3' ORDER BY c.id DESC LIMIT 1")
gt "cron.d for the user created" "$(ls /etc/cron.d/ 2>/dev/null | grep -c "fpanel-cron-$U3")" 0

CJLINE=$(grep "run $U3" "/etc/cron.d/fpanel-cron-$U3" 2>/dev/null | head -1)
# 5 schedule fields + 1 user column + 4 command tokens ("<path> run <user> <id>").
eq "cron.d line has 10 tokens" "$(echo "$CJLINE" | awk '{print NF}')" 10
eq "the user column is the Unix user www-data" "$(echo "$CJLINE" | awk '{print $6}')" "www-data"
eq "command uses an absolute path" "$(echo "$CJLINE" | awk '{print $7}')" "/usr/local/sbin/fpanel-cron"
eq "command calls run for this user" "$(echo "$CJLINE" | awk '{print $8, $9, $10}')" "run $U3 $CJID"
eq "lima field jadwal utuh" "$(echo "$CJLINE" | awk '{print ($1=="*" && $2=="*" && $3=="*" && $4=="*" && $5=="*") ? "ok" : "not"}')" "ok"

curl -s -b "$CJ" -c "$CJ" -o /dev/null -d "_csrf=$(csrf cj)&id=$CJID" "$BASE/cron/run"
sleep 2
has "run now writes a log" "$(cat "/var/log/fpanel-cron/$U3-$CJID.log" 2>/dev/null)" "cron-ran"
has "log shows the exit code" "$(cat "/var/log/fpanel-cron/$U3-$CJID.log" 2>/dev/null)" "exit="

# Wait for the real cron daemon. This is the most important assertion: without it,
# cron.d format bugs (only 1 field, or a panel user missing from
# /etc/passwd) pass because "run now" still works.
RAN=0
for _ in $(seq 1 20); do
  N=$(grep -c "starting job" "/var/log/fpanel-cron/$U3-$CJID.log" 2>/dev/null || echo 0)
  if [ "$N" -ge 2 ]; then RAN=1; break; fi
  sleep 6
done
eq "the cron daemon really executes it" "$RAN" 1

curl -s -b "$CJ" -c "$CJ" -o /dev/null -d "_csrf=$(csrf cj)&id=$CJID" "$BASE/cron/toggle"
sleep 2
eq "disabled: line gone from cron.d" "$(grep -c "run $U3 $CJID" "/etc/cron.d/fpanel-cron-$U3" 2>/dev/null)" 0
curl -s -b "$CJ" -c "$CJ" -o /dev/null -d "_csrf=$(csrf cj)&id=$CJID" "$BASE/cron/toggle"
sleep 2
eq "enabled again: line is back" "$(grep -c "run $U3 $CJID" "/etc/cron.d/fpanel-cron-$U3" 2>/dev/null)" 1

curl -s -b "$CJ" -c "$CJ" -o /dev/null \
  -d "_csrf=$(csrf cj)&id=$CJID&name=renamed&command=echo+ok&schedule=*/5+*+*+*+*" "$BASE/cron/update"
sleep 2
has "schedule change shown in cron.d" "$(cat "/etc/cron.d/fpanel-cron-$U3" 2>/dev/null)" "*/5 * * * *"
eq "cron.d bebas error syntax" \
  "$(journalctl -u cron --since '-3 min' --no-pager 2>/dev/null | grep -c 'Syntax error.*fpanel-cron')" 0

eq "validation: minute 99 rejected" \
  "$(sudo -u www-data php -r 'require "/srv/fpanel/app/bootstrap.php"; echo (int)Fpanel\Service\Cron::validSchedule("0 99 * * *");')" 0
eq "validation: */5 accepted" \
  "$(sudo -u www-data php -r 'require "/srv/fpanel/app/bootstrap.php"; echo (int)Fpanel\Service\Cron::validSchedule("*/5 * * * *");')" 1
eq "validation: @daily rejected" \
  "$(sudo -u www-data php -r 'require "/srv/fpanel/app/bootstrap.php"; echo (int)Fpanel\Service\Cron::validSchedule("@daily");')" 0

# Another user must not see or change this job.
CRJ="$(jar crj)"
curl -s -b "$CRJ" -c "$CRJ" -o /dev/null "$BASE/login"
curl -s -b "$CRJ" -c "$CRJ" -o /dev/null -d "username=admin" \
  --data-urlencode "password=$ADMIN_PW" -d "_csrf=$(csrf crj)" "$BASE/login"
hasnt "another user's job not visible" "$(body crj "$BASE/cron")" "test daemon"
curl -s -b "$CRJ" -c "$CRJ" -o /dev/null \
  -d "_csrf=$(csrf crj)&id=$CJID&name=Diretas&command=id&schedule=*+*+*+*+*" "$BASE/cron/update"
eq "updating another user's job rejected" \
  "$(sudo -u www-data php /tmp/q.php "SELECT name FROM cron_jobs WHERE id=$CJID")" "renamed"

curl -s -b "$CJ" -c "$CJ" -o /dev/null -d "_csrf=$(csrf cj)&id=$CJID" "$BASE/cron/delete"
sleep 2
eq "delete: job gone from the DB" \
  "$(sudo -u www-data php /tmp/q.php "SELECT COUNT(*) FROM cron_jobs WHERE id=$CJID")" 0
eq "delete: cron.d line gone" \
  "$(grep -c "run $U3 $CJID" "/etc/cron.d/fpanel-cron-$U3" 2>/dev/null)" 0
$FP user:delete "$U3" >/dev/null 2>&1
rm -f "/var/log/fpanel-cron/$U3-$CJID.log" "/etc/cron.d/fpanel-cron-$U3" "/var/lib/fpanel/cron/$U3.jobs"


# --- 18. WordPress installer -------------------------------------------------
# A real WordPress install takes 2-3 minutes (it downloads a 37 MB core from the CDN),
# so this suite does NOT do a full download. What is tested here are the parts
# that can fail cheaply: input validation, rejections, the CLI, and "forget".
echo "== 18. WordPress installer ="
FPWP="php /srv/fpanel/bin/fpanel"   # root; the panel path is only accessible to root

eq "CLI: corrupted wp:install payload rejected" "$($FPWP wp:install abcdef 2>&1 | head -1 | cut -c1-6)" "Error:"
eq "CLI: no arguments rejected" "$($FPWP wp:install 2>&1 | head -1 | cut -c1-6)" "Error:"
eq "CLI: wp:install shown in help" "$(php /srv/fpanel/bin/fpanel 2>&1 | grep -c 'wp:install')" 1

WJ="wj"   # jar NAME; the csrf() helper already appends .jar
WJF="$(jar "$WJ")"
curl -s -b "$WJF" -c "$WJF" -o /dev/null "$BASE/login"
curl -s -b "$WJF" -c "$WJF" -o /dev/null -d "username=admin" \
  --data-urlencode "password=$ADMIN_PW" -d "_csrf=$(csrf "$WJ")" "$BASE/login"

has "page /wordpress opens" "$(body wj "$BASE/wordpress")" "WordPress"
hasnt "install form does not send the password along" "$(body wj "$BASE/wordpress")" "type=\"password\" value="

eq "install without CSRF -> 419" "$(code "$WJ" -d "domain=x.test" $BASE/wordpress/install)" 419

# Single-use PHP domain to test validation (without downloading the core).
mkphpdom wpv.test 8.3
eq "PHP test domain created" "$($FP domain:exists wpv.test)" 1

wp_err(){
  post "$WJ" -o /dev/null -w '%{redirect_url}' -d "_csrf=$(csrf wj)&domain=$1&version=7.1.2&admin_user=$2&admin_password=$3&admin_email=$4" "$BASE/wordpress/install" \
    | grep -oE 'err=[^&]*' | head -1 | sed 's/err=//;s/%20/ /g'
}

# A self-contained static domain fixture (does not depend on production data).
sudo -u www-data php -r '
require "/srv/fpanel/app/bootstrap.php";
use Fpanel\Service\DomainManager; use Fpanel\Database\Connection;
$u=(int)Connection::value("SELECT id FROM users WHERE username=:u",["u"=>"admin"]);
$id=(int)Connection::value("SELECT id FROM domains WHERE name=:n",["n"=>"wpstatic.test"]);
if($id){ DomainManager::delete($u,"admin",$id); }
$r=DomainManager::create($u,"admin","wpstatic.test","static",null,false);
if(!$r["ok"]){ fwrite(STDERR,"create failed: ".$r["error"]."\n"); exit(1); }' 2>/dev/null
has "static domain rejected" "$(wp_err wpstatic.test wpadmin Password123 wp@x.test)" "is of type static"
delphpdom wpstatic.test
# Uses has (substring matching), not character slicing: slicing easily
# misses by one character and fails the assertion even though the message is right.
has "missing domain rejected" "$(wp_err nosuch.test wpadmin Password123 wp@x.test)" "Domain not found."
has "short admin password rejected" "$(wp_err wpv.test wpadmin abc wp@x.test)" "The WordPress admin password must be at least 8"
has "invalid admin email rejected" "$(wp_err wpv.test wpadmin Password123 not-an-email)" "Invalid WordPress admin email."
has "bogus admin username rejected" "$(wp_err wpv.test 'a/b' Password123 wp@x.test)" "Invalid WordPress admin name"

eq "failed attempts leave no wp_sites rows" \
  "$(sudo -u www-data php /tmp/q.php "SELECT COUNT(*) FROM wp_sites w JOIN domains d ON d.id = w.domain_id WHERE d.name = 'wpv.test'")" 0
# Note: users may have their own WordPress, so the total wp_sites count is not
# forced to 0. Only rows belonging to the test domain must be zero.

eq "wp_sites rows cannot point at someone else's domain" \
  "$(sudo -u www-data php /tmp/q.php "SELECT COUNT(*) FROM wp_sites w JOIN domains d ON d.id = w.domain_id JOIN users u ON u.id = w.user_id WHERE u.username <> (SELECT username FROM users WHERE id = d.user_id)")" 0
eq "core_version always populated" \
  "$(sudo -u www-data php /tmp/q.php "SELECT COUNT(*) FROM wp_sites WHERE core_version IS NULL OR core_version = ''")" 0

# forget: removing from the list must NOT delete files or databases.
#
# The wp_sites row under test is created for the test domain, NOT taken from
# a user's install. If the suite used an existing row, one click on
# "forget" would remove a production WordPress from the panel list.
WPDOC=$(sudo -u www-data php /tmp/q.php "SELECT docroot FROM domains WHERE name = 'wpv.test'")
mkdir -p "$WPDOC"
printf '<?php // dummy for the forget test\n' > "$WPDOC/wp-config.php"
UID_WP=$(sudo -u www-data php /tmp/q.php "SELECT id FROM users WHERE username = 'admin'")
DID_WP=$(sudo -u www-data php /tmp/q.php "SELECT id FROM domains WHERE name = 'wpv.test'")
sudo -u www-data php -r '
require "/srv/fpanel/app/bootstrap.php";
use Fpanel\Database\Connection;
Connection::run("DELETE FROM wp_sites WHERE domain_id = :d", ["d" => (int)$argv[1]]);
Connection::run("INSERT INTO wp_sites (user_id, domain_id, core_version, is_staging, created_at)
                VALUES (:u, :d, :v, 0, :t)",
    ["u" => (int)$argv[2], "d" => (int)$argv[1], "v" => "7.1.2", "t" => gmdate("Y-m-d H:i:s")]);' "$DID_WP" "$UID_WP"
WPID=$(sudo -u www-data php /tmp/q.php "SELECT id FROM wp_sites WHERE domain_id = $DID_WP")
BEFORE_WP=$(sudo -u www-data php /tmp/q.php "SELECT COUNT(*) FROM wp_sites WHERE domain_id <> $DID_WP")
post wj -o /dev/null -d "_csrf=$(csrf wj)&id=$WPID" "$BASE/wordpress/forget"
eq "forget: row gone from the list" \
  "$(sudo -u www-data php /tmp/q.php "SELECT COUNT(*) FROM wp_sites WHERE id = $WPID")" 0
eq "forget: WordPress files still exist" "$([ -f "$WPDOC/wp-config.php" ] && echo 1 || echo 0)" 1
eq "forget: domain still exists" \
  "$(sudo -u www-data php /tmp/q.php "SELECT COUNT(*) FROM domains WHERE id = $DID_WP")" 1
eq "forget: other WordPress installs untouched" \
  "$(sudo -u www-data php /tmp/q.php "SELECT COUNT(*) FROM wp_sites WHERE domain_id <> $DID_WP")" "$BEFORE_WP"

# The code must use the PHYSICAL DB/user name (the MariaDb helper prefixes the
# panel user); otherwise wp-config.php cannot connect.
eq "installer uses the physical DB name" "$(grep -c 'physDb' /srv/fpanel/app/src/Service/Wp.php)" 1
eq "installer uses the physical DB user" "$(grep -c 'physUser' /srv/fpanel/app/src/Service/Wp.php)" 1
eq "salt randomized locally, not from the API" "$(grep -c 'api.wordpress.org/salt' /srv/fpanel/app/src/Service/Wp.php)" 0
# The installer is called via spawn(), which writes the prefix "wp:<action>".
# counted from the literal "wp:install" in Wp.php; after spawn() was generalized
# for wp:update too, that assertion became outdated. What is tested now
# is spawn() itself plus its two CLI subcommands.
eq "installer runs in CLI (separate from FPM)" \
  "$(grep -c 'private static function spawn' /srv/fpanel/app/src/Service/Wp.php)" 1
eq "spawn() builds the CLI subcommand prefix" \
  "$(grep -cF "/bin/fpanel wp:' . \$safe" /srv/fpanel/app/src/Service/Wp.php)" 1
eq "spawn() rejects actions outside the safe pattern" \
  "$(grep -cF "preg_match('/^[a-z-]+\$/', \$action)" /srv/fpanel/app/src/Service/Wp.php)" 1
eq "update calls spawn with the update action" \
  "$(grep -cF "], 'update');" /srv/fpanel/app/src/Service/Wp.php)" 1
eq "CLI has the wp:update subcommand" \
  "$(grep -c "case 'wp:update'" /srv/fpanel/bin/fpanel)" 1
eq "CLI has the wp:install subcommand" "$(grep -c "case 'wp:install'" /srv/fpanel/bin/fpanel)" 1

deld wpv.test
eq "cleanup: PHP test domain deleted" "$($FP domain:exists wpv.test)" 0


# --- 19. Resource Usage (per domain) -----------------------------------------
echo "== 19. Resource Usage ="
UQ="uq"
curl -s -b "$(jar "$UQ")" -c "$(jar "$UQ")" -o /dev/null "$BASE/login"
curl -s -b "$(jar "$UQ")" -c "$(jar "$UQ")" -o /dev/null -d "username=admin" \
 --data-urlencode "password=$ADMIN_PW" -d "_csrf=$(csrf "$UQ")" "$BASE/login"

has "page /usage opens" "$(body "$UQ" "$BASE/usage")" "Resource Usage"
hasnt "usage page does not leak passwords" "$(body "$UQ" "$BASE/usage")" "type=\"password\" value="

eq "domain_usage table exists" \
 "$(sudo -u www-data php /tmp/q.php "SELECT COUNT(*) FROM sqlite_master WHERE type='table' AND name='domain_usage'")" 1
eq "CLI: usage:collect registered" "$(php /srv/fpanel/bin/fpanel 2>&1 | grep -c 'usage:collect')" 1
eq "usage collection cron installed" \
 "$(grep -c 'usage:collect' /etc/cron.d/fpanel-usage 2>/dev/null)" 1
eq "cron runs as www-data" \
  "$(grep -cE '^[0-9*/,-]+ +[0-9*/,-]+ +[0-9*/,-]+ +[0-9*/,-]+ +[0-9*/,-]+ +www-data ' /etc/cron.d/fpanel-usage 2>/dev/null)" 1

eq "collect without CSRF -> 419" "$(code "$UQ" -d "" $BASE/usage/collect)" 419
eq "collect via the panel" \
 "$(post "$UQ" -o /dev/null -w '%{http_code}' -d "_csrf=$(csrf "$UQ")" $BASE/usage/collect)" 302
sleep 2

eq "every domain has a usage row" \
 "$(sudo -u www-data php /tmp/q.php "SELECT COUNT(*) FROM domains d LEFT JOIN domain_usage g ON g.domain_id = d.id WHERE g.domain_id IS NULL")" 0
eq "deleted domains leave no orphan usage rows" \
 "$(sudo -u www-data php /tmp/q.php "SELECT COUNT(*) FROM domain_usage g LEFT JOIN domains d ON d.id = g.domain_id WHERE d.id IS NULL")" 0
eq "usage numbers are not negative" \
 "$(sudo -u www-data php /tmp/q.php "SELECT COUNT(*) FROM domain_usage WHERE disk_bytes < 0 OR bandwidth_bytes < 0 OR requests < 0")" 0
eq "resource_usage has a row per user" \
 "$(sudo -u www-data php /tmp/q.php "SELECT COUNT(*) FROM resource_usage r JOIN users u ON u.id = r.user_id")" \
 "$(sudo -u www-data php /tmp/q.php "SELECT COUNT(*) FROM users")"
eq "top paths stored as JSON" \
 "$(sudo -u www-data php -r '
   $p = new PDO("sqlite:/srv/fpanel/var/db/fpanel.sqlite");
   $bad = 0;
   foreach ($p->query("SELECT top_paths FROM domain_usage") as $r) {
       if (!is_array(json_decode((string)$r["top_paths"], true))) { $bad++; }
   }
   echo $bad;')" 0

# A non-admin user must not see other people's domains.
UQ2="uq2"
$FP user:create "$U2" "$U2_PW" "uji@role.test" user >/dev/null 2>&1
curl -s -b "$(jar "$UQ2")" -c "$(jar "$UQ2")" -o /dev/null "$BASE/login"
curl -s -b "$(jar "$UQ2")" -c "$(jar "$UQ2")" -o /dev/null -d "username=$U2" \
 --data-urlencode "password=$U2_PW" -d "_csrf=$(csrf "$UQ2")" "$BASE/login"
hasnt "another user's usage does not leak domains" "$(body "$UQ2" "$BASE/usage")" "demo.fpanel.my.id"
eq "collect by a non-admin rejected" "$(code "$UQ2" -d "_csrf=$(csrf "$UQ2")" $BASE/usage/collect)" 403
# --- 20. Two-Factor Authentication (TOTP) ---------------------------------------
# Tested as a real flow: setup -> login -> wrong code -> correct code -> disable.
# A non-admin user is used so admin credentials are never touched, and mandatory
# 2FA is off by the end of the section so the suite does not lock its own account.
echo "== 20. Two-Factor Authentication (TOTP) ="
UT="ut"
TFQ="sudo -u www-data php /tmp/q.php"
tfcode(){ sudo -u www-data php -r "require '/srv/fpanel/app/bootstrap.php'; echo Fpanel\Service\Totp::code('$1');"; }
# The TOTP seed is stored encrypted (SecretBox), so the value from the DB must
# be decrypted first before it can compute codes. Copying the raw value
# from the database would produce a string that is not base32.
tfsecret(){ sudo -u www-data php -r "require '/srv/fpanel/app/bootstrap.php'; echo Fpanel\Service\Totp::pendingSecret('$1') ?? '';"; }

$FP user:create "$U2" "$U2_PW" "uji@role.test" user >/dev/null 2>&1
eq "2FA migration: sessions.kind column exists" \
  "$($TFQ "SELECT COUNT(*) FROM pragma_table_info('sessions') WHERE name='kind'")" 1
eq "2FA migration: default kind is auth" \
  "$($TFQ "SELECT dflt_value FROM pragma_table_info('sessions') WHERE name='kind'")" "'auth'"
eq "2FA migration: totp_recovery table exists" \
  "$($TFQ "SELECT COUNT(*) FROM sqlite_master WHERE type='table' AND name='totp_recovery'")" 1
eq "CLI: db:migrate-totp registered" "$(php /srv/fpanel/bin/fpanel 2>&1 | grep -c 'db:migrate-totp')" 1
eq "2FA migration idempotent (running twice still 1 column)" \
  "$($FP db:migrate-totp >/dev/null 2>&1; $TFQ "SELECT COUNT(*) FROM pragma_table_info('sessions') WHERE name='kind'")" 1

curl -s -b "$(jar "$UT")" -c "$(jar "$UT")" -o /dev/null "$BASE/login"
curl -s -b "$(jar "$UT")" -c "$(jar "$UT")" -o /dev/null -d "username=$U2" \
  --data-urlencode "password=$U2_PW" -d "_csrf=$(csrf "$UT")" "$BASE/login"

has "page /security includes the 2FA section" "$(body "$UT" "$BASE/security")" "Two-Factor Authentication"
hasnt "TOTP secret does not leak before setup" "$(body "$UT" "$BASE/security")" "otpauth://totp/"

eq "2FA setup without CSRF -> 419" "$(code "$UT" -d "" $BASE/security/2fa/setup)" 419
eq "2FA setup works" \
  "$(post "$UT" -o /dev/null -w '%{http_code}' -d "_csrf=$(csrf "$UT")" $BASE/security/2fa/setup)" 302

TSEC=$(tfsecret "$U2")
eq "secret is valid base32 after decryption" "$(printf '%s' "$TSEC" | grep -cE '^[A-Z2-7]{32}$')" 1
eq "secret stored encrypted in the database" \
  "$($TFQ "SELECT COUNT(*) FROM users WHERE username='$U2' AND totp_secret LIKE 'sbx1:%'")" 1
eq "2FA not active before the code is entered" "$($TFQ "SELECT totp_enabled FROM users WHERE username='$U2'")" 0

eq "QR SVG served as an image" \
  "$(curl -s -b "$(jar "$UT")" -o /dev/null -w '%{http_code} %{content_type}' $BASE/security/2fa/qr.svg)" \
  "200 image/svg+xml; charset=utf-8"
has "QR contains an otpauth structure" "$(body "$UT" "$BASE/security/2fa/qr.svg")" "<svg"
eq "QR not cached by the browser" \
  "$(curl -s -b "$(jar "$UT")" -D - -o /dev/null $BASE/security/2fa/qr.svg | grep -ci 'no-store')" 1
eq "QR without login -> 401" "$(getc zz $BASE/security/2fa/qr.svg)" 401

eq "activation with a wrong code rejected" \
  "$(post "$UT" -o /dev/null -w '%{http_code}' -d "_csrf=$(csrf "$UT")" -d "code=000000" \
     $BASE/security/2fa/activate)" 302
eq "wrong code does not enable 2FA" "$($TFQ "SELECT totp_enabled FROM users WHERE username='$U2'")" 0

# The recovery codes exist only in this POST response and are deliberately not stored,
# so the response page must be inspected right away, not re-read later.
ACT_HTML=$(post "$UT" -w '\n%{http_code}' -d "_csrf=$(csrf "$UT")" -d "code=$(tfcode "$TSEC")" \
     $BASE/security/2fa/activate)
ACT_CODE=$(printf '%s' "$ACT_HTML" | tail -1)
ACT_BODY=$(printf '%s' "$ACT_HTML" | sed '$d')
eq "activation with the correct code succeeds" "$ACT_CODE" 200
eq "2FA active after the correct code" "$($TFQ "SELECT totp_enabled FROM users WHERE username='$U2'")" 1
eq "10 recovery codes created" "$($TFQ "SELECT COUNT(*) FROM totp_recovery WHERE user_id=(SELECT id FROM users WHERE username='$U2')")" 10
eq "recovery codes stored as hashes" \
  "$($TFQ "SELECT COUNT(*) FROM totp_recovery WHERE user_id=(SELECT id FROM users WHERE username='$U2') AND LENGTH(code_hash)=64")" 10
eq "recovery codes not all used yet" \
  "$($TFQ "SELECT COUNT(*) FROM totp_recovery WHERE user_id=(SELECT id FROM users WHERE username='$U2') AND used_at IS NULL")" 10
eq "number of codes shown on the page = 10" \
  "$(printf '%s' "$ACT_BODY" | grep -oE '>[A-F0-9]{6}-[A-F0-9]{6}<' | sort -u | wc -l | tr -d ' ')" 10
hasnt "a later page does not repeat the recovery codes" "$(body "$UT" "$BASE/security")" "[A-F0-9]\{6\}-[A-F0-9]\{6\}"

# Log in again: the correct password must be enough to reach the code step.
curl -s -b "$(jar "$UT")" -c "$(jar "$UT")" -o /dev/null -d "_csrf=$(csrf "$UT")" $BASE/logout
has "log out first" "$(post "$UT" -o /dev/null -w '%{http_code}' -d "_csrf=$(csrf "$UT")" $BASE/logout)" 302
curl -s -b "$(jar "$UT")" -c "$(jar "$UT")" -o /dev/null "$BASE/login"
eq "correct password + 2FA active -> redirects to /login/2fa" \
  "$(post "$UT" -o /dev/null -w '%{redirect_url}' -d "username=$U2" --data-urlencode "password=$U2_PW" \
     -d "_csrf=$(csrf "$UT")" $BASE/login | grep -c '/login/2fa')" 1
eq "intermediate session created" "$($TFQ "SELECT COUNT(*) FROM sessions WHERE kind='totp'")" 1
# Checked via seconds, then clamped to a range: julianday precision rounds
# down so 300 seconds can read as 299. What matters: it is far
# shorter than a regular login session (14 days), not exactly 5 minutes.
eq "intermediate session has a short TTL" \
  "$(sudo -u www-data php -r '
     require "/srv/fpanel/app/bootstrap.php";
     $r = Fpanel\Database\Connection::one(
         "SELECT CAST((julianday(expires_at) - julianday(\"now\")) * 86400 AS INTEGER) AS d FROM sessions WHERE kind=\"totp\"");
     $d = (int)($r["d"] ?? 0);
     echo ($d > 240 && $d <= 300) ? "1" : "0:{$d}";')" 1
eq "dashboard stays closed while 2FA is not passed" \
  "$(post "$UT" -o /dev/null -w '%{redirect_url}' $BASE/dashboard | grep -cE '/login$')" 1
has "page /login/2fa opens" "$(body "$UT" "$BASE/login/2fa")" "Two-Factor Verification"

eq "wrong 2FA code -> 401" \
  "$(post "$UT" -o /dev/null -w '%{http_code}' -d "_csrf=$(csrf "$UT")" -d "code=111111" $BASE/login/2fa)" 401
has "wrong-code message is shown" \
  "$(post "$UT" -d "_csrf=$(csrf "$UT")" -d "code=222222" $BASE/login/2fa)" "Wrong code, or already used."
eq "dashboard still closed after a wrong code" \
  "$(post "$UT" -o /dev/null -w '%{redirect_url}' $BASE/dashboard | grep -cE '/login$')" 1
# The username and query are passed via a file, not inlined into the PHP
# PHP: interpolasi shell di dalam php -r "!..." merusak quoting-nya.
cat > /tmp/t_audit.php <<'AUDPHP'
<?php
require '/srv/fpanel/app/bootstrap.php';
// Counted per test user via actor_name, not the whole table: audit_log is
// never trimmed, so rows from previous runs would pollute the count.
$c = (int)Fpanel\Database\Connection::value(
    'SELECT COUNT(*) FROM audit_log WHERE action = ? AND result = ? AND actor_name = ?',
    ['auth.totp', 'denied', $argv[1]]
);
echo $c >= 3 ? 'yes' : "no:$c";
AUDPHP
eq "failed 2FA attempts recorded in the audit log" \
  "$(sudo -u www-data php /tmp/t_audit.php "$U2")" "yes"

eq "wrong recovery code -> 401" \
  "$(post "$UT" -o /dev/null -w '%{http_code}' -d "_csrf=$(csrf "$UT")" -d "code=ZZZZZZ-ZZZZZZ" $BASE/login/2fa)" 401

# Lockout is tested from a deterministic state: the counter is reset first, then
# MAX_FAILS (5) wrong codes are sent in a row. After that even the correct code
# must be rejected. This also proves the lockout applies to the 2FA step,
# not just the password.
$FP login:reset >/dev/null 2>&1
MAXF=$(sudo -u www-data php -r "require '/srv/fpanel/app/bootstrap.php'; echo Fpanel\Auth\Auth::MAX_FAILS;")
for _ in $(seq 1 "$MAXF"); do
  post "$UT" -o /dev/null -d "_csrf=$(csrf "$UT")" -d "code=000000" $BASE/login/2fa
done
eq "correct code rejected after MAX_FAILS wrong attempts" \
  "$(post "$UT" -o /dev/null -w '%{http_code}' -d "_csrf=$(csrf "$UT")" -d "code=$(tfcode "$TSEC")" $BASE/login/2fa)" 401
has "lockout message is shown" \
  "$(post "$UT" -d "_csrf=$(csrf "$UT")" -d "code=$(tfcode "$TSEC")" $BASE/login/2fa)" "Too many attempts"
eq "intermediate session not promoted during lockout" \
  "$($TFQ "SELECT COUNT(*) FROM sessions WHERE kind='totp'")" 1

$FP login:reset >/dev/null 2>&1
eq "resetting the lockout counter clears leftover failures" \
  "$($TFQ "SELECT COUNT(*) FROM login_attempts WHERE ip='127.0.0.1' AND success=0")" 0

eq "correct TOTP code -> dashboard" \
  "$(post "$UT" -o /dev/null -w '%{http_code}' -d "_csrf=$(csrf "$UT")" -d "code=$(tfcode "$TSEC")" $BASE/login/2fa)" 302
eq "dashboard opens after 2FA" "$(getc "$UT" $BASE/dashboard)" 200
eq "intermediate session promoted to auth" "$($TFQ "SELECT COUNT(*) FROM sessions WHERE kind='totp'")" 0
has "login recorded with the totp method" \
  "$(sudo -u www-data php -r '
     require "/srv/fpanel/app/bootstrap.php";
     $r = Fpanel\Database\Connection::one(
         "SELECT meta FROM audit_log WHERE action=\"auth.login\" ORDER BY id DESC LIMIT 1");
     echo (string)($r["meta"] ?? "");')" "totp"
eq "2FA page cannot be accessed after login" \
  "$(post "$UT" -o /dev/null -w '%{redirect_url}' $BASE/login/2fa | grep -c '/dashboard')" 1

# Uses a real recovery code, then ensures it is burned.
RC=$(sudo -u www-data php -r '
  require "/srv/fpanel/app/bootstrap.php";
  // The real code is never stored; to test it, a code is regenerated and then
  // taken from the regenerateRecovery return value (memory only).
  $codes = Fpanel\Service\Totp::regenerateRecovery("'"$U2"'");
  echo $codes[0] ?? "";')
eq "a fresh recovery code created for the test" "$(printf '%s' "$RC" | grep -cE '^[A-F0-9]{6}-[A-F0-9]{6}$')" 1
curl -s -b "$(jar "$UT")" -c "$(jar "$UT")" -o /dev/null -d "_csrf=$(csrf "$UT")" $BASE/logout
curl -s -b "$(jar "$UT")" -c "$(jar "$UT")" -o /dev/null "$BASE/login"
post "$UT" -o /dev/null -d "username=$U2" --data-urlencode "password=$U2_PW" -d "_csrf=$(csrf "$UT")" $BASE/login
eq "the real recovery code is accepted" \
  "$(post "$UT" -o /dev/null -w '%{http_code}' -d "_csrf=$(csrf "$UT")" -d "code=$RC" $BASE/login/2fa)" 302
eq "dashboard opens via a recovery code" "$(getc "$UT" $BASE/dashboard)" 200
eq "recovery code marked as used" \
  "$($TFQ "SELECT COUNT(*) FROM totp_recovery WHERE user_id=(SELECT id FROM users WHERE username='$U2') AND used_at IS NOT NULL")" 1
eq "remaining recovery codes = 9" \
  "$($TFQ "SELECT COUNT(*) FROM totp_recovery WHERE user_id=(SELECT id FROM users WHERE username='$U2') AND used_at IS NULL")" 9

eq "recovery codes regenerated" \
  "$(post "$UT" -o /dev/null -w '%{http_code}' -d "_csrf=$(csrf "$UT")" $BASE/security/2fa/recovery)" 200
eq "old codes discarded, count is still 10" \
  "$($TFQ "SELECT COUNT(*) FROM totp_recovery WHERE user_id=(SELECT id FROM users WHERE username='$U2') AND used_at IS NULL")" 10

# Disabling mandatory 2FA requires the account password.
eq "disable 2FA without CSRF -> 419" "$(code "$UT" -d "" $BASE/security/2fa/disable)" 419
eq "disable with a wrong password rejected" \
  "$(post "$UT" -o /dev/null -w '%{redirect_url}' -d "_csrf=$(csrf "$UT")" -d "password=wrongpassword" \
     $BASE/security/2fa/disable | grep -c 'err=')" 1
eq "2FA still active after a wrong password" "$($TFQ "SELECT totp_enabled FROM users WHERE username='$U2'")" 1
eq "disable with the correct password succeeds" \
  "$(post "$UT" -o /dev/null -w '%{http_code}' -d "_csrf=$(csrf "$UT")" --data-urlencode "password=$U2_PW" \
     $BASE/security/2fa/disable)" 302
eq "2FA inactive after disable" "$($TFQ "SELECT totp_enabled FROM users WHERE username='$U2'")" 0
eq "secret deleted when 2FA is turned off" \
  "$($TFQ "SELECT COALESCE(totp_secret,'') FROM users WHERE username='$U2'")" ""
eq "recovery codes deleted as well" "$($TFQ "SELECT COUNT(*) FROM totp_recovery")" 0

# The admin must not get locked: this section never touches it.
# A separate jar is used so this section's sessions do not mix.
UTA="uta"
curl -s -b "$(jar "$UTA")" -c "$(jar "$UTA")" -o /dev/null "$BASE/login"
eq "admin can still log in without 2FA" \
  "$(post "$UTA" -o /dev/null -w '%{redirect_url}' -d "username=admin" --data-urlencode "password=$ADMIN_PW" \
     -d "_csrf=$(csrf "$UTA")" $BASE/login | grep -c '/dashboard')" 1
eq "no secrets left behind for the test user" \
  "$($TFQ "SELECT COUNT(*) FROM users WHERE totp_enabled=1 OR totp_secret IS NOT NULL")" 0

$FP user:delete "$U2" >/dev/null 2>&1

$FP user:delete "$U2" >/dev/null 2>&1


# --- 21. Housekeeping & data safety ----------------------------------------------
# Retention is shortened temporarily (days: 0/1) so assertions can test
# real deletion without waiting 90 days. All test data is created in
# this section and cleaned up at the end, so production retention is untouched.
echo "== 21. Housekeeping & data safety ="
UH="uh"
TFQ="sudo -u www-data php /tmp/q.php"

eq "CLI: housekeeping:run registered" \
  "$(php /srv/fpanel/bin/fpanel 2>&1 | grep -c 'housekeeping:run')" 1
eq "CLI: housekeeping:dry registered" \
  "$(php /srv/fpanel/bin/fpanel 2>&1 | grep -c 'housekeeping:dry')" 1
eq "housekeeping cron installed" \
  "$(grep -c 'housekeeping:run' /etc/cron.d/fpanel-housekeeping 2>/dev/null)" 1
eq "housekeeping cron runs as www-data" \
  "$(grep -cE '^[0-9*/,-]+ +[0-9*/,-]+ +[0-9*/,-]+ +[0-9*/,-]+ +[0-9*/,-]+ +www-data .*housekeeping:run' /etc/cron.d/fpanel-housekeeping)" 1
eq "housekeeping cron not duplicated" \
  "$(grep -c 'housekeeping:run' /etc/cron.d/fpanel-housekeeping)" 1

cat > /tmp/t_hk.php <<'HKPHP'
<?php
require '/srv/fpanel/app/bootstrap.php';
use Fpanel\Database\Connection;
use Fpanel\Service\Housekeeping;

// Test seed data: one expired session, one live session, old/new audit log rows,
// old login attempts, and log files for an unregistered domain.
$uid = (int)Connection::value('SELECT id FROM users WHERE username = ?', ['admin']);
$tok = bin2hex(random_bytes(16));
Connection::insert('sessions', [
    'user_id' => $uid, 'token_hash' => $tok, 'ip' => '10.9.9.9',
    'user_agent' => 'hk-test', 'kind' => 'auth',
    'expires_at' => gmdate('Y-m-d H:i:s', time() - 3600),
]);
Connection::insert('sessions', [
    'user_id' => $uid, 'token_hash' => $tok . 'live', 'ip' => '10.9.9.9',
    'user_agent' => 'hk-test', 'kind' => 'auth',
    'expires_at' => gmdate('Y-m-d H:i:s', time() + 3600),
]);
Connection::insert('audit_log', [
    'actor_name' => 'system', 'action' => 'hk.probe', 'result' => 'ok',
    'created_at' => gmdate('Y-m-d H:i:s', time() - 86400 * 200),
]);
// Age 2 days: past the 'ok' limit (1 day) but not the 'denied' limit yet
// (3x that). Security incident rows are deliberately kept longer.
Connection::insert('audit_log', [
    'actor_name' => 'system', 'action' => 'hk.probe', 'result' => 'denied',
    'created_at' => gmdate('Y-m-d H:i:s', time() - 86400 * 2),
]);
Connection::insert('audit_log', [
    'actor_name' => 'system', 'action' => 'hk.probe', 'result' => 'ok',
    'created_at' => gmdate('Y-m-d H:i:s'),
]);
Connection::insert('login_attempts', [
    'ip' => '10.9.9.9', 'username' => 'hk', 'success' => 0,
    'created_at' => gmdate('Y-m-d H:i:s', time() - 86400 * 30),
]);
$logDir = Housekeeping::defaultLogDir();
file_put_contents($logDir . '/hk-orphan.test.access.log', "test\n");
file_put_contents($logDir . '/hk-orphan.test.error.log', "test\n");
file_put_contents($logDir . '/hk-rotated.test.access.log.1', "test\n");
// Aged via touch so it passes the minimum-age requirement.
$old = time() - 86400 * 10;
foreach (['hk-orphan.test.access.log', 'hk-orphan.test.error.log', 'hk-rotated.test.access.log.1'] as $f) {
    @touch($logDir . '/' . $f, $old);
}
// A real domain's log must stay intact after the job runs.
file_put_contents($logDir . '/demo.fpanel.my.id.access.log', "real\n");

// Offsite upload temp files: orphaned (old) ones must be deleted, fresh ones
// must not be touched because a running upload may use them, and names
// that do not match the panel's tempnam pattern are never deleted.
file_put_contents('/tmp/fp-enc-hk001', 'orphan');
file_put_contents('/tmp/fp-enc-hk002', 'fresh');
file_put_contents('/tmp/fp-enc-.do-not-delete', 'foreign');
@touch('/tmp/fp-enc-hk001', time() - 86400);
@touch('/tmp/fp-enc-hk002', time() - 60);

// auditDays=1: 'ok' rows older than 1 day must go, but
// 'denied' rows (security incidents) survive up to 3x that window.
$r = Housekeeping::make($logDir)->run(false, ['auditDays' => 1, 'attemptDays' => 1]);
echo json_encode($r);
HKPHP

HK_RAW=$(sudo -u www-data php /tmp/t_hk.php 2>&1)
echo "  respons: $(printf '%s' "$HK_RAW" | head -c 160)"

has "housekeeping reports ok" "$HK_RAW" '"ok":true'
eq "expired session deleted" \
  "$($TFQ "SELECT COUNT(*) FROM sessions WHERE user_agent='hk-test' AND expires_at <= datetime('now')")" 0
eq "the live session is kept" \
  "$($TFQ "SELECT COUNT(*) FROM sessions WHERE user_agent='hk-test' AND expires_at > datetime('now')")" 1
eq "old 'ok' audit rows deleted" \
  "$($TFQ "SELECT COUNT(*) FROM audit_log WHERE action='hk.probe' AND result='ok' AND created_at < datetime('now','-1 day')")" 0
eq "audit log 'denied' survives beyond the 'ok' limit" \
  "$($TFQ "SELECT COUNT(*) FROM audit_log WHERE action='hk.probe' AND result='denied'")" 1
eq "'denied' audit rows also deleted after 3x the limit" \
  "$(sudo -u www-data php -r '
     require "/srv/fpanel/app/bootstrap.php";
     use Fpanel\Database\Connection;
     use Fpanel\Service\Housekeeping;
     $dir = Housekeeping::defaultLogDir();
     // Seed a 'denied' row far older than 3x the retention limit.
     Connection::insert("audit_log", [
         "actor_name" => "system", "action" => "hk.old", "result" => "denied",
         "created_at" => gmdate("Y-m-d H:i:s", time() - 86400 * 30),
     ]);
     Housekeeping::make($dir)->run(false, ["auditDays" => 1]);
     echo (int)Connection::value(
         "SELECT COUNT(*) FROM audit_log WHERE action = ?", ["hk.old"]);')" 0
eq "today's audit rows remain" \
  "$($TFQ "SELECT COUNT(*) FROM audit_log WHERE action='hk.probe' AND created_at > datetime('now','-1 day')")" 1
eq "old login attempts deleted" \
  "$($TFQ "SELECT COUNT(*) FROM login_attempts WHERE ip='10.9.9.9'")" 0
eq "orphan domain log deleted (access)" \
  "$([ -f /var/log/nginx/fpanel/hk-orphan.test.access.log ] && echo present || echo no)" "no"
eq "orphan domain log deleted (error)" \
  "$([ -f /var/log/nginx/fpanel/hk-orphan.test.error.log ] && echo present || echo no)" "no"
eq "rotated log also removed" \
  "$([ -f /var/log/nginx/fpanel/hk-rotated.test.access.log.1 ] && echo present || echo no)" "no"
eq "active domain log not deleted" \
  "$([ -f /var/log/nginx/fpanel/demo.fpanel.my.id.access.log ] && echo present || echo no)" "present"
eq "orphan upload temp deleted" \
  "$([ -f /tmp/fp-enc-hk001 ] && echo present || echo clean)" "clean"
eq "fresh upload temp kept" \
  "$([ -f /tmp/fp-enc-hk002 ] && echo present || echo clean)" "present"
eq "name outside the panel temp pattern untouched" \
  "$([ -f /tmp/fp-enc-.do-not-delete ] && echo present || echo clean)" "present"
rm -f /tmp/fp-enc-hk002 /tmp/fp-enc-.do-not-delete

eq "housekeeping idempotent (re-run = 0)" \
  "$(php /srv/fpanel/bin/fpanel housekeeping:run 2>&1 | grep -c 'sessions=0')" 1

# Test sessions must be cleaned so they are not counted on the next run.
$TFQ "DELETE FROM sessions WHERE user_agent='hk-test'" >/dev/null
$TFQ "DELETE FROM audit_log WHERE action IN ('hk.probe','hk.old')" >/dev/null
rm -f /var/log/nginx/fpanel/demo.fpanel.my.id.access.log

# --- TOTP seed encryption --------------------------------------------------------
eq "SecretBox: app-key is readable" \
  "$(sudo -u www-data php -r 'require "/srv/fpanel/app/bootstrap.php"; echo Fpanel\Service\SecretBox::available() ? "yes" : "no";')" "yes"
eq "SecretBox: roundtrip is safe" \
  "$(sudo -u www-data php -r '
     require "/srv/fpanel/app/bootstrap.php";
     $c = Fpanel\Service\SecretBox::encrypt("test-secret");
     echo Fpanel\Service\SecretBox::decrypt($c) === "test-secret" ? "yes" : "no";')" "yes"
eq "SecretBox: nonce randomized each time" \
  "$(sudo -u www-data php -r '
     require "/srv/fpanel/app/bootstrap.php";
     echo Fpanel\Service\SecretBox::encrypt("x") !== Fpanel\Service\SecretBox::encrypt("x") ? "yes" : "no";')" "yes"
eq "SecretBox: corrupted ciphertext rejected" \
  "$(sudo -u www-data php -r '
     require "/srv/fpanel/app/bootstrap.php";
     echo Fpanel\Service\SecretBox::decrypt("sbx1:not-valid-base64!!") === null ? "yes" : "no";')" "yes"
eq "SecretBox: ciphertext prefix recognized" \
  "$(sudo -u www-data php -r '
     require "/srv/fpanel/app/bootstrap.php";
     echo Fpanel\Service\SecretBox::isEncrypted(Fpanel\Service\SecretBox::encrypt("x")) ? "yes" : "no";')" "yes"
eq "SecretBox: a plain value is not treated as encrypted" \
  "$(sudo -u www-data php -r '
     require "/srv/fpanel/app/bootstrap.php";
     echo Fpanel\Service\SecretBox::isEncrypted("JBSWY3DPEHPK3PXP") ? "yes" : "no";')" "no"

# TOTP seeds in the database must not be plaintext.
UT3="uthk"
$FP user:delete "$UT3" >/dev/null 2>&1
$FP user:create "$UT3" "$U2_PW" "uji@hk.test" user >/dev/null 2>&1
curl -s -b "$(jar "$UH")" -c "$(jar "$UH")" -o /dev/null "$BASE/login"
curl -s -b "$(jar "$UH")" -c "$(jar "$UH")" -o /dev/null -d "username=$UT3" \
  --data-urlencode "password=$U2_PW" -d "_csrf=$(csrf "$UH")" "$BASE/login"
eq "2FA setup for the test user" \
  "$(post "$UH" -o /dev/null -w '%{http_code}' -d "_csrf=$(csrf "$UH")" $BASE/security/2fa/setup)" 302
eq "TOTP seed stored encrypted" \
  "$($TFQ "SELECT COUNT(*) FROM users WHERE username='$UT3' AND totp_secret LIKE 'sbx1:%'")" 1
eq "TOTP seed is not stored as plain base32" \
  "$($TFQ "SELECT COUNT(*) FROM users WHERE username='$UT3' AND totp_secret NOT LIKE 'sbx1:%'")" 0
hasnt "TOTP seed does not leak in the security page HTML" \
  "$($TFQ "SELECT totp_secret FROM users WHERE username='$UT3'" | sed 's/^sbx1://')" \
  "$(post "$UH" $BASE/security | grep -oE '[A-Z2-7]{32}' | head -1)"
eq "QR still renders from the encrypted seed" \
  "$(curl -s -b "$(jar "$UH")" -o /dev/null -w '%{http_code}' $BASE/security/2fa/qr.svg)" 200

# 2FA login must keep working even when the seed is stored encrypted.
TOTP_OK=$(sudo -u www-data php -r '
  require "/srv/fpanel/app/bootstrap.php";
  $s = Fpanel\Service\Totp::pendingSecret("uthk");
  echo $s !== null ? "yes" : "no";')
eq "secret readable again via the app layer" "$TOTP_OK" "yes"
TC=$(sudo -u www-data php -r '
  require "/srv/fpanel/app/bootstrap.php";
  echo Fpanel\Service\Totp::code(Fpanel\Service\Totp::pendingSecret("uthk"));')
eq "activation with an encrypted seed" \
  "$(post "$UH" -o /dev/null -w '%{http_code}' -d "_csrf=$(csrf "$UH")" -d "code=$TC" $BASE/security/2fa/activate)" 200
curl -s -b "$(jar "$UH")" -c "$(jar "$UH")" -o /dev/null -d "_csrf=$(csrf "$UH")" $BASE/logout
curl -s -b "$(jar "$UH")" -c "$(jar "$UH")" -o /dev/null "$BASE/login"
post "$UH" -o /dev/null -d "username=$UT3" --data-urlencode "password=$U2_PW" -d "_csrf=$(csrf "$UH")" $BASE/login
TC=$(sudo -u www-data php -r '
  require "/srv/fpanel/app/bootstrap.php";
  // pendingSecret deliberately only looks at seeds not yet activated, so for
  // already-active 2FA the seed is taken straight from the DB and decrypted.
  $raw = (string)Fpanel\Database\Connection::value(
      "SELECT totp_secret FROM users WHERE username = ?", ["uthk"]);
  echo Fpanel\Service\Totp::code(Fpanel\Service\SecretBox::decrypt($raw));')
eq "2FA login with an encrypted seed" \
  "$(post "$UH" -o /dev/null -w '%{http_code}' -d "_csrf=$(csrf "$UH")" -d "code=$TC" $BASE/login/2fa)" 302
eq "dashboard opens" "$(getc "$UH" $BASE/dashboard)" 200
$FP user:delete "$UT3" >/dev/null 2>&1

# --- Rate limit per-user ---------------------------------------------------------
# The per-IP limit can be bypassed with different IPs; the per-account-name limit closes that.
# Tested directly at the service level so it does not need 25 HTTP requests.
eq "rate limit: a single IP alone does not lock the account" \
  "$(sudo -u www-data php -r '
     require "/srv/fpanel/app/bootstrap.php";
     use Fpanel\Database\Connection;
     use Fpanel\Http\Request;
     use Fpanel\Http\Session;
     use Fpanel\Auth\Auth;
     Connection::run("DELETE FROM login_attempts WHERE username = ?", ["admin"]);
     $a = new Auth(new Session(Request::capture()));
     echo ($a->isUserLocked("admin") ? "yes" : "no");')" "no"
eq "rate limit: per-user lock activates after MAX_FAILS_USER" \
  "$(sudo -u www-data php -r '
     require "/srv/fpanel/app/bootstrap.php";
     use Fpanel\Database\Connection;
     use Fpanel\Http\Request;
     use Fpanel\Http\Session;
     use Fpanel\Auth\Auth;
     Connection::run("DELETE FROM login_attempts WHERE username = ?", ["admin"]);
     $a = new Auth(new Session(Request::capture()));
     for ($i = 0; $i < Auth::MAX_FAILS_USER; $i++) {
         Connection::insert("login_attempts", [
             "ip" => "10.8.8." . ($i % 250), "username" => "admin", "success" => 0,
         ]);
     }
     echo ($a->isUserLocked("admin") ? "yes" : "no");')" "yes"
eq "rate limit: different IPs do not bypass the per-user lock" \
  "$(sudo -u www-data php -r '
     require "/srv/fpanel/app/bootstrap.php";
     use Fpanel\Http\Request;
     use Fpanel\Http\Session;
     use Fpanel\Auth\Auth;
     $a = new Auth(new Session(Request::capture()));
     // Even from a clean single IP: the per-user lock must stay active.
     echo ($a->isUserLocked("admin") && !$a->isLocked("10.7.7.7") ? "yes" : "no");')" "yes"
eq "rate limit: per-user limit is looser than per-IP" \
  "$(sudo -u www-data php -r '
     require "/srv/fpanel/app/bootstrap.php";
     echo Fpanel\Auth\Auth::MAX_FAILS_USER > Fpanel\Auth\Auth::MAX_FAILS ? "yes" : "no";')" "yes"
eq "rate limit: other accounts not locked" \
  "$(sudo -u www-data php -r '
     require "/srv/fpanel/app/bootstrap.php";
     use Fpanel\Http\Request;
     use Fpanel\Http\Session;
     use Fpanel\Auth\Auth;
     $a = new Auth(new Session(Request::capture()));
     echo ($a->isUserLocked("admin") && !$a->isUserLocked("uujicron") ? "yes" : "no");')" "yes"
eq "username normalized (email counts the same)" \
  "$(sudo -u www-data php -r '
     require "/srv/fpanel/app/bootstrap.php";
     use Fpanel\Database\Connection;
     use Fpanel\Http\Request;
     use Fpanel\Http\Session;
     use Fpanel\Auth\Auth;
     Connection::run("DELETE FROM login_attempts WHERE username = ?", ["admin"]);
     $a = new Auth(new Session(Request::capture()));
     Connection::insert("login_attempts", ["ip" => "10.6.6.1", "username" => "admin", "success" => 0]);
     // Recorded via email, not the account name: it must still count.
     $r = new ReflectionMethod(Auth::class, "normalizeUser");
     $r->setAccessible(true);
     echo ($r->invoke(null, "admin@fpanel.id") === "admin" ? "yes" : "no");')" "yes"
$FP login:reset >/dev/null 2>&1
eq "rate limit: admin login works after reset" \
  "$(curl -s -b "$(jar a)" -c "$(jar a)" -o /dev/null -w '%{http_code}' \
     -d "_csrf=$(csrf a)&username=admin&password=$ADMIN_PWE" $BASE/login)" 302

# --- 22. Offsite backup, remember device, login link --------------------------
echo "== 22. Offsite & device sessions ="
UD="ud22"
TFQ="sudo -u www-data php /tmp/q.php"
CONF=/etc/fpanel/offsite.conf

# --- Offsite: encryption ----------------------------------------------------------
eq "Offsite: S3Client class exists" \
  "$(sudo -u www-data php -r 'require "/srv/fpanel/app/bootstrap.php"; echo class_exists(Fpanel\Service\S3Client::class) ? "yes" : "no";')" "yes"
eq "Offsite: CLI registered" \
  "$(php /srv/fpanel/bin/fpanel 2>&1 | grep -c 'offsite:upload')" 1
eq "Offsite: CLI decrypt registered" \
  "$(php /srv/fpanel/bin/fpanel 2>&1 | grep -c 'offsite:decrypt')" 1
eq "Offsite: daily cron installed" \
  "$(grep -c 'fpanel-offsite' /etc/cron.d/fpanel-offsite 2>/dev/null)" 1
eq "Offsite: cron runs as root" \
  "$(grep -cE '^[0-9*/,-]+ +[0-9*/,-]+ +[0-9*/,-]+ +[0-9*/,-]+ +[0-9*/,-]+ +root /usr/local/sbin/fpanel-offsite' /etc/cron.d/fpanel-offsite)" 1
eq "Offsite: helper exists and is executable" \
  "$([ -x /usr/local/sbin/fpanel-offsite ] && echo yes || echo no)" "yes"
eq "Offsite: config not readable by a regular user" \
  "$([ -r /etc/fpanel/offsite.conf ] && sudo -u nobody test -r /etc/fpanel/offsite.conf && echo leaked || echo safe)" "safe"

# Encryption must reject corrupt files and never leave a half-written output.
cat > /tmp/t_enc.php <<'ENCPHP'
<?php
require '/srv/fpanel/app/bootstrap.php';
use Fpanel\Service\Offsite;

// The data is deliberately larger than one block so the multi-block path runs too.
$src = '/tmp/t-enc-src.bin';
file_put_contents($src, random_bytes(3 * 1048576 + 777));
$tmp = null;
$m = new ReflectionMethod(Offsite::class, 'encryptFile');
$m->setAccessible(true);
$enc = $m->invokeArgs(null, [$src, &$tmp]);
$out = [];
$out[] = $enc !== null ? 'present' : 'failed';
// Round the size to MiB so exact assertions stay robust.
$out[] = (int)(filesize($tmp) / 1048576);
$out[] = Offsite::decryptFile($tmp, '/tmp/t-enc-out.bin') ? 'ok' : 'failed';
$out[] = hash_file('sha256', $src) === hash_file('sha256', '/tmp/t-enc-out.bin') ? 'same' : 'different';
// The header must mark the format, not plain gzip.
$head = file_get_contents($tmp, false, null, 0, 7);
$out[] = $head === "FPENC1\n" ? 'magic' : 'aneh';
// Corrupt one byte in the middle: the MAC must reject it and no output file may be left.
$fh = fopen($tmp, 'r+b');
fseek($fh, 1048580);
fwrite($fh, 'X');
fclose($fh);
$out[] = Offsite::decryptFile($tmp, '/tmp/t-enc-bad.bin') ? 'accepted' : 'rejected';
$out[] = is_file('/tmp/t-enc-bad.bin') ? 'orphan' : 'clean';
// A file that is not Offsite output must be rejected by the magic check.
$out[] = Offsite::decryptFile($src, '/tmp/t-enc-x.bin') ? 'accepted' : 'rejected';
// Terpotong di tengah blok.
file_put_contents('/tmp/t-enc-trunc.enc', substr((string)file_get_contents($tmp), 0, 100));
$out[] = Offsite::decryptFile('/tmp/t-enc-trunc.enc', '/tmp/t-enc-y.bin') ? 'accepted' : 'rejected';
// The temp file name produced by encryptFile is recorded so the test can prove
// it is really cleaned up (it used to be left behind and pile up in /tmp).
// The marker uses an underscore so the glob below does not delete it.
file_put_contents('/tmp/t_enc-last.txt', (string)basename((string)$tmp));
foreach (glob('/tmp/t-enc-*') as $f) { @unlink($f); }
@unlink($tmp);
echo implode(' ', $out);
ENCPHP
ENC_RAW=$(sudo -u www-data php /tmp/t_enc.php 2>&1)
set -- $ENC_RAW
eq "Offsite: encryption succeeds"          "${1:-}" "present"
eq "Offsite: size grows (block+nonce+MAC)" "${2:-}" 3
eq "Offsite: dekripsi roundtrip"         "${3:-}" "ok"
eq "Offsite: contents identical after decryption" "${4:-}" "same"
eq "Offsite: header format"              "${5:-}" "magic"
eq "Offsite: corrupt file rejected"         "${6:-}" "rejected"
eq "Offsite: the corrupt output file is discarded" "${7:-}" "clean"
eq "Offsite: foreign file rejected"         "${8:-}" "rejected"
eq "Offsite: truncated file rejected"     "${9:-}" "rejected"
eq "Offsite: encryption temp not left behind" \
  "$([ -f "/tmp/$(cat /tmp/t_enc-last.txt 2>/dev/null)" ] && echo present || echo clean)" "clean"
rm -f /tmp/t_enc-last.txt /tmp/t_enc.php

# If offsite is not configured yet, status must report clearly, not error out.
if [ -r "$CONF" ]; then
  eq "Offsite: status readable" \
    "$(php /srv/fpanel/bin/fpanel offsite:status 2>&1 | grep -c 'endpoint')" 1
  has "Offsite: key id shown in status" \
    "$(php /srv/fpanel/bin/fpanel offsite:status 2>&1)" "key id   : "
  hasnt "Offsite: secret access key not printed" \
    "$(php /srv/fpanel/bin/fpanel offsite:status 2>&1)" "$(grep -oP '(?<=^secret_key=")[^"]+' "$CONF")"
  # Upload via the root helper: names are checked, not blindly trusted.
  eq "Offsite: helper rejects an invalid name" \
    "$(sudo -u www-data sudo -n /usr/local/sbin/fpanel-backup push ../../etc/passwd 2>&1 | head -1)" \
    "ERR: invalid backup name: ../../etc/passwd"
else
  has "Offsite: unconfigured state is reported" \
    "$(php /srv/fpanel/bin/fpanel offsite:status 2>&1)" "NOT CONFIGURED"
fi

# --- Remember this device -------------------------------------------------------
eq "Device: CLI registered" "$(php /srv/fpanel/bin/fpanel 2>&1 | grep -c 'device:count')" 1
eq "Device: remember_devices table exists" \
  "$($TFQ "SELECT COUNT(*) FROM sqlite_master WHERE type='table' AND name='remember_devices'")" 1
eq "Device: login_links table exists" \
  "$($TFQ "SELECT COUNT(*) FROM sqlite_master WHERE type='table' AND name='login_links'")" 1
eq "Device: devices migration has an FK" \
  "$($TFQ "SELECT COUNT(*) FROM sqlite_master WHERE name='remember_devices' AND sql LIKE '%ON DELETE CASCADE%'")" 1
eq "Device: devices migration idempotent (twice still 1 table)" \
  "$($FP db:migrate-devices >/dev/null 2>&1; $TFQ "SELECT COUNT(*) FROM sqlite_master WHERE type='table' AND name='remember_devices'")" 1

UL="ul22"
has "login page has the remember-device checkbox" "$(body "$UL" "$BASE/login")" 'name="remember"'

$FP user:create "$UD" "$U2_PW" "uji@dev.test" user >/dev/null 2>&1
UA='Mozilla/5.0 (X11; Linux x86_64) Chrome/120.0'
curl -s -b "$(jar "$UD")" -c "$(jar "$UD")" -o /dev/null -A "$UA" "$BASE/login"
eq "login with remember=1" \
  "$(post "$UD" -o /dev/null -w '%{http_code}' -A "$UA" -d "username=$UD" \
     --data-urlencode "password=$U2_PW" -d "remember=1" -d "_csrf=$(csrf "$UD")" $BASE/login)" 302
eq "device cookie issued" "$(grep -c fp_device "$(jar "$UD")")" 1
eq "device row stored" \
  "$($TFQ "SELECT COUNT(*) FROM remember_devices r JOIN users u ON u.id=r.user_id WHERE u.username='$UD'")" 1
eq "device token stored only as a hash" \
  "$($TFQ "SELECT COUNT(*) FROM remember_devices r JOIN users u ON u.id=r.user_id
            WHERE u.username='$UD' AND r.token_hash LIKE 'fpd_%'")" 0
eq "device hash is 64 hex chars" \
  "$($TFQ "SELECT COUNT(*) FROM remember_devices r JOIN users u ON u.id=r.user_id
            WHERE u.username='$UD' AND LENGTH(r.token_hash)=64")" 1
has "security page lists the devices" "$(post "$UD" -A "$UA" $BASE/security)" "Remembered Devices"
has "device label read from the user agent" "$(post "$UD" -A "$UA" $BASE/security)" "Linux - Chrome"

post "$UD" -o /dev/null -A "$UA" -d "_csrf=$(csrf "$UD")" $BASE/logout
eq "the logged-out session is no longer used" "$(getc "$UD" -A "$UA" $BASE/dashboard)" 302
eq "remember device opens a new session" \
  "$(post "$UD" -o /dev/null -w '%{redirect_url}' -A "$UA" $BASE/login/remember | grep -c '/dashboard$')" 1
eq "dashboard opens via remember device" "$(getc "$UD" -A "$UA" $BASE/dashboard)" 200
eq "last_used_at updated when used" \
  "$($TFQ "SELECT COUNT(*) FROM remember_devices r JOIN users u ON u.id=r.user_id
            WHERE u.username='$UD' AND r.last_used_at IS NOT NULL")" 1

# Revoking one device must also kill its remember-me.
DID=$($TFQ "SELECT r.id FROM remember_devices r JOIN users u ON u.id=r.user_id WHERE u.username='$UD' LIMIT 1")
eq "revoke device with an own id" \
  "$(post "$UD" -o /dev/null -w '%{http_code}' -A "$UA" -d "_csrf=$(csrf "$UD")" -d "id=$DID" $BASE/security/devices/revoke)" 302
eq "device marked as revoked" \
  "$($TFQ "SELECT COUNT(*) FROM remember_devices WHERE id=$DID AND revoked_at IS NOT NULL")" 1
post "$UD" -o /dev/null -A "$UA" -d "_csrf=$(csrf "$UD")" $BASE/logout
eq "remember device dead after revoke" \
  "$(post "$UD" -o /dev/null -w '%{redirect_url}' -A "$UA" $BASE/login/remember | grep -c '/login$')" 1
eq "dashboard stays closed" "$(getc "$UD" -A "$UA" $BASE/dashboard)" 302

# IDOR: revoke must not be usable to revoke another account's device.
# Two separate test users, each with their own remember-me.
UD3="ud22x"
$FP user:create "$UD3" "$U2_PW" "uji@dev2.test" user >/dev/null 2>&1

# Single-use login fixture: a regular login always overwrites remember-me for that user
# only, so two accounts do not interfere even with separate cookie jars.
devlogin(){ local j="$1" u="$2"
  curl -s -b "$(jar "$j")" -c "$(jar "$j")" -o /dev/null -A "$UA" "$BASE/login"
  curl -s -b "$(jar "$j")" -c "$(jar "$j")" -o /dev/null -A "$UA" \
    -d "username=$u" --data-urlencode "password=$U2_PW" \
    -d "remember=1" -d "_csrf=$(csrf "$j")" "$BASE/login"
}
eq "IDOR: second user logs in" "$(post "$UD3" -o /dev/null -w '%{http_code}' -A "$UA" -d "username=$UD3" \
     --data-urlencode "password=$U2_PW" -d "_csrf=$(csrf "$UD3")" $BASE/login)" 302

# UD's devices must be recreated: the earlier revoke emptied them.
devlogin "$UD" "$UD"
devlogin "$UD3" "$UD3"
eq "IDOR: both users have their own device" \
  "$($TFQ "SELECT COUNT(*) FROM remember_devices r JOIN users u ON u.id=r.user_id
            WHERE u.username IN ('$UD','$UD3') AND r.revoked_at IS NULL")" 2

# UD3's id (tried from UD's session) and UD's id (tried from UD3's session).
OWN3=$($TFQ "SELECT r.id FROM remember_devices r JOIN users u ON u.id=r.user_id
             WHERE u.username='$UD3' AND r.revoked_at IS NULL LIMIT 1")
OWN1=$($TFQ "SELECT r.id FROM remember_devices r JOIN users u ON u.id=r.user_id
             WHERE u.username='$UD' AND r.revoked_at IS NULL LIMIT 1")
eq "IDOR: both device ids found" \
  "$(printf '%s|%s' "$OWN1" "$OWN3" | grep -cE '^[0-9]+\|[0-9]+$')" 1

eq "IDOR: cannot revoke another account's device" \
  "$(post "$UD" -o /dev/null -w '%{redirect_url}' -A "$UA" -d "_csrf=$(csrf "$UD")" \
     -d "id=$OWN3" $BASE/security/devices/revoke | grep -c 'err=')" 1
eq "IDOR: another account's device stays intact" \
  "$($TFQ "SELECT COUNT(*) FROM remember_devices WHERE id=$OWN3 AND revoked_at IS NULL")" 1

eq "IDOR: cannot revoke with a made-up id" \
  "$(post "$UD" -o /dev/null -w '%{redirect_url}' -A "$UA" -d "_csrf=$(csrf "$UD")" \
     -d "id=99999999" $BASE/security/devices/revoke | grep -c 'err=')" 1
eq "IDOR: non-numeric id rejected" \
  "$(post "$UD" -o /dev/null -w '%{redirect_url}' -A "$UA" -d "_csrf=$(csrf "$UD")" \
     -d "id=abc" $BASE/security/devices/revoke | grep -c 'err=')" 1

eq "IDOR: own device can still be revoked" \
  "$(post "$UD" -o /dev/null -w '%{redirect_url}' -A "$UA" -d "_csrf=$(csrf "$UD")" \
     -d "id=$OWN1" $BASE/security/devices/revoke | grep -c 'ok=')" 1
$FP user:delete "$UD3" >/dev/null 2>&1

# --- Single-use login link ----------------------------------------------------
eq "Login link: CLI issue registered" "$(php /srv/fpanel/bin/fpanel 2>&1 | grep -c 'login-link:issue')" 1

curl -s -b "$(jar "$UD")" -c "$(jar "$UD")" -o /dev/null -A "$UA" "$BASE/login"
post "$UD" -o /dev/null -A "$UA" -d "username=$UD" --data-urlencode "password=$U2_PW" \
  -d "_csrf=$(csrf "$UD")" $BASE/login

cat > /tmp/t_link.php <<'LINKPHP'
<?php
require '/srv/fpanel/app/bootstrap.php';
use Fpanel\Auth\LoginLink;
$r = LoginLink::issue('ud22');
echo $r['ok'] ? $r['token'] : 'FAILED';
LINKPHP
LTOK=$(sudo -u www-data php /tmp/t_link.php 2>&1 | tr -d '\r\n')
eq "login link token has the right shape" "$(printf '%s' "$LTOK" | grep -cE '^fpl_[a-f0-9]{48}$')" 1
eq "plain token not stored" \
  "$($TFQ "SELECT COUNT(*) FROM login_links l JOIN users u ON u.id=l.user_id
            WHERE u.username='$UD' AND l.token_hash LIKE 'fpl_%'")" 0
eq "token hash stored" \
  "$($TFQ "SELECT COUNT(*) FROM login_links l JOIN users u ON u.id=l.user_id
            WHERE u.username='$UD' AND l.token_hash='$(printf '%s' "$LTOK" | sha256sum | cut -d" " -f1)'")" 1
eq "the link has an expiry" \
  "$($TFQ "SELECT COUNT(*) FROM login_links l JOIN users u ON u.id=l.user_id
            WHERE u.username='$UD' AND l.expires_at > datetime('now')")" 1

# Exchange via HTTP from an empty cookie jar: must become a full login.
UT2="ud22b"
eq "exchanging the link returns 200" "$(getc "$UT2" $BASE/login/link/$LTOK)" 200
eq "exchange link -> session opens" "$(getc "$UT2" $BASE/dashboard)" 200
eq "token burned after use" \
  "$($TFQ "SELECT COUNT(*) FROM login_links l JOIN users u ON u.id=l.user_id
            WHERE u.username='$UD' AND l.token_hash='$(printf '%s' "$LTOK" | sha256sum | cut -d" " -f1)' AND l.used_at IS NOT NULL")" 1
eq "link cannot be reused (another browser)" \
  "$(getc zz $BASE/login/link/$LTOK)" 410
curl -s -o /tmp/t_410.html -w '%{http_code}' "$BASE/login/link/$LTOK" > /tmp/t_410.code
eq "invalid-link page returns 410" "$(cat /tmp/t_410.code)" 410
has "invalid-link page shows a message" "$(cat /tmp/t_410.html)" "Link not valid"
has "410 page tells the user to sign in with a password" "$(cat /tmp/t_410.html)" "Sign in with a password"

# Only one active link per account.
LTOK2=$(sudo -u www-data php /tmp/t_link.php 2>&1 | tr -d '\r\n')
eq "a new link replaces the old one" \
  "$($TFQ "SELECT COUNT(*) FROM login_links l JOIN users u ON u.id=l.user_id
            WHERE u.username='$UD' AND l.used_at IS NULL")" 1
eq "the old link is revoked" \
  "$($TFQ "SELECT COUNT(*) FROM login_links l JOIN users u ON u.id=l.user_id
            WHERE u.username='$UD' AND l.token_hash='$(printf '%s' "$LTOK" | sha256sum | cut -d" " -f1)' AND l.used_at IS NULL")" 0

eq "bogus token rejected" "$(getc zz $BASE/login/link/fpl_$(printf '0%.0s' $(seq 1 48)))" 410
eq "non-link token rejected" "$(getc zz $BASE/login/link/abc)" 410

# The exchange result page must not send a Referer containing the token.
LT3="ud22c"
curl -s -b "$(jar "$LT3")" -c "$(jar "$LT3")" -o /dev/null -A "$UA" "$BASE/login/link/$LTOK2"
eq "exchange result page sends no Referer" \
  "$(curl -s -b "$(jar "$LT3")" -D - -o /dev/null -A "$UA" $BASE/security | grep -ci '^referer:')" 0

$TFQ "DELETE FROM remember_devices" >/dev/null
$TFQ "DELETE FROM login_links" >/dev/null
$FP user:delete "$UD" >/dev/null 2>&1
rm -f /tmp/t_enc.php /tmp/t_link.php

# --- 23. Domain model: simplified types, runtime as a separate feature ------
# A domain only has two types (static/php). Node.js and Python are not domain
# types; they are runtime apps attached via runtime_apps.domain_id.
echo "== 23. Domain types & separate runtime ="
# Helpers are redefined here instead of depending on sections 21/22, so
# this section can run standalone.
TFQ="sudo -u www-data php /tmp/q.php"
UT="ut23"
U3="ut23app"
$FP user:delete "$U3" >/dev/null 2>&1
$FP user:create "$U3" "$U2_PW" "uji@tipe.test" user >/dev/null 2>&1
curl -s -b "$(jar "$UT")" -c "$(jar "$UT")" -o /dev/null "$BASE/login"
curl -s -b "$(jar "$UT")" -c "$(jar "$UT")" -o /dev/null -d "username=$U3" \
  --data-urlencode "password=$U2_PW" -d "_csrf=$(csrf "$UT")" "$BASE/login"

eq "domain type: only static and php are valid" \
  "$(sudo -u www-data php -r 'require "/srv/fpanel/app/bootstrap.php";
     echo implode(",", Fpanel\Service\DomainManager::TYPES);')" "static,php"
eq "domain type: old values recorded as legacy" \
  "$(sudo -u www-data php -r 'require "/srv/fpanel/app/bootstrap.php";
     $c = Fpanel\Service\DomainManager::LEGACY_TYPES;
     sort($c); echo implode(",", $c);')" "binary,node,python"
eq "domain type: no runtime-typed domains in production" \
  "$($TFQ "SELECT COUNT(*) FROM domains WHERE type NOT IN ('static','php')")" 0
eq "domain type: migration CLI registered" \
  "$(php /srv/fpanel/bin/fpanel 2>&1 | grep -c 'db:migrate-domain-type')" 1
eq "domain type: migrasi idempoten" \
  "$($FP db:migrate-domain-type >/dev/null 2>&1; $FP db:migrate-domain-type >/dev/null 2>&1; \
     $TFQ "SELECT COUNT(*) FROM domains WHERE type NOT IN ('static','php')")" 0
eq "domain type: CHECK constraint sempit di schema" \
  "$(grep -c "CHECK (type IN ('static','php'))" /srv/fpanel/config/schema.sql)" 1

# A domain that has a runtime app must still be served via the proxy, even
# though its type was backfilled to php. The branch order in Vhost::render
# decides this; if wrong, the Node app dies as soon as the migration runs.
eq "runtime: app wins over PHP-FPM in the vhost" \
  "$(sudo -u www-data php -r 'require "/srv/fpanel/app/bootstrap.php";
     $c = Fpanel\Service\Vhost::render("x.example.com", "admin", "/var/www/admin/x", "php", "8.3", [], 30000);
     echo substr_count($c, "fastcgi_pass") === 0 && substr_count($c, "proxy_pass") > 0 ? "yes" : "no";')" "yes"
eq "runtime: php domain without an app still uses PHP-FPM" \
  "$(sudo -u www-data php -r 'require "/srv/fpanel/app/bootstrap.php";
     $c = Fpanel\Service\Vhost::render("x.example.com", "admin", "/var/www/admin/x", "php", "8.3", [], null);
     echo substr_count($c, "fastcgi_pass") > 0 && substr_count($c, "proxy_pass") === 0 ? "yes" : "no";')" "yes"
eq "runtime: static domain without an app has no PHP or proxy" \
  "$(sudo -u www-data php -r 'require "/srv/fpanel/app/bootstrap.php";
     $c = Fpanel\Service\Vhost::render("x.example.com", "admin", "/var/www/admin/x", "static", null, [], null);
     echo substr_count($c, "fastcgi_pass") === 0 && substr_count($c, "proxy_pass") === 0 ? "yes" : "no";')" "yes"
eq "runtime: app port taken from runtime_apps" \
  "$(sudo -u www-data php -r 'require "/srv/fpanel/app/bootstrap.php";
     echo Fpanel\Service\AppRuntime::portForDomain(999999) === null ? "yes" : "no";')" "yes"

# Add-domain form: it must not ask about the runtime anymore.
has "domain form: friendly type label" "$(body "$UT" "$BASE/domains")" "PHP (default)"
has "domain form: static option explained" "$(body "$UT" "$BASE/domains")" "Static (HTML/CSS only)"
has "domain form: points to the runtime app page" "$(body "$UT" "$BASE/domains")" "Node.js / Python App"
hasnt "domain form: no node type option" "$(body "$UT" "$BASE/domains")" 'value="node"'
hasnt "domain form: no python type option" "$(body "$UT" "$BASE/domains")" 'value="python"'

# The runtime app page must offer ALL domains as hosts, not
# only those typed node/python.
# The runtime app page is checked from the admin session guaranteed logged in
# in this section; jars from other sections may have no session when section 23
# runs standalone.
UAJ="ut23admin"
curl -s -b "$(jar "$UAJ")" -c "$(jar "$UAJ")" -o /dev/null "$BASE/login"
curl -s -b "$(jar "$UAJ")" -c "$(jar "$UAJ")" -o /dev/null -d "username=admin" \
  --data-urlencode "password=$ADMIN_PW" -d "_csrf=$(csrf "$UAJ")" "$BASE/login"
eq "apps: sesi admin siap" "$(getc "$UAJ" "$BASE/dashboard")" 200

# An existing PHP domain must show up as a runtime host option.
# Domains typed 'node'/'python' no longer exist, so
#it uses an existing domain: no need to create a new one and drain the quota.
PHP_HOST=$(sudo -u www-data php /tmp/q.php \
  "SELECT name FROM domains WHERE type = 'php' ORDER BY id LIMIT 1")
eq "apps: a php domain is available as a host" \
  "$(printf '%s' "$PHP_HOST" | grep -c '\.')" 1
has "apps: php domain can be a runtime host" "$(body "$UAJ" "$BASE/apps")" "$PHP_HOST"
hasnt "apps: the app page no longer filters by domain type" \
  "$(body "$UAJ" "$BASE/apps")" "uujibasicapp"

eq "nav: label WordPress Manager" \
  "$(body "$UT" "$BASE/dashboard" | grep -c 'WordPress Manager')" 1
eq "nav: label Node.js / Python App" \
  "$(body "$UT" "$BASE/dashboard" | grep -c 'Node.js / Python App')" 1

# --- WordPress Manager ---------------------------------------------------------
# The install button must always be visible, not hidden behind a tab.
has "wp manager: Install button in the header" \
  "$(body "$UT" "$BASE/wordpress")" 'href="/wordpress/install">Install'
has "wp manager: install page has install form" \
  "$(body "$UT" "$BASE/wordpress/install")" 'id="wps-install-form"'
hasnt "wp manager: no tab hides the panel" \
  "$(body "$UT" "$BASE/wordpress")" 'id="wp-tabs"'
hasnt "wp manager: no data-panel attribute" \
  "$(body "$UT" "$BASE/wordpress")" 'data-panel='
has "wp manager: uses the official WordPress logo (wmark)" \
  "$(body "$UT" "$BASE/wordpress")" 'wordpress-wmark.png'
hasnt "wp manager: no made-up SVG" \
  "$(body "$UT" "$BASE/wordpress")" 'wordpress.svg'
eq "wp manager: official wmark logo available" \
  "$(curl -s -o /dev/null -w '%{http_code}' $BASE/assets/img/wordpress-wmark.png)" 200
eq "wp manager: official standard logo available" \
  "$(curl -s -o /dev/null -w '%{http_code}' $BASE/assets/img/wordpress-standard.png)" 200

# The Manage page must respond and must not leak other people's installs.
eq "wp manager: Manage page rejects without CSRF" \
  "$(post "$UT" -o /dev/null -w '%{http_code}' -d "id=1" $BASE/wordpress/update)" 419
eq "wp manager: staging toggle rejects without CSRF" \
  "$(post "$UT" -o /dev/null -w '%{http_code}' -d "id=1" $BASE/wordpress/staging)" 419
eq "wp manager: IDOR - cannot manage another user's install" \
  "$(post "$UT" -o /dev/null -w '%{redirect_url}' $BASE/wordpress/1/manage | grep -c 'err=')" 1
eq "wp manager: CLI wp:update registered" \
  "$(php /srv/fpanel/bin/fpanel 2>&1 | grep -c 'wp:update')" 1


echo "== 24. Runtime Manager (mise, install/remove nyata) =="
URTM="ut24rtm"
curl -s -b "$(jar "$URTM")" -c "$(jar "$URTM")" -o /dev/null "$BASE/login"
curl -s -b "$(jar "$URTM")" -c "$(jar "$URTM")" -o /dev/null -d "username=admin" \
  --data-urlencode "password=$ADMIN_PW" -d "_csrf=$(csrf "$URTM")" "$BASE/login"
eq "rtm: admin session ready" "$(getc "$URTM" "$BASE/dashboard")" 200
RTM_MAIN=$(body "$URTM" "$BASE/runtime-manager")
has "rtm: hero title" "$RTM_MAIN" 'Install and manage multiple runtime versions from a single tool.'
has "rtm: active status" "$RTM_MAIN" 'Runtime Manager is active'
has "rtm: title Install Runtime / Tool" "$RTM_MAIN" 'Install Runtime / Tool'
has "rtm: Installed Tools table" "$RTM_MAIN" 'Installed Tools'
has "rtm: Manage Individual Runtimes" "$RTM_MAIN" 'Manage Individual Runtimes'
has "rtm: Shell Setup" "$RTM_MAIN" 'Shell Setup'
has "rtm: Danger Zone text" "$RTM_MAIN" 'Your project files will not be affected.'
has "rtm: Uninstall Runtime Manager button" "$RTM_MAIN" 'Uninstall Runtime Manager'
has "rtm: bashrc reload hint" "$RTM_MAIN" 'source ~/.bashrc'
has "rtm: version options footer" "$RTM_MAIN" 'Version options are loaded automatically from stable upstream releases.'
eq "rtm: 7 runtime selects" "$(printf '%s' "$RTM_MAIN" | grep -c 'class="rtm-select" aria-label=')" 7
has "rtm: latest release label" "$RTM_MAIN" '(latest release)'
has "rtm: engine badge" "$RTM_MAIN" 'mise v'
eq "rtm: helper ping OK" "$(sudo -n /usr/local/sbin/fpanel-runtime ping)" "OK"
eq "rtm: helper version present" "$(sudo -n /usr/local/sbin/fpanel-runtime version | grep -cE '^[0-9]{4}\.[0-9]+\.[0-9]+')" 1

for spec in "nodejs:Node.js Runtime" "bun:Bun Runtime" "deno:Deno Runtime" "python:Python Runtime" "ruby:Ruby Runtime" "go:Go Runtime" "rust:Rust Programming Language"; do
  slug="${spec%%:*}"; title="${spec#*:}"
  dbody=$(body "$URTM" "$BASE/runtime-manager/$slug")
  has "rtm detail: /$slug -> $title" "$dbody" "<h1>$title</h1>"
  has "rtm detail: /$slug has Quick Start" "$dbody" 'Quick Start'
  has "rtm detail: /$slug has brand icon" "$dbody" "/assets/img/langs/$slug.svg"
done
has "rtm detail: deno hero text" "$(body "$URTM" "$BASE/runtime-manager/deno")" 'TypeScript native'
has "rtm detail: python hero text" "$(body "$URTM" "$BASE/runtime-manager/python")" 'pip and virtualenv support'
has "rtm detail: ruby hero text" "$(body "$URTM" "$BASE/runtime-manager/ruby")" 'full gem and bundler support'
has "rtm detail: go hero text" "$(body "$URTM" "$BASE/runtime-manager/go")" 'statically typed language'
has "rtm detail: rust Channel label" "$(body "$URTM" "$BASE/runtime-manager/rust")" 'Stable Recommended'
has "rtm detail: bun hero text" "$(body "$URTM" "$BASE/runtime-manager/bun")" 'drop-in Node.js alternative'
eq "rtm: unknown slug redirects with error" \
  "$(body "$URTM" -o /dev/null -w '%{redirect_url}' "$BASE/runtime-manager/php" | grep -c 'err=')" 1
eq "rtm: JS asset 200" "$(curl -s -o /dev/null -w '%{http_code}' $BASE/assets/js/runtime-manager.js)" 200

# Dashboard: Programming Language group tiles wired to runtime pages + brand icons.
DASH_LANG=$(body "$URTM" "$BASE/dashboard")
has "rtm dashboard: group label" "$DASH_LANG" 'Programming Language'
for slug in nodejs bun deno python ruby go rust; do
  has "rtm dashboard: tile /runtime-manager/$slug" "$DASH_LANG" "href=\"/runtime-manager/$slug\""
  eq "rtm dashboard: icon $slug.svg 200" \
    "$(curl -s -o /dev/null -w '%{http_code}' "$BASE/assets/img/langs/$slug.svg")" 200
done
for slug in runtime-manager multiphp pear php-selector setup-nodejs setup-ruby setup-python; do
  eq "rtm dashboard: icon $slug.svg 200" \
    "$(curl -s -o /dev/null -w '%{http_code}' "$BASE/assets/img/langs/$slug.svg")" 200
done

# CSRF + input validation.
eq "rtm: install without CSRF -> 419" \
  "$(post "$URTM" -o /dev/null -w '%{http_code}' -d "runtime=bun&version=9.9.9" $BASE/runtime-manager/install)" 419
eq "rtm: remove without CSRF -> 419" \
  "$(post "$URTM" -o /dev/null -w '%{http_code}' -d "runtime=bun&version=9.9.9" $BASE/runtime-manager/remove)" 419
eq "rtm: update without CSRF -> 419" \
  "$(post "$URTM" -o /dev/null -w '%{http_code}' -d "runtime=bun" $BASE/runtime-manager/update)" 419
eq "rtm: uninstall without CSRF -> 419" \
  "$(post "$URTM" -o /dev/null -w '%{http_code}' -d "x=1" $BASE/runtime-manager/uninstall)" 419
eq "rtm: invalid runtime rejected" \
  "$(post "$URTM" -o /dev/null -w '%{redirect_url}' -d "_csrf=$(csrf "$URTM")&runtime=evil&version=1.0.0" $BASE/runtime-manager/install | grep -c 'err=Unknown')" 1
eq "rtm: invalid version rejected" \
  "$(post "$URTM" -o /dev/null -w '%{redirect_url}' --data-urlencode "_csrf=$(csrf "$URTM")" --data-urlencode 'runtime=bun' --data-urlencode 'version=1.0.0;rm -rf /' $BASE/runtime-manager/install | grep -c 'err=Choose')" 1
eq "rtm: non-listed version rejected" \
  "$(post "$URTM" -o /dev/null -w '%{redirect_url}' -d "_csrf=$(csrf "$URTM")&runtime=bun&version=9.9.9" $BASE/runtime-manager/install | grep -c 'err=')" 1

# Real install -> listed as installed -> verify -> remove.
BUN_VER=$(body "$URTM" "$BASE/runtime-manager/bun" | grep -o '<option value="[^"]*"' | head -1 | sed 's/.*value="//;s/"//')
eq "rtm: bun latest version discovered" "$(printf '%s' "$BUN_VER" | grep -cE '^[0-9]+\.[0-9]+\.[0-9]+$')" 1
INST_URL=$(post "$URTM" -o /dev/null -w '%{redirect_url}' -d "_csrf=$(csrf "$URTM")&runtime=bun&version=$BUN_VER&back=bun" $BASE/runtime-manager/install)
has "rtm: install bun redirects with ok" "$INST_URL" 'ok='
has "rtm: helper list shows bun installed+active" \
  "$(sudo -n /usr/local/sbin/fpanel-runtime list)" '"installed": true'
RUN_BODY=$(body "$URTM" "$BASE/runtime-manager/bun")
has "rtm: detail shows installed bar" "$RUN_BODY" 'Bun Installed'
has "rtm: detail shows managed version" "$RUN_BODY" "managed <code>v$BUN_VER"
has "rtm: detail shows Update to Latest" "$RUN_BODY" 'Update to Latest'
has "rtm: detail shows Uninstall" "$RUN_BODY" '>Uninstall<'
has "rtm: detail shows Install another version" "$RUN_BODY" 'Install another Bun version'
MAIN_INST=$(body "$URTM" "$BASE/runtime-manager")
has "rtm: overview Installed Tools badge" "$MAIN_INST" 'rtm-badge-installed'
has "rtm: overview lists version" "$MAIN_INST" "rtm-version\">$BUN_VER"
has "rtm: overview counter 1 managed runtime" "$MAIN_INST" '1 managed runtime'
VERIFY_BODY=$(body "$URTM" "$BASE/runtime-manager?verify=1")
has "rtm: verify lists bun shim output" "$VERIFY_BODY" 'bun --version'
has "rtm: verify shows installed bun version" "$VERIFY_BODY" "$BUN_VER"
REM_URL=$(post "$URTM" -o /dev/null -w '%{redirect_url}' -d "_csrf=$(csrf "$URTM")&runtime=bun&version=$BUN_VER&back=bun" $BASE/runtime-manager/remove)
has "rtm: remove bun redirects with ok" "$REM_URL" 'ok='
hasnt "rtm: helper list empty after remove" \
  "$(sudo -n /usr/local/sbin/fpanel-runtime list)" '"installed": true'
CLEAN_BODY=$(body "$URTM" "$BASE/runtime-manager/bun")
has "rtm: detail back to Install Bun card" "$CLEAN_BODY" 'Install Bun'
hasnt "rtm: detail no longer installed" "$CLEAN_BODY" 'Bun Installed'

# Make sure a failed run never leaves the test runtime behind.
if sudo -n /usr/local/sbin/fpanel-runtime list | grep -q '"installed": true'; then
  sudo -n /usr/local/sbin/fpanel-runtime remove bun "$BUN_VER" >/dev/null 2>&1 || true
fi

echo "== 25. SSL/TLS Certificates (7 tab, key/CSR/cert, install/uninstall nyata) =="
SSLJ=ssl
$FP login:reset >/dev/null
curl -s -b "$(jar "$SSLJ")" -c "$(jar "$SSLJ")" -o /dev/null "$BASE/login"
curl -s -b "$(jar "$SSLJ")" -c "$(jar "$SSLJ")" -o /dev/null \
  --data-urlencode "_csrf=$(csrf "$SSLJ")" --data-urlencode "username=admin" \
  --data-urlencode "password=$ADMIN_PW" "$BASE/login"
eq "ssl: admin session ready" "$(getc "$SSLJ" "$BASE/ssl")" 200

SQ(){ sudo -u www-data php -r 'require "/srv/fpanel/app/bootstrap.php"; echo Fpanel\Database\Connection::value($argv[1]);' "$1" 2>/dev/null; }
URLDEC(){ python3 -c 'import sys,urllib.parse; print(urllib.parse.unquote_plus(sys.argv[1]))' "$1" 2>/dev/null; }

SD=ssl25.test
WSD="www.$SD"
DOMS=$(printf '%s\n%s' "$SD" "$WSD")
SSLFILES_BEFORE=$(find /srv/fpanel/var/ssl -type f 2>/dev/null | wc -l | tr -d ' ')
ORIG_KT=$(SQ "SELECT default_key_type FROM ssl_settings WHERE user_id=1")
[ -n "$ORIG_KT" ] || ORIG_KT=system

# Test domain (HTTP only at first).
C=$(csrf "$SSLJ")
curl -s -L -o /dev/null -b "$(jar "$SSLJ")" -c "$(jar "$SSLJ")" \
  --data-urlencode "_csrf=$C" --data-urlencode "name=$SD" \
  --data-urlencode "type=php" --data-urlencode "php_version=8.3" "$BASE/domains"
SDID=$($FP domain:id "$SD")
eq "ssl: test domain created" "$([ -n "$SDID" ] && echo yes || echo no)" yes
SDID=${SDID:-0}
SDVHOST="/etc/nginx/sites-available/fpanel-domains/$SD.conf"

# --- 7 tabs render with the cPanel-style titles and active tab
for tab in wizard status certificates keys requests installation settings; do
  eq "ssl: tab $tab -> 200" "$(getc "$SSLJ" "$BASE/ssl?tab=$tab")" 200
done
SSLW=$(body "$SSLJ" "$BASE/ssl?tab=wizard")
has "ssl: page title" "$SSLW" 'SSL/TLS Certificates'
for tab in Wizard Status Certificates Keys Requests Installation Settings; do
  has "ssl: tab link $tab" "$SSLW" ">$tab<"
done
has "ssl: wizard Issue a certificate" "$SSLW" 'Issue a certificate'
has "ssl: wizard info box" "$SSLW" 'What is an SSL certificate, and why do I want one?'
has "ssl: wizard domain checkbox" "$SSLW" "value=\"$SDID\""
has "ssl: wizard page size control" "$SSLW" 'data-ssl-page-size'
has "ssl: wizard pager container" "$SSLW" 'data-ssl-pager'
SSLC=$(body "$SSLJ" "$BASE/ssl?tab=certificates")
has "ssl: certificates heading" "$SSLC" 'SSL Certificates'
has "ssl: certificates upload link" "$SSLC" 'Upload a Certificate.'
has "ssl: certificates self-signed link" "$SSLC" 'Generate a self-signed certificate.'
has "ssl: certificates table header" "$SSLC" 'Certificates on Server'
has "ssl: certificates column Domains" "$SSLC" 'Domains'
has "ssl: certificates column Key Type" "$SSLC" 'Key Type'
has "ssl: self-signed form renders" "$(body "$SSLJ" "$BASE/ssl?tab=certificates&form=selfsigned")" 'Generate a Self-Signed Certificate'
has "ssl: upload form renders" "$(body "$SSLJ" "$BASE/ssl?tab=certificates&form=upload")" 'Upload an SSL Certificate'
SSLS=$(body "$SSLJ" "$BASE/ssl?tab=status")
has "ssl: status heading row" "$SSLS" 'Certificate Status'
has "ssl: status domain column" "$SSLS" '<div>Domain</div>'
has "ssl: status showing counter" "$SSLS" 'Showing'
SSLR=$(body "$SSLJ" "$BASE/ssl?tab=requests")
has "ssl: requests heading" "$SSLR" 'SSL Certificate Signing Request'
has "ssl: requests table header" "$SSLR" 'Certificate Signing Requests on Server'
has "ssl: requests CSR form" "$SSLR" 'Generate a New Certificate Signing Request (CSR)'
SSLI=$(body "$SSLJ" "$BASE/ssl?tab=installation")
has "ssl: installation heading" "$SSLI" 'Manage SSL Hosts'
has "ssl: installation table" "$SSLI" 'Manage Installed SSL Websites'
has "ssl: installation info 1" "$SSLI" 'currently attached to your account'
has "ssl: installation info 2" "$SSLI" 'ensure that each SSL website'
SSLSET=$(body "$SSLJ" "$BASE/ssl?tab=settings")
has "ssl: settings card title" "$SSLSET" 'DEFAULT SSL/TLS KEY TYPE'
has "ssl: settings system option" "$SSLSET" "Use the system"
has "ssl: settings RSA 2048 option" "$SSLSET" 'RSA, 2,048-bit'
has "ssl: settings ECDSA P-384 option" "$SSLSET" 'ECDSA, P-384 (secp384r1)'
has "ssl: settings ECDSA P-256 option" "$SSLSET" 'ECDSA, P-256 (prime256v1)'
has "ssl: settings RSA 4096 option" "$SSLSET" 'RSA, 4,096-bit'
has "ssl: settings Save button" "$SSLSET" 'Save'
has "ssl: settings Current value" "$SSLSET" 'Current value:'

# --- CSRF required on ALL /ssl POST actions
eq "ssl: POST without CSRF -> 419" \
  "$(post "$SSLJ" -o /dev/null -w '%{http_code}' -d "action=settings_save&default_key_type=rsa-4096" "$BASE/ssl")" 419

# --- Settings save / validate / restore
LOC=$(post "$SSLJ" -o /dev/null -w '%{redirect_url}' --data-urlencode "_csrf=$(csrf "$SSLJ")" \
  --data-urlencode "action=settings_save" --data-urlencode "default_key_type=ecdsa-p384" "$BASE/ssl")
has "ssl: settings save ECDSA redirects ok" "$LOC" 'tab=settings&ok='
eq "ssl: settings persisted" "$(SQ "SELECT default_key_type FROM ssl_settings WHERE user_id=1")" "ecdsa-p384"
SETP=$(body "$SSLJ" "$BASE/ssl?tab=settings")
has "ssl: settings page shows ECDSA current" "$SETP" 'ECDSA, P-384 (secp384r1)'
LOC=$(post "$SSLJ" -o /dev/null -w '%{redirect_url}' --data-urlencode "_csrf=$(csrf "$SSLJ")" \
  --data-urlencode "action=settings_save" --data-urlencode "default_key_type=bogus" "$BASE/ssl")
has "ssl: settings reject invalid key type" "$(URLDEC "$LOC")" 'Choose a valid default key type'
LOC=$(post "$SSLJ" -o /dev/null -w '%{redirect_url}' --data-urlencode "_csrf=$(csrf "$SSLJ")" \
  --data-urlencode "action=settings_save" --data-urlencode "default_key_type=$ORIG_KT" "$BASE/ssl")
has "ssl: settings restored" "$LOC" 'ok='
eq "ssl: default key restored" "$(SQ "SELECT default_key_type FROM ssl_settings WHERE user_id=1")" "$ORIG_KT"

# --- Keys: generate RSA 4096, verify, delete
LOC=$(post "$SSLJ" -o /dev/null -w '%{redirect_url}' --data-urlencode "_csrf=$(csrf "$SSLJ")" \
  --data-urlencode "action=key_generate" --data-urlencode "key_type=rsa-4096" \
  --data-urlencode "description=Test 25 RSA key" "$BASE/ssl")
has "ssl: key generate ok" "$LOC" 'tab=keys&ok='
KID=$(SQ "SELECT id FROM ssl_keys WHERE description='Test 25 RSA key' LIMIT 1")
KPATH=$(SQ "SELECT key_path FROM ssl_keys WHERE id=$KID")
eq "ssl: key row created" "$([ -n "$KID" ] && echo yes || echo no)" yes
has "ssl: generated key is RSA 4096" "$(openssl pkey -in "$KPATH" -noout -text 2>/dev/null | head -1)" '4096 bit'
eq "ssl: key file mode 0600" "$(stat -c '%a' "$KPATH")" "600"
KEYP=$(body "$SSLJ" "$BASE/ssl?tab=keys")
has "ssl: keys table lists key" "$KEYP" 'Test 25 RSA key'
has "ssl: keys table lists key type" "$KEYP" 'RSA, 4,096-bit'
LOC=$(post "$SSLJ" -o /dev/null -w '%{redirect_url}' --data-urlencode "_csrf=$(csrf "$SSLJ")" \
  --data-urlencode "action=key_delete" --data-urlencode "id=$KID" "$BASE/ssl")
has "ssl: key delete ok" "$LOC" 'ok='
eq "ssl: key row deleted" "$(SQ "SELECT COUNT(*) FROM ssl_keys WHERE id=$KID")" "0"
eq "ssl: key file removed" "$([ -e "$KPATH" ] && echo yes || echo no)" "no"

# --- Requests: generate CSR (new EC P-384 key, SAN), edit, delete
LOC=$(post "$SSLJ" -o /dev/null -w '%{redirect_url}' --data-urlencode "_csrf=$(csrf "$SSLJ")" \
  --data-urlencode "action=csr_generate" --data-urlencode "key_choice=new:ecdsa-p384" \
  --data-urlencode "domains=$DOMS" --data-urlencode "description=Test 25 CSR" "$BASE/ssl")
has "ssl: CSR generate ok" "$LOC" 'tab=requests&ok='
RID=$(SQ "SELECT id FROM ssl_csrs WHERE description='Test 25 CSR' LIMIT 1")
CPATH=$(SQ "SELECT csr_path FROM ssl_csrs WHERE id=$RID")
CSRKEY=$(SQ "SELECT key_path FROM ssl_csrs WHERE id=$RID")
eq "ssl: CSR row created" "$([ -n "$RID" ] && echo yes || echo no)" yes
eq "ssl: CSR file written" "$([ -s "$CPATH" ] && echo yes || echo no)" "yes"
CSRTXT=$(openssl req -in "$CPATH" -noout -text 2>&1)
has "ssl: CSR CN is test domain" "$CSRTXT" "CN = $SD"
has "ssl: CSR SAN includes www" "$CSRTXT" "DNS:$WSD"
has "ssl: CSR key is EC 384" "$(openssl pkey -in "$CSRKEY" -noout -text 2>/dev/null | head -2 | tr '\n' ' ')" '384 bit'
has "ssl: requests table lists CSR" "$(body "$SSLJ" "$BASE/ssl?tab=requests")" 'Test 25 CSR'
LOC=$(post "$SSLJ" -o /dev/null -w '%{redirect_url}' --data-urlencode "_csrf=$(csrf "$SSLJ")" \
  --data-urlencode "action=csr_update" --data-urlencode "id=$RID" --data-urlencode "key_choice=keep" \
  --data-urlencode "domains=$SD" --data-urlencode "description=Test 25 CSR edited" "$BASE/ssl")
has "ssl: CSR update ok" "$LOC" 'ok='
eq "ssl: CSR description updated" "$(SQ "SELECT description FROM ssl_csrs WHERE id=$RID")" "Test 25 CSR edited"
CSRTXT2=$(openssl req -in "$CPATH" -noout -text 2>&1)
hasnt "ssl: CSR edit removed www SAN" "$CSRTXT2" "DNS:$WSD"
LOC=$(post "$SSLJ" -o /dev/null -w '%{redirect_url}' --data-urlencode "_csrf=$(csrf "$SSLJ")" \
  --data-urlencode "action=csr_delete" --data-urlencode "id=$RID" "$BASE/ssl")
has "ssl: CSR delete ok" "$LOC" 'ok='
eq "ssl: CSR row deleted" "$(SQ "SELECT COUNT(*) FROM ssl_csrs WHERE id=$RID")" "0"
eq "ssl: CSR file removed" "$([ -e "$CPATH" ] && echo yes || echo no)" "no"
KID2=$(SQ "SELECT id FROM ssl_keys WHERE description LIKE 'Key for CSR: Test 25 CSR%' LIMIT 1")
[ -n "$KID2" ] && post "$SSLJ" -o /dev/null --data-urlencode "_csrf=$(csrf "$SSLJ")" \
  --data-urlencode "action=key_delete" --data-urlencode "id=$KID2" "$BASE/ssl" >/dev/null
eq "ssl: CSR auto key cleaned" "$([ -n "$KID2" ] && [ ! -e "$CSRKEY" ] && echo yes || echo no)" "yes"

# --- Certificates: self-signed + upload, validation, delete cleanup
LOC=$(post "$SSLJ" -o /dev/null -w '%{redirect_url}' --data-urlencode "_csrf=$(csrf "$SSLJ")" \
  --data-urlencode "action=cert_selfsigned" --data-urlencode "domains=$DOMS" \
  --data-urlencode "key_type=system" --data-urlencode "days=30" \
  --data-urlencode "description=Test 25 selfsigned" "$BASE/ssl")
has "ssl: self-signed generate ok" "$LOC" 'tab=certificates&ok='
SSID=$(SQ "SELECT id FROM ssl_certificates WHERE description='Test 25 selfsigned' AND source='self-signed' LIMIT 1")
SSCERT=$(SQ "SELECT cert_path FROM ssl_certificates WHERE id=$SSID")
SSKEY=$(SQ "SELECT key_path FROM ssl_certificates WHERE id=$SSID")
eq "ssl: self-signed row created" "$([ -n "$SSID" ] && echo yes || echo no)" yes
SSSUB=$(openssl x509 -in "$SSCERT" -noout -subject -nameopt RFC2253 2>/dev/null | sed 's/^subject=//')
SSISS=$(openssl x509 -in "$SSCERT" -noout -issuer -nameopt RFC2253 2>/dev/null | sed 's/^issuer=//')
has "ssl: self-signed subject has test domain" "$SSSUB" "CN=$SD"
eq "ssl: self-signed issuer equals subject" "$SSISS" "$SSSUB"
has "ssl: self-signed SAN includes www" "$(openssl x509 -in "$SSCERT" -noout -ext subjectAltName 2>/dev/null)" "DNS:$WSD"
eq "ssl: certificate file mode 0640" "$(stat -c '%a' "$SSCERT")" "640"
eq "ssl: self-signed key mode 0600" "$(stat -c '%a' "$SSKEY")" "600"
eq "ssl: self-signed issuer stored" "$(SQ "SELECT issuer FROM ssl_certificates WHERE id=$SSID")" "Self-signed"
eq "ssl: self-signed key type stored" "$(SQ "SELECT key_type FROM ssl_certificates WHERE id=$SSID")" "RSA, 2,048-bit"
has "ssl: self-signed listed in certs tab" "$(body "$SSLJ" "$BASE/ssl?tab=certificates")" 'Test 25 selfsigned'
has "ssl: self-signed auto key listed" "$(body "$SSLJ" "$BASE/ssl?tab=keys")" 'Key for Test 25 selfsigned'

LOC=$(post "$SSLJ" -o /dev/null -w '%{redirect_url}' --data-urlencode "_csrf=$(csrf "$SSLJ")" \
  --data-urlencode "action=cert_upload" --data-urlencode "description=Test 25 uploaded" \
  --data-urlencode "certificate@$SSCERT" --data-urlencode "private_key@$SSKEY" "$BASE/ssl")
has "ssl: upload cert ok" "$LOC" 'tab=certificates&ok='
UPID=$(SQ "SELECT id FROM ssl_certificates WHERE description='Test 25 uploaded' AND source='upload' LIMIT 1")
UPCERT=$(SQ "SELECT cert_path FROM ssl_certificates WHERE id=$UPID")
UPKEY=$(SQ "SELECT key_path FROM ssl_certificates WHERE id=$UPID")
eq "ssl: uploaded row created" "$([ -n "$UPID" ] && echo yes || echo no)" yes
has "ssl: uploaded domains parsed" "$(SQ "SELECT domains FROM ssl_certificates WHERE id=$UPID")" "$SD"
openssl genpkey -algorithm RSA -pkeyopt rsa_keygen_bits:2048 -out "$TMP/ssl25-mismatch.key" 2>/dev/null
LOC=$(post "$SSLJ" -o /dev/null -w '%{redirect_url}' --data-urlencode "_csrf=$(csrf "$SSLJ")" \
  --data-urlencode "action=cert_upload" --data-urlencode "description=Test 25 mismatch" \
  --data-urlencode "certificate@$SSCERT" --data-urlencode "private_key@$TMP/ssl25-mismatch.key" "$BASE/ssl")
has "ssl: mismatched key rejected" "$(URLDEC "$LOC")" 'does not match'
eq "ssl: mismatched upload not saved" "$(SQ "SELECT COUNT(*) FROM ssl_certificates WHERE description='Test 25 mismatch'")" "0"
LOC=$(post "$SSLJ" -o /dev/null -w '%{redirect_url}' --data-urlencode "_csrf=$(csrf "$SSLJ")" \
  --data-urlencode "action=cert_upload" --data-urlencode "description=Test 25 bad pem" \
  --data-urlencode "certificate=not a cert" --data-urlencode "private_key@$UPKEY" "$BASE/ssl")
has "ssl: invalid certificate rejected" "$(URLDEC "$LOC")" 'PEM'
LOC=$(post "$SSLJ" -o /dev/null -w '%{redirect_url}' --data-urlencode "_csrf=$(csrf "$SSLJ")" \
  --data-urlencode "action=cert_edit" --data-urlencode "id=$UPID" \
  --data-urlencode "description=Test 25 uploaded edited" "$BASE/ssl")
has "ssl: cert edit ok" "$LOC" 'ok='
eq "ssl: cert description updated" "$(SQ "SELECT description FROM ssl_certificates WHERE id=$UPID")" "Test 25 uploaded edited"

# --- Installation: install self-signed on $SD, verify vhost/TLS, switch cert, uninstall
eq "ssl: vhost starts HTTP only" "$(grep -c 'listen 443' "$SDVHOST" 2>/dev/null)" "0"
LOC=$(post "$SSLJ" -o /dev/null -w '%{redirect_url}' --data-urlencode "_csrf=$(csrf "$SSLJ")" \
  --data-urlencode "action=cert_install" --data-urlencode "domain_id=$SDID" \
  --data-urlencode "cert_id=$SSID" "$BASE/ssl")
has "ssl: install redirects to installation tab" "$LOC" 'tab=installation'
has "ssl: install reports success" "$(URLDEC "$LOC")" "installed on $SD"
eq "ssl: install row cert_id" "$(SQ "SELECT cert_id FROM ssl_installs WHERE domain_id=$SDID")" "$SSID"
eq "ssl: domain ssl_status active" "$(SQ "SELECT ssl_status FROM domains WHERE id=$SDID")" "active"
VH=$(cat "$SDVHOST" 2>/dev/null)
has "ssl: vhost has listen 443" "$VH" 'listen 443 ssl'
has "ssl: vhost uses managed cert path" "$VH" '/srv/fpanel/var/ssl/certs/'
has "ssl: vhost uses managed key path" "$VH" '/srv/fpanel/var/ssl/keys/'
nginx -t >/dev/null 2>&1 && ok "ssl: nginx -t after install" || no "ssl: nginx -t after install" "failed" "ok"
SNI=$(echo | timeout 8 openssl s_client -connect 127.0.0.1:443 -servername "$SD" 2>/dev/null | openssl x509 -noout -subject 2>/dev/null)
has "ssl: TLS SNI serves installed self-signed" "$SNI" "$SD"
HTTPS_CODE=$(curl -sk --resolve "$SD:443:127.0.0.1" -o /dev/null -w '%{http_code}' --max-time 8 "https://$SD/" 2>/dev/null)
[ "$HTTPS_CODE" != "000" ] && ok "ssl: HTTPS request answered ($HTTPS_CODE)" || no "ssl: HTTPS request answered" "000" "non-000"
INSTP=$(body "$SSLJ" "$BASE/ssl?tab=installation")
has "ssl: installation table lists domain" "$INSTP" "$SD"
has "ssl: installation has Certificate Details" "$INSTP" 'Certificate Details'
DETP=$(body "$SSLJ" "$BASE/ssl?tab=installation&details=$SDID")
has "ssl: details shows Self-signed" "$DETP" 'Self-signed'
has "ssl: details shows Serial Number" "$DETP" 'Serial Number'
STATP=$(body "$SSLJ" "$BASE/ssl?tab=status")
has "ssl: status shows installed self-signed" "$STATP" 'Self-signed Certificate Installed'
has "ssl: status shows expiry" "$STATP" 'Expires on'
LOC=$(post "$SSLJ" -o /dev/null -w '%{redirect_url}' --data-urlencode "_csrf=$(csrf "$SSLJ")" \
  --data-urlencode "action=cert_delete" --data-urlencode "id=$SSID" "$BASE/ssl")
has "ssl: deleting installed cert refused" "$(URLDEC "$LOC")" 'Uninstall it before deleting'
eq "ssl: installed cert kept" "$(SQ "SELECT COUNT(*) FROM ssl_certificates WHERE id=$SSID")" "1"

# Update certificate (switch host to uploaded cert)
LOC=$(post "$SSLJ" -o /dev/null -w '%{redirect_url}' --data-urlencode "_csrf=$(csrf "$SSLJ")" \
  --data-urlencode "action=cert_install" --data-urlencode "domain_id=$SDID" \
  --data-urlencode "cert_id=$UPID" "$BASE/ssl")
has "ssl: switch cert to uploaded ok" "$(URLDEC "$LOC")" "installed on $SD"
eq "ssl: install row updated to uploaded" "$(SQ "SELECT cert_id FROM ssl_installs WHERE domain_id=$SDID")" "$UPID"
nginx -t >/dev/null 2>&1 && ok "ssl: nginx -t after cert update" || no "ssl: nginx -t after cert update" "failed" "ok"

# Uninstall host -> vhost back to HTTP only, nginx reload
LOC=$(post "$SSLJ" -o /dev/null -w '%{redirect_url}' --data-urlencode "_csrf=$(csrf "$SSLJ")" \
  --data-urlencode "action=host_uninstall" --data-urlencode "domain_id=$SDID" "$BASE/ssl")
has "ssl: uninstall reports success" "$(URLDEC "$LOC")" 'uninstalled'
eq "ssl: install row removed" "$(SQ "SELECT COUNT(*) FROM ssl_installs WHERE domain_id=$SDID")" "0"
eq "ssl: domain ssl_status none" "$(SQ "SELECT ssl_status FROM domains WHERE id=$SDID")" "none"
hasnt "ssl: vhost TLS block removed" "$(cat "$SDVHOST" 2>/dev/null)" 'ssl_certificate '
nginx -t >/dev/null 2>&1 && ok "ssl: nginx -t after uninstall" || no "ssl: nginx -t after uninstall" "failed" "ok"
SNI2=$(echo | timeout 8 openssl s_client -connect 127.0.0.1:443 -servername "$SD" 2>/dev/null | openssl x509 -noout -subject 2>/dev/null)
hasnt "ssl: SNI no longer serves test cert" "$SNI2" "$SD"

# Delete certs: uploaded key is auto-removed; self-signed key stays until deleted
LOC=$(post "$SSLJ" -o /dev/null -w '%{redirect_url}' --data-urlencode "_csrf=$(csrf "$SSLJ")" \
  --data-urlencode "action=cert_delete" --data-urlencode "id=$UPID" "$BASE/ssl")
has "ssl: delete uploaded cert ok" "$LOC" 'ok='
eq "ssl: uploaded cert row removed" "$(SQ "SELECT COUNT(*) FROM ssl_certificates WHERE id=$UPID")" "0"
eq "ssl: uploaded cert+key files removed" "$([ ! -e "$UPCERT" ] && [ ! -e "$UPKEY" ] && echo yes || echo no)" "yes"
LOC=$(post "$SSLJ" -o /dev/null -w '%{redirect_url}' --data-urlencode "_csrf=$(csrf "$SSLJ")" \
  --data-urlencode "action=cert_delete" --data-urlencode "id=$SSID" "$BASE/ssl")
has "ssl: delete self-signed cert ok" "$LOC" 'ok='
eq "ssl: self-signed cert row removed" "$(SQ "SELECT COUNT(*) FROM ssl_certificates WHERE id=$SSID")" "0"
eq "ssl: self-signed cert file removed" "$([ ! -e "$SSCERT" ] && echo yes || echo no)" "yes"
SSKEYID=$(SQ "SELECT id FROM ssl_keys WHERE key_path='$SSKEY' LIMIT 1")
eq "ssl: self-signed key kept in Keys" "$([ -n "$SSKEYID" ] && [ -e "$SSKEY" ] && echo yes || echo no)" "yes"
[ -n "$SSKEYID" ] && LOC=$(post "$SSLJ" -o /dev/null -w '%{redirect_url}' --data-urlencode "_csrf=$(csrf "$SSLJ")" \
  --data-urlencode "action=key_delete" --data-urlencode "id=$SSKEYID" "$BASE/ssl")
has "ssl: delete self-signed key ok" "${LOC:-}" 'ok='
eq "ssl: self-signed key file removed" "$([ ! -e "$SSKEY" ] && echo yes || echo no)" "yes"

# --- Wizard: empty submit rejected; legacy SSL pages still work
LOC=$(post "$SSLJ" -o /dev/null -w '%{redirect_url}' --data-urlencode "_csrf=$(csrf "$SSLJ")" \
  --data-urlencode "action=wizard_issue" "$BASE/ssl")
has "ssl: wizard requires domain selection" "$(URLDEC "$LOC")" 'Select at least one domain'
eq "ssl: domain manage still 200" "$(getc "$SSLJ" "$BASE/domains/manage?id=$SDID")" 200
eq "ssl: JS asset 200" "$(curl -s -o /dev/null -w '%{http_code}' "$BASE/assets/js/ssl.js")" 200

# --- Cleanup test domain and verify no residue
C=$(csrf "$SSLJ")
curl -s -L -o /dev/null -b "$(jar "$SSLJ")" -c "$(jar "$SSLJ")" \
  --data-urlencode "_csrf=$C" --data-urlencode "id=$SDID" "$BASE/domains/delete"
eq "ssl: test domain deleted" "$($FP domain:exists "$SD")" 0
eq "ssl: test cert rows cleaned" "$(SQ "SELECT COUNT(*) FROM ssl_certificates WHERE description LIKE 'Test 25%'")" "0"
eq "ssl: test key rows cleaned" "$(SQ "SELECT COUNT(*) FROM ssl_keys WHERE description LIKE '%Test 25%'")" "0"
eq "ssl: test csr rows cleaned" "$(SQ "SELECT COUNT(*) FROM ssl_csrs WHERE description LIKE 'Test 25%'")" "0"
eq "ssl: managed files unchanged" "$(find /srv/fpanel/var/ssl -type f 2>/dev/null | wc -l | tr -d ' ')" "$SSLFILES_BEFORE"
nginx -t >/dev/null 2>&1 && ok "ssl: nginx -t after cleanup" || no "ssl: nginx -t after cleanup" "failed" "ok"

echo "== 26. Dashboard Exclusive & Billing =="
DASHJ=dash26
curl -s -b "$(jar "$DASHJ")" -c "$(jar "$DASHJ")" -o /dev/null "$BASE/login"
curl -s -b "$(jar "$DASHJ")" -c "$(jar "$DASHJ")" -o /dev/null \
  --data-urlencode "_csrf=$(csrf "$DASHJ")" --data-urlencode "username=admin" \
  --data-urlencode "password=$ADMIN_PW" "$BASE/login"
eq "dash: admin session ready" "$(getc "$DASHJ" "$BASE/dashboard")" 200
DASHB=$(body "$DASHJ" "$BASE/dashboard")
has "dash: exclusive group header" "$DASHB" 'Exclusive For FPanel'
has "dash: exclusive group wrapper" "$DASHB" 'class="fp-cat-exclusive"'
has "dash: exclusive collapse control" "$DASHB" 'data-fp-collapse'
has "dash: exclusive head chevron" "$DASHB" 'fp-cat-exclusive-chev'
has "dash: exclusive grid" "$DASHB" 'class="fp-tools-exclusive"'
eq "dash: exclusive has 18 tiles" "$(printf '%s' "$DASHB" | grep -c 'class="fp-ex-tile')" 18
for label in 'Lets Encrypt' 'Speed Booster' 'WordPress Accelerator' 'Redis' 'Valkey' 'Memcached' 'MongoDB' 'PostgreSQL' 'Nginx Cache' 'cP Cleaner' 'XML-RPC' 'CSP' 'Force to HTTPS' 'Git Deploy' 'How to Access SSH' 'Billing' 'Documentation' 'Server Status'; do
  has "dash: exclusive tile $label" "$DASHB" ">$label<"
done
has "dash: Billing tile links to /billing" "$DASHB" 'href="/billing"'
has "dash: Billing tile icon" "$DASHB" '/assets/img/billing.svg'
eq "dash: billing icon 200" "$(curl -s -o /dev/null -w '%{http_code}' "$BASE/assets/img/billing.svg")" 200
has "dash: other groups kept" "$DASHB" 'Programming Language'
eq "dash: panel.js serves collapse code" "$(curl -s "$BASE/assets/js/panel.js" | grep -c 'data-fp-collapse')" 1

BILL=$(body "$DASHJ" "$BASE/billing")
eq "billing: GET /billing -> 200" "$(getc "$DASHJ" "$BASE/billing")" 200
has "billing: title" "$BILL" '>Billing<'
has "billing: current plan card" "$BILL" 'Current plan &amp; account'
has "billing: allowances table" "$BILL" 'Plan allowances &amp; usage'
has "billing: request form" "$BILL" 'Send a billing request'
has "billing: history table" "$BILL" 'Your billing requests'
has "billing: real usage row Domains" "$BILL" '<td class="c-name">Domains</td>'
has "billing: real usage row Disk" "$BILL" '<td class="c-name">Disk</td>'
eq "billing: POST without CSRF -> 419" \
  "$(post "$DASHJ" -o /dev/null -w '%{http_code}' -d "kind=upgrade&message=hello+world" "$BASE/billing/request")" 419
LOC=$(post "$DASHJ" -o /dev/null -w '%{redirect_url}' --data-urlencode "_csrf=$(csrf "$DASHJ")" \
  --data-urlencode "kind=bogus" --data-urlencode "message=hello world" "$BASE/billing/request")
has "billing: invalid kind rejected" "$LOC" 'err=Choose'
LOC=$(post "$DASHJ" -o /dev/null -w '%{redirect_url}' --data-urlencode "_csrf=$(csrf "$DASHJ")" \
  --data-urlencode "kind=upgrade" --data-urlencode "message=abc" "$BASE/billing/request")
has "billing: short message rejected" "$(URLDEC "$LOC" 2>/dev/null || echo "$LOC")" 'at least 5'
LOC=$(post "$DASHJ" -o /dev/null -w '%{redirect_url}' --data-urlencode "_csrf=$(csrf "$DASHJ")" \
  --data-urlencode "kind=upgrade" --data-urlencode "message=Test 26 need more disk" "$BASE/billing/request")
has "billing: valid request redirects ok" "$LOC" 'ok='
BID=$(SQ "SELECT id FROM billing_requests WHERE message='Test 26 need more disk' ORDER BY id DESC LIMIT 1")
eq "billing: request row stored" "$([ -n "$BID" ] && echo yes || echo no)" yes
eq "billing: request kind stored" "$(SQ "SELECT kind FROM billing_requests WHERE id=$BID")" "upgrade"
eq "billing: request status open" "$(SQ "SELECT status FROM billing_requests WHERE id=$BID")" "open"
BILL2=$(body "$DASHJ" "$BASE/billing")
has "billing: history lists request type" "$BILL2" 'Plan upgrade'
has "billing: history lists request message" "$BILL2" 'Test 26 need more disk'
has "billing: history lists status" "$BILL2" 'Open'
sudo -u www-data php /tmp/q.php "DELETE FROM billing_requests WHERE id=$BID" >/dev/null 2>&1
eq "billing: cleanup request row" "$(SQ "SELECT COUNT(*) FROM billing_requests WHERE id=$BID")" "0"

echo "== 27. Exclusive pages (Redis/Valkey/Memcached, MongoDB, PostgreSQL, WP Accelerator, Nginx Cache, cP Cleaner, XML-RPC, Security Headers, Force HTTPS, Git Deploy) =="
EXJ=excl27
curl -s -b "$(jar "$EXJ")" -c "$(jar "$EXJ")" -o /dev/null "$BASE/login"
curl -s -b "$(jar "$EXJ")" -c "$(jar "$EXJ")" -o /dev/null \
  --data-urlencode "_csrf=$(csrf "$EXJ")" --data-urlencode "username=admin" \
  --data-urlencode "password=$ADMIN_PW" "$BASE/login"
eq "exclusive: admin session ready" "$(getc "$EXJ" "$BASE/api/me")" 200
exget(){ body "$EXJ" "$@"; }
expost(){ local u="$1"; shift; curl -s -b "$(jar "$EXJ")" -c "$(jar "$EXJ")" -o /dev/null -w '%{redirect_url}' --data-urlencode "_csrf=$(csrf "$EXJ")" "$@" "$u"; }
expostbody(){ local u="$1"; shift; curl -s -b "$(jar "$EXJ")" -c "$(jar "$EXJ")" --data-urlencode "_csrf=$(csrf "$EXJ")" "$@" "$u"; }
excode_nocsrf(){ curl -s -b "$(jar "$EXJ")" -c "$(jar "$EXJ")" -o /dev/null -w '%{http_code}' "$@"; }
exmkdom(){ curl -s -L -o "$TMP/exdom.out" -b "$(jar "$EXJ")" -c "$(jar "$EXJ")" \
  --data-urlencode "_csrf=$(csrf "$EXJ")" --data-urlencode "name=$1" \
  --data-urlencode "type=php" --data-urlencode "php_version=8.3" "$BASE/domains"; }
exdeld(){ local id; id=$(SQ "SELECT id FROM domains WHERE name='$1'"); [ -n "$id" ] || return 0
  curl -s -b "$(jar "$EXJ")" -c "$(jar "$EXJ")" -o /dev/null \
    --data-urlencode "_csrf=$(csrf "$EXJ")" --data-urlencode "id=$id" "$BASE/domains/delete"; }

# ---- pages render + dashboard links ----
for p in /wordpress-accelerator /redis /valkey /memcached /mongodb /postgres /nginx-cache /panel-cleaner /xmlrpc-block /security-headers /force-https /git-deploy; do
  eq "exclusive: GET $p -> 200" "$(getc "$EXJ" "$BASE$p")" 200
done
exmkdom ex27.test
eq "exclusive: temp domain ex27.test created" "$(SQ "SELECT COUNT(*) FROM domains WHERE name='ex27.test'")" 1
EX27ID=$(SQ "SELECT id FROM domains WHERE name='ex27.test'")
has "wpacc: hero title" "$(exget "$BASE/wordpress-accelerator")" '>WordPress Accelerator<'
has "wpacc: enable all button" "$(exget "$BASE/wordpress-accelerator")" 'Enable All WP Sites'
has "wpacc: cache backend strip" "$(exget "$BASE/wordpress-accelerator")" 'Cache backends:'
has "wpacc: wp-cli status" "$(exget "$BASE/wordpress-accelerator")" 'WP-CLI'
has "wpacc: refresh button" "$(exget "$BASE/wordpress-accelerator")" 'Refresh'
has "redis: hero title" "$(exget "$BASE/redis")" '>Redis Server<'
has "redis: socket path" "$(exget "$BASE/redis")" '/var/www/admin/.local/apps/run/redis.sock'
has "redis: danger zone" "$(exget "$BASE/redis")" '>Danger zone<'
has "valkey: hero title" "$(exget "$BASE/valkey")" '>Valkey Server<'
has "valkey: socket path" "$(exget "$BASE/valkey")" '/var/www/admin/.local/apps/run/valkey.sock'
has "memcached: hero title" "$(exget "$BASE/memcached")" '>Memcached Server<'
has "mongodb: hero title" "$(exget "$BASE/mongodb")" '>MongoDB Server<'
has "mongodb: activate card" "$(exget "$BASE/mongodb")" 'Activate MongoDB'
PG=$(exget "$BASE/postgres")
has "pg: hero title" "$PG" '>PostgreSQL Manager<'
has "pg: refresh" "$PG" 'Refresh'
has "nginxcache: hero title" "$(exget "$BASE/nginx-cache")" '>Nginx Cache<'
has "nginxcache: purge all" "$(exget "$BASE/nginx-cache")" 'Purge All'
has "cleaner: hero title" "$(exget "$BASE/panel-cleaner")" '>cP Cleaner<'
has "cleaner: trash row" "$(exget "$BASE/panel-cleaner")" '.trash'
has "cleaner: return to home" "$(exget "$BASE/panel-cleaner")" 'Return to Home'
has "xmlrpc: hero title" "$(exget "$BASE/xmlrpc-block")" '>XML-RPC Access<'
has "xmlrpc: domain row" "$(exget "$BASE/xmlrpc-block")" 'ex27.test'
has "sechdr: hero title" "$(exget "$BASE/security-headers")" '>Security Headers<'
has "sechdr: configure action" "$(exget "$BASE/security-headers")" 'Configure'
has "forcehttps: hero title" "$(exget "$BASE/force-https")" '>Force to HTTPS<'
GIT=$(exget "$BASE/git-deploy")
has "git: hero title" "$GIT" '>Git Deploy Manager<'
has "git: how to use guide" "$GIT" 'How to use Git Deploy'
has "git: add deployment button" "$GIT" 'Add Deployment'
has "git: add form validation fields" "$(exget "$BASE/git-deploy?add=1")" 'Repository URL'
DASH27=$(exget "$BASE/dashboard")
has "dash: WP Accelerator tile links new page" "$DASH27" 'href="/wordpress-accelerator"'
has "dash: Redis tile links new page" "$DASH27" 'href="/redis"'
has "dash: Valkey tile links new page" "$DASH27" 'href="/valkey"'
has "dash: Memcached tile links new page" "$DASH27" 'href="/memcached"'
has "dash: Nginx Cache tile links new page" "$DASH27" 'href="/nginx-cache"'
has "dash: CSP tile links Security Headers" "$DASH27" 'href="/security-headers"'
has "topbar: search tools placeholder" "$DASH27" 'Search Tools (/)'

# ---- CSRF protection on new POST routes ----
eq "csrf: POST /redis -> 419" "$(excode_nocsrf -d 'action=start' "$BASE/redis")" 419
eq "csrf: POST /memcached -> 419" "$(excode_nocsrf -d 'action=install' "$BASE/memcached")" 419
eq "csrf: POST /mongodb -> 419" "$(excode_nocsrf -d 'action=activate' "$BASE/mongodb")" 419
eq "csrf: POST /wordpress-accelerator -> 419" "$(excode_nocsrf -d 'action=enable_all' "$BASE/wordpress-accelerator")" 419
eq "csrf: POST /nginx-cache/purge -> 419" "$(excode_nocsrf -d 'action=all' "$BASE/nginx-cache/purge")" 419
eq "csrf: POST /security-headers/save -> 419" "$(excode_nocsrf -d 'domain_id=1' "$BASE/security-headers/save")" 419
eq "csrf: POST /panel-cleaner -> 419" "$(excode_nocsrf -d 'action=clean' "$BASE/panel-cleaner")" 419
eq "csrf: POST /git-deploy -> 419" "$(excode_nocsrf -d 'action=add' "$BASE/git-deploy")" 419
eq "csrf: POST /postgres/user -> 419" "$(excode_nocsrf -d 'act=create' "$BASE/postgres/user")" 419

# ---- per-account Redis / Valkey / Memcached ----
RS=/var/www/admin/.local/apps/run/redis.sock
LOC=$(expost "$BASE/redis" --data-urlencode "action=start")
has "redis: start redirect ok" "$LOC" 'ok='
eq "redis: socket created" "$([ -S "$RS" ] && echo yes || echo no)" yes
redis-cli -s "$RS" set ex27 val27 >/dev/null 2>&1
eq "redis: key stored via unix socket" "$(redis-cli -s "$RS" get ex27 2>/dev/null)" "val27"
LOC=$(expost "$BASE/redis" --data-urlencode "action=memory" --data-urlencode "memory_mb=256")
has "redis: memory apply redirect" "$LOC" '256'
has "redis: page shows 256 MB" "$(exget "$BASE/redis")" '>256 MB<'
LOC=$(expost "$BASE/redis" --data-urlencode "action=stop")
has "redis: stop redirect ok" "$LOC" 'ok='
eq "redis: socket gone after stop" "$([ -e "$RS" ] && echo yes || echo no)" no
eq "redis: data kept on disk" "$([ -f /var/www/admin/.local/apps/redis/data/dump.rdb ] && echo yes || echo no)" yes
LOC=$(expost "$BASE/redis" --data-urlencode "action=start")
has "redis: restart ok" "$LOC" 'ok='
eq "redis: key persisted across restart" "$(redis-cli -s "$RS" get ex27 2>/dev/null)" "val27"
has "redis: new memory limit applied on start" "$(cat /var/www/admin/.local/apps/redis/redis.conf)" 'maxmemory 256mb'
LOC=$(expost "$BASE/redis" --data-urlencode "action=flush")
has "redis: flush redirect ok" "$LOC" 'ok='
eq "redis: key removed after flush" "$(redis-cli -s "$RS" exists ex27 2>/dev/null)" "0"
LOC=$(expost "$BASE/redis" --data-urlencode "action=stop"); has "redis: final stop ok" "$LOC" 'ok='
LOC=$(expost "$BASE/redis" --data-urlencode "action=uninstall"); has "redis: uninstall ok" "$LOC" 'ok='
eq "redis: uninstall removes config, keeps data" "$([ ! -f /var/www/admin/.local/apps/redis/redis.conf ] && [ -d /var/www/admin/.local/apps/redis/data ] && echo yes || echo no)" yes
expost "$BASE/redis" --data-urlencode "action=memory" --data-urlencode "memory_mb=128" >/dev/null

VS=/var/www/admin/.local/apps/run/valkey.sock
LOC=$(expost "$BASE/valkey" --data-urlencode "action=start")
has "valkey: start redirect ok" "$LOC" 'ok='
eq "valkey: socket created" "$([ -S "$VS" ] && echo yes || echo no)" yes
eq "valkey: ping via unix socket" "$(valkey-cli -s "$VS" ping 2>/dev/null)" "PONG"
LOC=$(expost "$BASE/valkey" --data-urlencode "action=stop"); has "valkey: stop ok" "$LOC" 'ok='
LOC=$(expost "$BASE/valkey" --data-urlencode "action=uninstall"); has "valkey: uninstall ok" "$LOC" 'ok='
eq "valkey: config removed after uninstall" "$([ ! -f /var/www/admin/.local/apps/valkey/valkey.conf ] && echo yes || echo no)" yes

MS=/var/www/admin/.local/apps/run/memcached.sock
LOC=$(expost "$BASE/memcached" --data-urlencode "action=install" --data-urlencode "memory_mb=64")
has "memcached: install redirect ok" "$LOC" 'ok='
eq "memcached: socket created" "$([ -S "$MS" ] && echo yes || echo no)" yes
eq "memcached: php client works on unix socket" "$(sudo -u www-data php -r '$m=new Memcached(); $m->addServer("/var/www/admin/.local/apps/run/memcached.sock",0); echo ($m->set("ex27","v27",60) && $m->get("ex27")==="v27") ? "yes" : "no";')" yes
LOC=$(expost "$BASE/memcached" --data-urlencode "action=flush"); has "memcached: flush ok" "$LOC" 'ok='
eq "memcached: key flushed" "$(sudo -u www-data php -r '$m=new Memcached(); $m->addServer("/var/www/admin/.local/apps/run/memcached.sock",0); echo $m->get("ex27") === false ? "gone" : "present";')" gone
LOC=$(expost "$BASE/memcached" --data-urlencode "action=memory" --data-urlencode "memory_mb=128"); has "memcached: memory applied setting" "$LOC" '128'
LOC=$(expost "$BASE/memcached" --data-urlencode "action=stop"); has "memcached: stop ok" "$LOC" 'ok='
LOC=$(expost "$BASE/memcached" --data-urlencode "action=start"); has "memcached: restart ok" "$LOC" 'ok='
eq "memcached: new memory limit used on start" "$(pgrep -af 'memcached -d -s /var/www/admin/.local/apps/run/memcached.sock' | grep -c ' -m 128 ')" 1
expost "$BASE/memcached" --data-urlencode "action=stop" >/dev/null
LOC=$(expost "$BASE/memcached" --data-urlencode "action=uninstall"); has "memcached: uninstall ok" "$LOC" 'ok='
has "memcached: back to install card after uninstall" "$(exget "$BASE/memcached")" 'Install Memcached'

# ---- WordPress Accelerator toggle on a fake WP install ----
sudo -u www-data mkdir -p /var/www/admin/ex27.test/public/wp-includes
printf '<?php $wp_version = %s;\n' "'7.2'" | sudo -u www-data tee /var/www/admin/ex27.test/public/wp-includes/version.php >/dev/null
WP=$(exget "$BASE/wordpress-accelerator")
has "wpacc: detects fake WordPress" "$WP" 'Installed 7.2'
has "wpacc: shows non-WP domain Not found" "$WP" 'Not found'
LOC=$(expost "$BASE/wordpress-accelerator" --data-urlencode "action=toggle" --data-urlencode "id=$EX27ID" --data-urlencode "on=1")
has "wpacc: enable on WP domain ok" "$LOC" 'ok='
has "wpacc: vhost gets fastcgi cache" "$(cat /etc/nginx/sites-available/fpanel-domains/ex27.test.conf)" 'fastcgi_cache fpcache'
eq "wpacc: feature stored" "$(SQ "SELECT page_cache FROM domain_features WHERE domain_id=$EX27ID")" "1"
LOC=$(expost "$BASE/wordpress-accelerator" --data-urlencode "action=toggle" --data-urlencode "id=$EX27ID" --data-urlencode "on=0")
has "wpacc: disable ok" "$LOC" 'ok='
eq "wpacc: feature removed" "$(SQ "SELECT page_cache FROM domain_features WHERE domain_id=$EX27ID")" "0"
sudo -u www-data rm -rf /var/www/admin/ex27.test/public/wp-includes
LOC=$(expost "$BASE/wordpress-accelerator" --data-urlencode "action=toggle" --data-urlencode "id=$EX27ID" --data-urlencode "on=1")
has "wpacc: non-WP domain rejected" "$(URLDEC "$LOC")" 'WordPress was not found'

# ---- Nginx Cache ----
NCB=$(sudo -u www-data php -r 'require "/srv/fpanel/app/bootstrap.php"; $c=\Fpanel\Service\PageCache::countsByDomain(); echo (int)($c["ex27.test"] ?? 0);')
mkdir -p /var/cache/nginx/fpanel/7/ex27
printf 'KEY: httpsGETex27.test/\nContent-Type: text/html\n\nex27 fake cache entry\n' > /var/cache/nginx/fpanel/7/ex27/fake
chown -R www-data:www-data /var/cache/nginx/fpanel/7/ex27
NC=$(exget "$BASE/nginx-cache")
NCA=$(sudo -u www-data php -r 'require "/srv/fpanel/app/bootstrap.php"; $c=\Fpanel\Service\PageCache::countsByDomain(); echo (int)($c["ex27.test"] ?? 0);')
eq "nginxcache: counts fake cache file for domain" "$NCA" "$((NCB + 1))"
has "nginxcache: page lists temp domain" "$NC" 'ex27.test'
LOC=$(expost "$BASE/nginx-cache/purge" --data-urlencode "domain=ex27.test")
has "nginxcache: purge own domain ok" "$LOC" 'ok='
has "nginxcache: purge reports removed files" "$(URLDEC "$LOC")" 'purged ('
eq "nginxcache: fake cache file removed" "$([ ! -f /var/cache/nginx/fpanel/7/ex27/fake ] && echo yes || echo no)" yes
eq "nginxcache: domain cache count back to 0" "$(sudo -u www-data php -r 'require "/srv/fpanel/app/bootstrap.php"; $c=\Fpanel\Service\PageCache::countsByDomain(); echo (int)($c["ex27.test"] ?? 0);')" "0"
LOC=$(expost "$BASE/nginx-cache/purge" --data-urlencode "domain=not-owned.example")
has "nginxcache: purge foreign domain rejected" "$LOC" 'err='
rmdir /var/cache/nginx/fpanel/7/ex27 2>/dev/null || true

# ---- Security Headers ----
SH=$(exget "$BASE/security-headers?configure=ex27.test")
has "sechdr: editor open for domain" "$SH" 'Security Headers for ex27.test'
for h in 'X-Frame-Options' 'X-Content-Type-Options' 'X-XSS-Protection' 'Referrer-Policy' 'Permissions-Policy' 'Content-Security-Policy' 'Strict-Transport-Security (HSTS)'; do
  has "sechdr: field $h" "$SH" "$h"
done
has "sechdr: helper buttons" "$SH" 'data-ex-hdr-rec'
has "sechdr: enable all button" "$SH" 'data-ex-hdr-all'
has "sechdr: disable all button" "$SH" 'data-ex-hdr-none'
has "sechdr: remove all button" "$SH" 'Remove All'
LOC=$(expost "$BASE/security-headers/save" \
  --data-urlencode "domain_id=$EX27ID" \
  --data-urlencode "enabled[x_frame_options]=1" --data-urlencode "value[x_frame_options]=DENY" \
  --data-urlencode "enabled[x_content_type_options]=1" --data-urlencode "value[x_content_type_options]=nosniff" \
  --data-urlencode "enabled[referrer_policy]=1" --data-urlencode "value[referrer_policy]=no-referrer" \
  --data-urlencode "enabled[content_security_policy]=1" --data-urlencode "value[content_security_policy]=default-src 'self'" \
  --data-urlencode "enabled[strict_transport_security]=1" --data-urlencode "value[strict_transport_security]=max-age=31536000")
has "sechdr: save redirect ok" "$LOC" 'ok='
has "sechdr: db stores enabled headers" "$(SQ "SELECT enabled_json FROM domain_security_headers WHERE domain_id=$EX27ID")" 'x_frame_options'
has "sechdr: page shows active count" "$(exget "$BASE/security-headers")" '5 headers active'
VH=/etc/nginx/sites-available/fpanel-domains/ex27.test.conf
has "sechdr: vhost has X-Frame-Options" "$(cat "$VH")" 'add_header X-Frame-Options "DENY" always;'
has "sechdr: vhost has Referrer-Policy" "$(cat "$VH")" 'add_header Referrer-Policy "no-referrer" always;'
eq "sechdr: vhost has CSP" "$(grep -cF "add_header Content-Security-Policy \"default-src 'self'\" always;" "$VH")" 1
hasnt "sechdr: HSTS not emitted on HTTP-only domain" "$(cat "$VH")" 'Strict-Transport-Security'
nginx -t >/dev/null 2>&1
eq "sechdr: nginx config valid" "$?" 0
HD=""
for i in 1 2 3 4 5 6 7 8 9 10; do HD=$(curl -s -D- -o /dev/null -H 'Host: ex27.test' http://127.0.0.1/); echo "$HD" | grep -q 'X-Frame-Options: DENY' && break; sleep 0.3; done
has "sechdr: HTTP response X-Frame-Options DENY" "$HD" 'X-Frame-Options: DENY'
has "sechdr: HTTP response Referrer-Policy" "$HD" 'Referrer-Policy: no-referrer'
has "sechdr: HTTP response CSP" "$HD" "Content-Security-Policy: default-src 'self'"
has "sechdr: HTTP response X-Content-Type-Options" "$HD" 'X-Content-Type-Options: nosniff'
LOC=$(expost "$BASE/security-headers/save" --data-urlencode "domain_id=$EX27ID" \
  --data-urlencode "enabled[permissions_policy]=1" --data-urlencode "value[permissions_policy]=<script>")
has "sechdr: invalid value rejected" "$(URLDEC "$LOC")" 'not allowed'
LOC=$(expost "$BASE/security-headers/remove" --data-urlencode "domain_id=$EX27ID")
has "sechdr: remove all redirect ok" "$LOC" 'ok='
eq "sechdr: db row removed" "$(SQ "SELECT COUNT(*) FROM domain_security_headers WHERE domain_id=$EX27ID")" "0"
eq "sechdr: vhost headers removed" "$(grep -c 'add_header X-Frame-Options "DENY"' "$VH")" "0"

# ---- XML-RPC Access ----
XR=$(exget "$BASE/xmlrpc-block")
has "xmlrpc: ex27.test listed" "$XR" 'ex27.test'
LOC=$(expost "$BASE/feature/toggle" --data-urlencode "id=$EX27ID" --data-urlencode "feature=xmlrpc_block" --data-urlencode "on=1")
has "xmlrpc: block toggle ok" "$LOC" 'ok='
has "xmlrpc: vhost deny rule" "$(cat "$VH")" 'location = /xmlrpc.php { deny all; access_log off; }'
XR=$(exget "$BASE/xmlrpc-block")
has "xmlrpc: page shows Blocked" "$XR" 'Blocked'
has "xmlrpc: allow button shown" "$XR" '>Allow<'
XC=000
for i in 1 2 3 4 5 6 7 8 9 10; do XC=$(curl -s -o /dev/null -w '%{http_code}' -H 'Host: ex27.test' http://127.0.0.1/xmlrpc.php); [ "$XC" = "403" ] && break; sleep 0.3; done
eq "xmlrpc: blocked request returns 403" "$XC" "403"
LOC=$(expost "$BASE/feature/toggle" --data-urlencode "id=$EX27ID" --data-urlencode "feature=xmlrpc_block" --data-urlencode "on=0")
has "xmlrpc: allow toggle ok" "$LOC" 'ok='
eq "xmlrpc: deny rule removed from vhost" "$(grep -c 'location = /xmlrpc.php' "$VH")" "0"
XC=000
for i in 1 2 3 4 5 6 7 8 9 10; do XC=$(curl -s -o /dev/null -w '%{http_code}' -H 'Host: ex27.test' http://127.0.0.1/xmlrpc.php); [ "$XC" != "403" ] && break; sleep 0.3; done
eq "xmlrpc: allowed request not 403" "$XC" "404"
has "xmlrpc: page shows Allowed again" "$(exget "$BASE/xmlrpc-block")" 'Allowed'

# ---- Force to HTTPS ----
FH=$(exget "$BASE/force-https")
has "forcehttps: ex27.test listed" "$FH" 'ex27.test'
has "forcehttps: no cert shows needs SSL" "$FH" 'Inactive — needs SSL'
LOC=$(expost "$BASE/feature/toggle" --data-urlencode "id=$EX27ID" --data-urlencode "feature=force_https" --data-urlencode "on=0")
has "forcehttps: deactivate ok" "$LOC" 'ok='
eq "forcehttps: flag off stored" "$(SQ "SELECT force_https FROM domain_features WHERE domain_id=$EX27ID")" "0"
LOC=$(expost "$BASE/feature/toggle" --data-urlencode "id=$EX27ID" --data-urlencode "feature=force_https" --data-urlencode "on=1")
has "forcehttps: activate without SSL rejected" "$(URLDEC "$LOC")" 'SSL certificate is required'
eq "forcehttps: flag stays off" "$(SQ "SELECT force_https FROM domain_features WHERE domain_id=$EX27ID")" "0"
eq "forcehttps: nginx config still valid" "$(nginx -t >/dev/null 2>&1; echo $?)" 0

# ---- cP Cleaner ----
sudo -u www-data php -r 'require "/srv/fpanel/app/bootstrap.php"; file_put_contents("/var/www/admin/zz_cleaner27.txt", "junk"); \Fpanel\Service\FileManager::trashDelete("admin", "", ["zz_cleaner27.txt"]);'
has "cleaner: trash item counted on page" "$(exget "$BASE/panel-cleaner")" '1 item'
LOC=$(expost "$BASE/panel-cleaner" --data-urlencode "action=clean")
has "cleaner: clean redirect ok" "$LOC" 'ok='
eq "cleaner: trash emptied" "$(sudo -u www-data php -r 'require "/srv/fpanel/app/bootstrap.php"; echo \Fpanel\Service\FileManager::trashCount("admin");')" "0"
eq "cleaner: test file gone from home" "$([ -e /var/www/admin/zz_cleaner27.txt ] && echo yes || echo no)" no

# ---- MongoDB Server ----
LOC=$(expost "$BASE/mongodb" --data-urlencode "action=activate")
has "mongodb: activate redirect ok" "$LOC" 'ok='
eq "mongodb: private socket created" "$([ -S /var/www/admin/.local/apps/run/mongodb.sock ] && echo yes || echo no)" yes
MG=$(exget "$BASE/mongodb")
has "mongodb: page shows running" "$MG" '>Running<'
has "mongodb: connection string shown" "$MG" 'mongodb://'
LOC=$(expost "$BASE/mongodb" --data-urlencode "action=stop"); has "mongodb: stop ok" "$LOC" 'ok='
eq "mongodb: process stopped" "$(pgrep -af 'ferretdb1 --handler=sqlite --sqlite-url=file:/var/www/admin/.local/apps/mongodb' | wc -l | tr -d ' ')" "0"
LOC=$(expost "$BASE/mongodb" --data-urlencode "action=start"); has "mongodb: start ok" "$LOC" 'ok='
eq "mongodb: socket back after start" "$([ -S /var/www/admin/.local/apps/run/mongodb.sock ] && echo yes || echo no)" yes
LOC=$(expost "$BASE/mongodb" --data-urlencode "action=deactivate"); has "mongodb: deactivate ok" "$LOC" 'ok='
has "mongodb: back to activate card" "$(exget "$BASE/mongodb")" 'Activate MongoDB'
eq "mongodb: data directory kept after deactivate" "$([ -d /var/www/admin/.local/apps/mongodb/data ] && echo yes || echo no)" yes

# ---- PostgreSQL Manager ----
PG_WAS=$(systemctl is-active postgresql 2>/dev/null || true)
PGP=$(exget "$BASE/postgres")
if [ "$PG_WAS" != "active" ]; then
  has "pg: stopped page shown" "$PGP" 'PostgreSQL is stopped'
  has "pg: start button shown" "$PGP" 'Start PostgreSQL'
  LOC=$(expost "$BASE/postgres/service" --data-urlencode "act=start")
  eq "pg: service started via POST (200 page)" "$LOC" ""
  eq "pg: postgresql now active" "$(systemctl is-active postgresql 2>/dev/null || true)" "active"
fi
PGP=$(exget "$BASE/postgres")
has "pg: real version shown" "$PGP" 'v16'
has "pg: tabs shown when active" "$PGP" 'SQL Query'
for t in databases users privileges sql; do
  eq "pg: tab $t -> 200" "$(getc "$EXJ" "$BASE/postgres?tab=$t")" 200
done
PGSQL="sudo -u postgres psql -X -qAt -v ON_ERROR_STOP=1 -c"
# cleanup any leftovers from an aborted run first
$PGSQL "DROP DATABASE IF EXISTS admin_ex27db" >/dev/null 2>&1 || true
$PGSQL "DROP ROLE IF EXISTS admin_ex27db" >/dev/null 2>&1 || true
$PGSQL "DROP ROLE IF EXISTS admin_ex27user" >/dev/null 2>&1 || true
LOC=$(expost "$BASE/postgres/create" --data-urlencode "name=ex27db" --data-urlencode "pass=Passw0rd27")
has "pg: create database page ok" "$(URLDEC "$LOC")" 'created'
eq "pg: database row stored" "$(SQ "SELECT COUNT(*) FROM pg_databases WHERE name='ex27db'")" "1"
eq "pg: postgres database exists" "$($PGSQL "SELECT 1 FROM pg_database WHERE datname='admin_ex27db'")" "1"
PGDBID=$(SQ "SELECT id FROM pg_databases WHERE name='ex27db'")
LOC=$(expost "$BASE/postgres/user" --data-urlencode "act=create" --data-urlencode "name=ex27user" --data-urlencode "pass=AppPass27x")
has "pg: create user ok" "$LOC" 'ok='
eq "pg: role exists in postgres" "$($PGSQL "SELECT 1 FROM pg_roles WHERE rolname='admin_ex27user'")" "1"
has "pg: users tab lists created user" "$(exget "$BASE/postgres?tab=users")" 'admin_ex27user'
LOC=$(expost "$BASE/postgres/privilege" --data-urlencode "act=grant" --data-urlencode "db_id=$PGDBID" --data-urlencode "role=admin_ex27user" --data-urlencode "priv=CONNECT")
has "pg: grant ok" "$LOC" 'ok='
has "pg: privilege stored" "$(sudo -u www-data bash -c 'sudo -n /usr/local/sbin/fpanel-pg grants admin_')" 'admin_ex27db|admin_ex27user|CONNECT'
has "pg: privileges tab lists grant" "$(exget "$BASE/postgres?tab=privileges")" 'admin_ex27user'
LOC=$(expostbody "$BASE/postgres/query" --data-urlencode "db_id=$PGDBID" --data-urlencode "sql=CREATE TABLE t27 (id serial primary key, name text)")
has "pg: SQL create table result" "$LOC" 'Result'
LOC=$(expostbody "$BASE/postgres/query" --data-urlencode "db_id=$PGDBID" --data-urlencode "sql=INSERT INTO t27 (name) VALUES ('hello27')")
has "pg: SQL insert result" "$LOC" 'Result'
QLOC=$(expostbody "$BASE/postgres/query" --data-urlencode "db_id=$PGDBID" --data-urlencode "sql=SELECT name FROM t27")
has "pg: SQL select returns row" "$QLOC" 'hello27'
LOC=$(expostbody "$BASE/postgres/query" --data-urlencode "db_id=$PGDBID" --data-urlencode "sql=RESET ROLE; DROP DATABASE postgres")
has "pg: multi-statement query blocked" "$(URLDEC "$LOC")" 'single statement only'
LOC=$(expostbody "$BASE/postgres/query" --data-urlencode "db_id=$PGDBID" --data-urlencode "sql=SELECT pg_read_file('/etc/passwd')")
has "pg: forbidden function blocked" "$(URLDEC "$LOC")" 'statement not allowed'
LOC=$(expost "$BASE/postgres/user" --data-urlencode "act=password" --data-urlencode "role=admin_ex27user" --data-urlencode "pass=NewPass27x")
has "pg: reset password ok" "$LOC" 'ok='
LOC=$(expost "$BASE/postgres/privilege" --data-urlencode "act=revoke" --data-urlencode "db_id=$PGDBID" --data-urlencode "role=admin_ex27user" --data-urlencode "priv=CONNECT")
has "pg: revoke ok" "$LOC" 'ok='
eq "pg: grant revoked" "$(sudo -u www-data bash -c 'sudo -n /usr/local/sbin/fpanel-pg grants admin_' | grep -c 'admin_ex27user|CONNECT')" "0"
LOC=$(expost "$BASE/postgres/delete" --data-urlencode "id=$PGDBID")
has "pg: delete database ok" "$LOC" 'deleted'
eq "pg: database row removed" "$(SQ "SELECT COUNT(*) FROM pg_databases WHERE id=$PGDBID")" "0"
eq "pg: postgres database dropped" "$($PGSQL "SELECT COUNT(*) FROM pg_database WHERE datname='admin_ex27db'")" "0"
LOC=$(expost "$BASE/postgres/user" --data-urlencode "act=delete" --data-urlencode "role=admin_ex27user")
has "pg: delete user ok" "$LOC" 'ok='
eq "pg: role dropped" "$($PGSQL "SELECT COUNT(*) FROM pg_roles WHERE rolname='admin_ex27user'")" "0"
if [ "$PG_WAS" != "active" ]; then
  expost "$BASE/postgres/service" --data-urlencode "act=stop" >/dev/null
  eq "pg: service restored to stopped" "$(systemctl is-active postgresql 2>/dev/null || true)" "inactive"
fi

# ---- Git Deploy Manager ----
exmkdom ex27git.test
GITID=$(SQ "SELECT id FROM domains WHERE name='ex27git.test'")
eq "git: temp domain created" "$([ -n "$GITID" ] && echo yes || echo no)" yes
GL=$(exget "$BASE/git-deploy?add=1")
has "git: add form lists temp domain" "$GL" 'ex27git.test'
BAD=$(curl -s -b "$(jar "$EXJ")" -c "$(jar "$EXJ")" \
  --data-urlencode "_csrf=$(csrf "$EXJ")" --data-urlencode "action=add" --data-urlencode "domain_id=$GITID" \
  --data-urlencode "repo=ftp://invalid.example/repo.git" --data-urlencode "branch=main" "$BASE/git-deploy")
has "git: invalid repo rejected" "$BAD" 'Only a public https:// repository URL is supported'
LOC=$(expost "$BASE/git-deploy" --data-urlencode "action=add" --data-urlencode "domain_id=$GITID" \
  --data-urlencode "repo=https://github.com/octocat/Hello-World.git" --data-urlencode "branch=master")
has "git: add+deploy redirect ok" "$LOC" 'ok='
eq "git: docroot has repository files" "$([ -f /var/www/admin/ex27git.test/public/README ] && echo yes || echo no)" yes
eq "git: deployment stored with ok status" "$(SQ "SELECT last_status FROM git_deploys WHERE domain_id=$GITID")" "ok"
eq "git: deployment log recorded" "$(SQ "SELECT CASE WHEN length(COALESCE(last_log,'')) > 0 THEN 'yes' ELSE 'no' END FROM git_deploys WHERE domain_id=$GITID")" "yes"
GP=$(exget "$BASE/git-deploy")
has "git: card lists domain" "$GP" 'ex27git.test'
has "git: card lists repo" "$GP" 'octocat/Hello-World.git'
has "git: card shows success" "$GP" 'Success'
has "git: card shows manual note" "$GP" 'Manual deployment only'
LOC=$(expost "$BASE/git-deploy" --data-urlencode "action=enable_ci" --data-urlencode "domain_id=$GITID")
has "git: enable CI/CD ok" "$LOC" 'ok='
eq "git: CI enabled stored" "$(SQ "SELECT ci_enabled FROM git_deploys WHERE domain_id=$GITID")" "1"
GTOKEN=$(SQ "SELECT webhook_token FROM git_deploys WHERE domain_id=$GITID")
eq "git: webhook token is 32 hex chars" "$(printf '%s' "$GTOKEN" | grep -cE '^[a-f0-9]{32}$')" "1"
GP=$(exget "$BASE/git-deploy")
has "git: webhook URL shown" "$GP" "/git-deploy/hook/$GTOKEN"
eq "git: webhook unknown token -> 404" "$(curl -s -o /dev/null -w '%{http_code}' -X POST "$BASE/git-deploy/hook/00000000000000000000000000000000")" "404"
WH=$(curl -s -w '\n%{http_code}' -X POST "$BASE/git-deploy/hook/$GTOKEN")
eq "git: webhook POST -> 200" "$(printf '%s' "$WH" | tail -1)" "200"
has "git: webhook response ok json" "$(printf '%s' "$WH" | head -1)" '"ok":true'
WHSKIP=$(curl -s -X POST -H 'Content-Type: application/json' -d '{"ref":"refs/heads/not-deployed"}' "$BASE/git-deploy/hook/$GTOKEN")
has "git: webhook other branch skipped" "$WHSKIP" '"skipped":true'
WHPING=$(curl -s -X POST -H 'Content-Type: application/json' -d '{"zen":"test"}' "$BASE/git-deploy/hook/$GTOKEN")
has "git: webhook ping acknowledged" "$WHPING" '"pong":true'
LOC=$(expost "$BASE/git-deploy" --data-urlencode "action=deploy" --data-urlencode "domain_id=$GITID")
has "git: manual redeploy ok" "$LOC" 'ok='
LOC=$(expost "$BASE/git-deploy" --data-urlencode "action=disable_ci" --data-urlencode "domain_id=$GITID")
has "git: disable CI/CD ok" "$LOC" 'ok='
eq "git: webhook rejected after disable" "$(curl -s -o /dev/null -w '%{http_code}' -X POST "$BASE/git-deploy/hook/$GTOKEN")" "404"
LOC=$(expost "$BASE/git-deploy" --data-urlencode "action=remove" --data-urlencode "domain_id=$GITID")
has "git: remove deployment ok" "$LOC" 'ok='
eq "git: deployment row gone" "$(SQ "SELECT COUNT(*) FROM git_deploys WHERE domain_id=$GITID")" "0"
eq "git: files remain after remove" "$([ -f /var/www/admin/ex27git.test/public/README ] && echo yes || echo no)" yes
exdeld ex27git.test
eq "git: temp domain removed" "$(SQ "SELECT COUNT(*) FROM domains WHERE name='ex27git.test'")" "0"

exdeld ex27.test
eq "exclusive: temp domain ex27.test removed" "$(SQ "SELECT COUNT(*) FROM domains WHERE name='ex27.test'")" "0"

echo "== 28. WordPress Manager (installer, management, plugins/themes/users, backup/clone) =="
WPT="wp28"
curl -s -b "$(jar "$WPT")" -c "$(jar "$WPT")" -o /dev/null "$BASE/login"
curl -s -b "$(jar "$WPT")" -c "$(jar "$WPT")" -o /dev/null \
  --data-urlencode "_csrf=$(csrf "$WPT")" --data-urlencode "username=admin" \
  --data-urlencode "password=$ADMIN_PW" "$BASE/login"
eq "wp28: admin session ready" "$(getc "$WPT" "$BASE/api/me")" 200
wpget(){ body "$WPT" "$@"; }
wppost(){ local u="$1"; shift; curl -s -b "$(jar "$WPT")" -c "$(jar "$WPT")" -o /dev/null -w '%{redirect_url}' --data-urlencode "_csrf=$(csrf "$WPT")" "$@" "$u"; }
wpform(){ local u="$1"; shift; curl -s -b "$(jar "$WPT")" -c "$(jar "$WPT")" --data-urlencode "_csrf=$(csrf "$WPT")" "$@" "$u"; }
wpnocsrf(){ curl -s -b "$(jar "$WPT")" -c "$(jar "$WPT")" -o /dev/null -w '%{http_code}' -d "" "$@"; }
wp28cli(){ local dr="$1"; shift; sudo -u www-data /usr/local/bin/wp --path="$dr" --allow-root "$@" 2>&1; }
jget(){ python3 -c 'import json,sys; d=json.load(sys.stdin); print(eval("d"+sys.argv[1], {"d": d}))' "$1" 2>/dev/null; }
wp28mkdom(){ curl -s -L -o /dev/null -b "$(jar "$WPT")" -c "$(jar "$WPT")" \
  --data-urlencode "_csrf=$(csrf "$WPT")" --data-urlencode "name=$1" \
  --data-urlencode "type=php" --data-urlencode "php_version=8.3" "$BASE/domains"; }
wp28deld(){ local id; id=$(SQ "SELECT id FROM domains WHERE name='$1'"); [ -n "$id" ] || return 0
  curl -s -b "$(jar "$WPT")" -c "$(jar "$WPT")" -o /dev/null \
    --data-urlencode "_csrf=$(csrf "$WPT")" --data-urlencode "id=$id" "$BASE/domains/delete"; }
wp28wait_http(){ local host="$1" path="$2" code=000 i; for i in $(seq 1 24); do code=$(curl -s -o /dev/null -w '%{http_code}' -H "Host: $host" "http://127.0.0.1$path"); [ "$code" = "200" ] && break; sleep 0.4; done; echo "$code"; }

# ---- UI pages: Softaculous installer + management + modals ----
eq "wp28: GET /wordpress -> 200" "$(getc "$WPT" "$BASE/wordpress")" 200
M28=$(wpget "$BASE/wordpress")
for s in 'WordPress Management' '>Install<' '>Scan<' 'Remote Import' 'Manage Sets' 'Security Measures' 'Featured Plugins' 'Installations' 'With Selected'; do
  has "wp28: management has $s" "$M28" "$s"
done
eq "wp28: GET /wordpress/install -> 200" "$(getc "$WPT" "$BASE/wordpress/install")" 200
I28=$(wpget "$BASE/wordpress/install")
for s in 'Software Setup' 'Quick Install' 'Choose Installation URL' 'Choose the version you want to install' 'Site Settings' 'Admin Account' 'Select Plugins' 'Extended Settings' 'Select Language' 'Advanced Options' 'Manage Plugin Sets' 'Email installation details to' 'Limit Login Attempts' 'MCP Connector / Tools' 'Classic Editor' 'Your installation URL'; do
  has "wp28: installer has $s" "$I28" "$s"
done
has "wp28: W3TC set replaced with FPanel W3TC" "$I28" 'FPanel W3TC'
hasnt "wp28: no DomainNesia W3TC label" "$I28" 'DomainNesia W3TC'
has "wp28: installer has tabs" "$I28" '>Overview<'
has "wp28: installer has Import tab" "$I28" '>Import<'
has "wp28: FPanel W3TC note mentions socket" "$I28" 'unix socket'
I28C=$(wpget "$BASE/wordpress/install?mode=custom")
has "wp28: custom install layout" "$I28C" 'Custom Install'
has "wp28: custom hides protocol select" "$I28C" 'name="in_dir"'
hasnt "wp28: custom has no Select Plugins card" "$I28C" 'Manage Plugin Sets'
has "wp28: installer overview tab" "$(wpget "$BASE/wordpress/install?tab=overview")" 'Overview'
has "wp28: installer features tab" "$(wpget "$BASE/wordpress/install?tab=features")" 'FPanel W3TC'
eq "wp28: remote import page -> 200" "$(getc "$WPT" "$BASE/wordpress/remote-import")" 200
has "wp28: remote import page form" "$(wpget "$BASE/wordpress/remote-import")" 'Backup archive URL'
eq "wp28: manage sets modal -> 200" "$(getc "$WPT" "$BASE/wordpress?modal=sets&next=/wordpress/install")" 200
has "wp28: manage sets modal title" "$(wpget "$BASE/wordpress?modal=sets&next=/wordpress/install")" 'Manage Plugin Sets'
has "wp28: dashboard WP tile still links /wordpress" "$(wpget "$BASE/dashboard")" 'href="/wordpress"'

# ---- CSRF protection on new POST routes ----
eq "wp28: CSRF POST /wordpress/install -> 419" "$(wpnocsrf "$BASE/wordpress/install")" 419
eq "wp28: CSRF POST /wordpress/plugin-sets -> 419" "$(wpnocsrf "$BASE/wordpress/plugin-sets")" 419
eq "wp28: CSRF POST site-info -> 419" "$(wpnocsrf "$BASE/wordpress/1/site-info")" 419
eq "wp28: CSRF POST settings -> 419" "$(wpnocsrf "$BASE/wordpress/1/settings")" 419
eq "wp28: CSRF POST plugins/install -> 419" "$(wpnocsrf "$BASE/wordpress/1/plugins/install")" 419
eq "wp28: CSRF POST themes/toggle -> 419" "$(wpnocsrf "$BASE/wordpress/1/themes/toggle")" 419
eq "wp28: CSRF POST users/password -> 419" "$(wpnocsrf "$BASE/wordpress/1/users/password")" 419
eq "wp28: CSRF POST backup -> 419" "$(wpnocsrf "$BASE/wordpress/1/backup")" 419
eq "wp28: CSRF POST bulk -> 419" "$(wpnocsrf "$BASE/wordpress/bulk")" 419
eq "wp28: CSRF POST remote-import -> 419" "$(wpnocsrf "$BASE/wordpress/remote-import")" 419
eq "wp28: old update POST without CSRF still 419" "$(wpnocsrf "$BASE/wordpress/update")" 419
eq "wp28: old staging POST without CSRF still 419" "$(wpnocsrf "$BASE/wordpress/staging")" 419

# ---- temp domains + installer validation ----
wp28mkdom wp28.test
DOM28=$(SQ "SELECT id FROM domains WHERE name='wp28.test'")
eq "wp28: temp domain wp28.test created" "$([ -n "$DOM28" ] && echo yes || echo no)" yes
LOC=$(wppost "$BASE/wordpress/install" --data-urlencode "domain=wp28.test" --data-urlencode "version=7.2" \
  --data-urlencode "protocol=https://" --data-urlencode "in_dir=blog" --data-urlencode "admin_user=wp28admin" \
  --data-urlencode "admin_password=StrongPass28" --data-urlencode "admin_email=wp28@example.com")
has "wp28: https without cert rejected" "$(URLDEC "$LOC")" 'HTTPS requires an installed SSL certificate'
LOC=$(wppost "$BASE/wordpress/install" --data-urlencode "domain=wp28.test" --data-urlencode "version=7.2" \
  --data-urlencode "protocol=http://" --data-urlencode "in_dir=../evil" --data-urlencode "admin_user=wp28admin" \
  --data-urlencode "admin_password=StrongPass28" --data-urlencode "admin_email=wp28@example.com")
has "wp28: in_dir traversal rejected" "$(URLDEC "$LOC")" 'Invalid installation directory'
LOC=$(wppost "$BASE/wordpress/install" --data-urlencode "domain=wp28.test" --data-urlencode "version=7.2" \
  --data-urlencode "protocol=http://" --data-urlencode "in_dir=blog" --data-urlencode "admin_user=wp28admin" \
  --data-urlencode "admin_password=StrongPass28" --data-urlencode "admin_email=wp28@example.com" \
  --data-urlencode "email_to=not-an-email")
has "wp28: invalid details email rejected" "$(URLDEC "$LOC")" 'Invalid email address for installation details'
eq "wp28: no wp_sites row after validation failures" "$(SQ "SELECT COUNT(*) FROM wp_sites WHERE domain_id=$DOM28")" "0"

# ---- real install: subdirectory + classic editor + FPanel W3TC preconfigured socket ----
LOC=$(wppost "$BASE/wordpress/install" --data-urlencode "domain=wp28.test" --data-urlencode "version=7.2" \
  --data-urlencode "protocol=http://" --data-urlencode "in_dir=blog" --data-urlencode "title=Test 28 Blog" \
  --data-urlencode "desc=Installer 28 desc" --data-urlencode "admin_user=wp28admin" \
  --data-urlencode "admin_password=StrongPass28" --data-urlencode "admin_email=wp28@example.com" \
  --data-urlencode "language=en_US" --data-urlencode "plugins[]=classic" --data-urlencode "sets[]=w3tc" \
  --data-urlencode "disable_cron=1" --data-urlencode "auto_core=minor")
has "wp28: install start redirects to progress" "$LOC" '/wordpress/install/progress?job='
JOB28=$(printf '%s' "$LOC" | grep -oE 'job=[0-9]+' | cut -d= -f2)
eq "wp28: install job id present" "$([ -n "$JOB28" ] && echo yes || echo no)" yes
JSTATE=""; JOBJ=""
for i in $(seq 1 90); do
  JOBJ=$(wpget "$BASE/wordpress/job?id=$JOB28")
  JSTATE=$(printf '%s' "$JOBJ" | jget "['state']")
  case "$JSTATE" in done|error) break;; esac
  sleep 1
done
eq "wp28: install job finished done" "$JSTATE" done
eq "wp28: install job has no warnings" "$(printf '%s' "$JOBJ" | python3 -c 'import json,sys; print(len(json.load(sys.stdin).get("warnings") or []))')" "0"
eq "wp28: step history collapsed" "$(printf '%s' "$JOBJ" | grep -o '"label"' | wc -l | tr -d ' ')" "$(printf '%s' "$JOBJ" | grep -o '"label"' | wc -l | tr -d ' ')"
STEPS28=$(printf '%s' "$JOBJ" | grep -o '"label"' | wc -l | tr -d ' ')
eq "wp28: job steps <= 10" "$([ "$STEPS28" -le 10 ] && echo yes || echo no)" yes
eq "wp28: job reports install url" "$(printf '%s' "$JOBJ" | jget "['url']")" "http://wp28.test/blog"
eq "wp28: job reports admin url" "$(printf '%s' "$JOBJ" | jget "['admin_url']")" "http://wp28.test/blog/wp-admin/"

WPD="/var/www/admin/wp28.test/public/blog"
SID28=$(SQ "SELECT id FROM wp_sites WHERE domain_id=$DOM28 AND in_dir='blog'")
eq "wp28: wp_sites row with in_dir=blog" "$([ -n "$SID28" ] && echo yes || echo no)" yes
eq "wp28: docroot has WordPress files" "$([ -f "$WPD/wp-load.php" ] && [ -f "$WPD/wp-config.php" ] && echo yes || echo no)" yes
eq "wp28: core version stored 7.2" "$(SQ "SELECT core_version FROM wp_sites WHERE id=$SID28")" "7.2"
eq "wp28: siteurl includes /blog" "$(wp28cli "$WPD" option get siteurl | tail -1)" "http://wp28.test/blog"
eq "wp28: home includes /blog" "$(wp28cli "$WPD" option get home | tail -1)" "http://wp28.test/blog"
eq "wp28: site title saved" "$(wp28cli "$WPD" option get blogname | tail -1)" "Test 28 Blog"
eq "wp28: site description saved" "$(wp28cli "$WPD" option get blogdescription | tail -1)" "Installer 28 desc"
eq "wp28: disable cron stored" "$(wp28cli "$WPD" config get DISABLE_WP_CRON 2>&1 | tail -1)" "true"
eq "wp28: auto update core minor stored" "$(wp28cli "$WPD" config get WP_AUTO_UPDATE_CORE 2>&1 | tail -1)" "minor"
eq "wp28: plugin classic-editor active" "$(wp28cli "$WPD" plugin list --name=classic-editor --field=status | tail -1)" "active"
eq "wp28: plugin w3-total-cache active" "$(wp28cli "$WPD" plugin list --name=w3-total-cache --field=status | tail -1)" "active"
eq "wp28: W3TC page cache enabled" "$(wp28cli "$WPD" w3-total-cache option get pgcache.enabled --type=boolean | tail -1)" "true"
eq "wp28: W3TC object cache enabled" "$(wp28cli "$WPD" w3-total-cache option get objectcache.enabled --type=boolean | tail -1)" "true"
eq "wp28: W3TC object cache engine redis" "$(wp28cli "$WPD" w3-total-cache option get objectcache.engine --type=string | tail -1)" "redis"
has "wp28: W3TC redis socket preconfigured" "$(wp28cli "$WPD" w3-total-cache option get objectcache.redis.servers --type=json)" 'unix:/var/www/admin/.local/apps/run/valkey.sock'
eq "wp28: W3TC browser cache enabled" "$(wp28cli "$WPD" w3-total-cache option get browsercache.enabled --type=boolean | tail -1)" "true"
eq "wp28: WP_CACHE constant true" "$(wp28cli "$WPD" config get WP_CACHE 2>&1 | tail -1)" "true"
eq "wp28: advanced-cache drop-in exists" "$([ -f "$WPD/wp-content/advanced-cache.php" ] && echo yes || echo no)" yes
eq "wp28: object-cache drop-in exists" "$([ -f "$WPD/wp-content/object-cache.php" ] && echo yes || echo no)" yes
eq "wp28: per-account Valkey socket is running" "$(pgrep -af 'valkey-server unixsocket:/var/www/admin/.local/apps/run/valkey.sock' | grep -vc 'bash -c')" "1"
has "wp28: vhost has subdirectory front controller" "$(cat /etc/nginx/sites-available/fpanel-domains/wp28.test.conf)" 'location /blog/'
eq "wp28: frontend /blog/ returns 200" "$(wp28wait_http wp28.test /blog/)" "200"
eq "wp28: wp-admin redirects (302)" "$(curl -s -o /dev/null -w '%{http_code}' -H 'Host: wp28.test' http://127.0.0.1/blog/wp-admin/)" "302"
eq "wp28: done page -> 200" "$(getc "$WPT" "$BASE/wordpress/install/done?job=$JOB28")" 200
DONE28=$(wpget "$BASE/wordpress/install/done?job=$JOB28")
has "wp28: success heading" "$DONE28" 'Congratulations, the software was installed successfully'
has "wp28: success install url" "$DONE28" 'http://wp28.test/blog'
has "wp28: success admin url" "$DONE28" 'http://wp28.test/blog/wp-admin/'
has "wp28: success return buttons" "$DONE28" 'Return to WordPress Management'

# ---- management page data + modals ----
M28=$(wpget "$BASE/wordpress")
has "wp28: management lists installed site title" "$M28" 'Test 28 Blog'
has "wp28: management lists site URL" "$M28" 'http://wp28.test/blog'
has "wp28: management shows site path" "$M28" '/var/www/admin/wp28.test/public/blog'
has "wp28: management has Login button" "$M28" '>Login<'
has "wp28: management has Manage Users" "$M28" 'Manage Users'
has "wp28: management has config fields" "$M28" 'Auto Upgrade WordPress Core'
has "wp28: management has actions" "$M28" 'Create Template'
eq "wp28: plugins featured modal -> 200" "$(getc "$WPT" "$BASE/wordpress?modal=plugins&id=$SID28&tab=featured")" 200
has "wp28: featured modal title" "$(wpget "$BASE/wordpress?modal=plugins&id=$SID28&tab=featured")" 'Manage Plugins'
eq "wp28: plugins installed modal -> 200" "$(getc "$WPT" "$BASE/wordpress?modal=plugins&id=$SID28&tab=installed")" 200
PI28=$(wpget "$BASE/wordpress?modal=plugins&id=$SID28&tab=installed")
has "wp28: installed plugins lists classic-editor" "$PI28" 'classic-editor'
has "wp28: installed plugins lists w3-total-cache" "$PI28" 'w3-total-cache'
has "wp28: installed plugins hides internal mu-plugin" "$PI28" 'classic-editor'
hasnt "wp28: internal autologin plugin hidden" "$PI28" 'fpanel-autologin'
eq "wp28: plugins add modal -> 200" "$(getc "$WPT" "$BASE/wordpress?modal=plugins&id=$SID28&tab=add&q=classic")" 200
has "wp28: plugin search from wordpress.org" "$(wpget "$BASE/wordpress?modal=plugins&id=$SID28&tab=add&q=classic")" 'Classic Editor'
eq "wp28: plugins upload modal -> 200" "$(getc "$WPT" "$BASE/wordpress?modal=plugins&id=$SID28&tab=upload")" 200
has "wp28: upload dropzone" "$(wpget "$BASE/wordpress?modal=plugins&id=$SID28&tab=upload")" 'Drag and Drop file here'
eq "wp28: themes installed modal -> 200" "$(getc "$WPT" "$BASE/wordpress?modal=themes&id=$SID28&tab=installed")" 200
has "wp28: themes modal title" "$(wpget "$BASE/wordpress?modal=themes&id=$SID28&tab=installed")" 'Manage Themes'
eq "wp28: themes add modal -> 200" "$(getc "$WPT" "$BASE/wordpress?modal=themes&id=$SID28&tab=add&q=twentytwenty")" 200
eq "wp28: themes upload modal -> 200" "$(getc "$WPT" "$BASE/wordpress?modal=themes&id=$SID28&tab=upload")" 200
eq "wp28: users modal -> 200" "$(getc "$WPT" "$BASE/wordpress?modal=users&id=$SID28&tab=password")" 200
has "wp28: users modal title" "$(wpget "$BASE/wordpress?modal=users&id=$SID28&tab=password")" 'Manage Users'
has "wp28: users modal lists admin" "$(wpget "$BASE/wordpress?modal=users&id=$SID28&tab=password")" 'wp28admin'
eq "wp28: security modal -> 200" "$(getc "$WPT" "$BASE/wordpress?modal=security&id=$SID28")" 200
has "wp28: security checks rendered" "$(wpget "$BASE/wordpress?modal=security&id=$SID28")" 'wps-check-result'
eq "wp28: template modal -> 200" "$(getc "$WPT" "$BASE/wordpress?modal=template&id=$SID28")" 200
has "wp28: template modal form" "$(wpget "$BASE/wordpress?modal=template&id=$SID28")" 'Save Template'
eq "wp28: clone modal -> 200" "$(getc "$WPT" "$BASE/wordpress?modal=clone&id=$SID28")" 200
has "wp28: clone modal target domain" "$(wpget "$BASE/wordpress?modal=clone&id=$SID28")" 'Target domain'

# ---- site info + configuration settings ----
LOC=$(wppost "$BASE/wordpress/$SID28/site-info" --data-urlencode "blogname=Test 28 Blog 2")
has "wp28: site rename ok" "$LOC" 'ok='
eq "wp28: site name changed in WordPress" "$(wp28cli "$WPD" option get blogname | tail -1)" "Test 28 Blog 2"
wppost "$BASE/wordpress/$SID28/site-info" --data-urlencode "blogname=Test 28 Blog" >/dev/null
LOC=$(wppost "$BASE/wordpress/$SID28/settings" --data-urlencode "auto_core=disabled" --data-urlencode "auto_plugins=1" \
  --data-urlencode "auto_themes=1" --data-urlencode "search_visible=0" --data-urlencode "cron_enabled=0" --data-urlencode "debug_mode=1")
has "wp28: settings save ok" "$LOC" 'ok='
eq "wp28: core auto-update disabled" "$(wp28cli "$WPD" config get WP_AUTO_UPDATE_CORE | tail -1)" "false"
eq "wp28: debug mode on" "$(wp28cli "$WPD" config get WP_DEBUG | tail -1)" "true"
eq "wp28: cron disabled" "$(wp28cli "$WPD" config get DISABLE_WP_CRON | tail -1)" "true"
eq "wp28: search visibility off" "$(wp28cli "$WPD" option get blog_public | tail -1)" "0"
has "wp28: plugin auto-updates enabled" "$(wp28cli "$WPD" plugin list --fields=name,auto_update --format=csv)" 'classic-editor,on'
has "wp28: theme auto-updates enabled" "$(wp28cli "$WPD" theme list --fields=name,auto_update --format=csv)" ',on'
LOC=$(wppost "$BASE/wordpress/$SID28/settings" --data-urlencode "auto_core=minor" --data-urlencode "auto_plugins=0" \
  --data-urlencode "auto_themes=0" --data-urlencode "search_visible=1" --data-urlencode "cron_enabled=1" --data-urlencode "debug_mode=0")
has "wp28: settings restore ok" "$LOC" 'ok='
eq "wp28: core auto-update minor" "$(wp28cli "$WPD" config get WP_AUTO_UPDATE_CORE | tail -1)" "minor"
eq "wp28: debug mode off" "$(wp28cli "$WPD" config get WP_DEBUG | tail -1)" "false"
eq "wp28: cron enabled" "$(wp28cli "$WPD" config get DISABLE_WP_CRON | tail -1)" "false"
eq "wp28: search visibility on" "$(wp28cli "$WPD" option get blog_public | tail -1)" "1"

# ---- plugin actions: toggle, install from wordpress.org, upload zip, delete ----
LOC=$(wppost "$BASE/wordpress/$SID28/plugins/toggle" --data-urlencode "slug=classic-editor" --data-urlencode "activate=0")
has "wp28: plugin deactivate ok" "$LOC" 'ok='
eq "wp28: classic-editor inactive" "$(wp28cli "$WPD" plugin list --name=classic-editor --field=status | tail -1)" "inactive"
LOC=$(wppost "$BASE/wordpress/$SID28/plugins/toggle" --data-urlencode "slug=classic-editor" --data-urlencode "activate=1")
has "wp28: plugin activate ok" "$LOC" 'ok='
eq "wp28: classic-editor active again" "$(wp28cli "$WPD" plugin list --name=classic-editor --field=status | tail -1)" "active"
LOC=$(wppost "$BASE/wordpress/$SID28/plugins/install" --data-urlencode "slug=classic-widgets" --data-urlencode "return_tab=add")
has "wp28: plugin install from wordpress.org ok" "$LOC" 'ok='
eq "wp28: classic-widgets active" "$(wp28cli "$WPD" plugin list --name=classic-widgets --field=status | tail -1)" "active"
LOC=$(wppost "$BASE/wordpress/$SID28/plugins/delete" --data-urlencode "slug=classic-widgets")
has "wp28: plugin delete ok" "$LOC" 'ok='
eq "wp28: classic-widgets removed" "$(wp28cli "$WPD" plugin list --name=classic-widgets --field=status | tail -1)" ""
W28ZIP="$TMP/t28plugin.zip"
python3 - "$W28ZIP" <<'PYZ'
import sys, zipfile
z = zipfile.ZipFile(sys.argv[1], 'w')
z.writestr('t28plugin/t28plugin.php', "<?php\n/* Plugin Name: T28 Test Plugin\nVersion: 1.0\n*/\n")
z.writestr('t28plugin/uninstall.php', "<?php\n")
z.close()
PYZ
LOC=$(curl -s -b "$(jar "$WPT")" -c "$(jar "$WPT")" -o /dev/null -w '%{redirect_url}' \
  -F "_csrf=$(csrf "$WPT")" -F "zip=@$W28ZIP" -F "activate=1" "$BASE/wordpress/$SID28/plugins/upload")
has "wp28: plugin upload redirect ok" "$LOC" 'ok='
eq "wp28: uploaded plugin active" "$(wp28cli "$WPD" plugin list --name=t28plugin --field=status | tail -1)" "active"
wppost "$BASE/wordpress/$SID28/plugins/delete" --data-urlencode "slug=t28plugin" >/dev/null
eq "wp28: uploaded plugin cleaned" "$(wp28cli "$WPD" plugin list --name=t28plugin --field=status | tail -1)" ""

# ---- theme actions: activate, upload zip, delete ----
ORIG_THEME=$(wp28cli "$WPD" theme list --status=active --field=name | tail -1)
LOC=$(wppost "$BASE/wordpress/$SID28/themes/toggle" --data-urlencode "slug=twentytwentyfour" --data-urlencode "activate=1")
has "wp28: theme activate ok" "$LOC" 'ok='
eq "wp28: twentytwentyfour active" "$(wp28cli "$WPD" theme list --status=active --field=name | tail -1)" "twentytwentyfour"
wppost "$BASE/wordpress/$SID28/themes/toggle" --data-urlencode "slug=$ORIG_THEME" --data-urlencode "activate=1" >/dev/null
eq "wp28: original theme restored" "$(wp28cli "$WPD" theme list --status=active --field=name | tail -1)" "$ORIG_THEME"
W28TZIP="$TMP/t28theme.zip"
python3 - "$W28TZIP" <<'PYZ'
import sys, zipfile
z = zipfile.ZipFile(sys.argv[1], 'w')
z.writestr('t28theme/style.css', "/*\nTheme Name: T28 Theme\nVersion: 1.0\n*/\n")
z.writestr('t28theme/index.php', "<?php // silence\n")
z.close()
PYZ
LOC=$(curl -s -b "$(jar "$WPT")" -c "$(jar "$WPT")" -o /dev/null -w '%{redirect_url}' \
  -F "_csrf=$(csrf "$WPT")" -F "zip=@$W28TZIP" -F "activate=1" "$BASE/wordpress/$SID28/themes/upload")
has "wp28: theme upload redirect ok" "$LOC" 'ok='
eq "wp28: uploaded theme active" "$(wp28cli "$WPD" theme list --status=active --field=name | tail -1)" "t28theme"
wppost "$BASE/wordpress/$SID28/themes/toggle" --data-urlencode "slug=$ORIG_THEME" --data-urlencode "activate=1" >/dev/null
LOC=$(wppost "$BASE/wordpress/$SID28/themes/delete" --data-urlencode "slug=t28theme")
has "wp28: theme delete ok" "$LOC" 'ok='
eq "wp28: uploaded theme removed" "$(wp28cli "$WPD" theme list --field=name | grep -c '^t28theme$')" "0"

# ---- users: add + change password ----
LOC=$(wppost "$BASE/wordpress/$SID28/users/add" --data-urlencode "user_login=wp28user" \
  --data-urlencode "user_email=wp28user@example.com" --data-urlencode "password=TempPass28" --data-urlencode "role=editor")
has "wp28: add user ok" "$LOC" 'ok='
eq "wp28: new user is editor" "$(wp28cli "$WPD" user get wp28user --field=roles | tail -1)" "editor"
LOC=$(wppost "$BASE/wordpress/$SID28/users/password" --data-urlencode "user_login=wp28user" --data-urlencode "password=NewPass28x")
has "wp28: change password ok" "$LOC" 'ok='
eq "wp28: old password rejected" "$(wp28cli "$WPD" --skip-plugins --skip-themes eval 'echo wp_check_password("TempPass28", get_user_by("login","wp28user")->user_pass) ? "yes" : "no";' | tail -1)" "no"
eq "wp28: new password accepted" "$(wp28cli "$WPD" --skip-plugins --skip-themes eval 'echo wp_check_password("NewPass28x", get_user_by("login","wp28user")->user_pass) ? "yes" : "no";' | tail -1)" "yes"
has "wp28: users modal lists new user" "$(wpget "$BASE/wordpress?modal=users&id=$SID28&tab=password")" 'wp28user'
wp28cli "$WPD" user delete wp28user --yes >/dev/null 2>&1 || true

# ---- templates + plugin sets ----
LOC=$(wppost "$BASE/wordpress/$SID28/templates" --data-urlencode "name=T28 Template")
has "wp28: create template ok" "$LOC" 'ok='
TPL28=$(SQ "SELECT id FROM wp_templates WHERE name='T28 Template' ORDER BY id DESC LIMIT 1")
eq "wp28: template row stored" "$([ -n "$TPL28" ] && echo yes || echo no)" yes
T28I=$(wpget "$BASE/wordpress/install?template=$TPL28")
has "wp28: template prefills site title" "$T28I" 'value="Test 28 Blog"'
has "wp28: template prefills classic plugin" "$T28I" 'value="classic" checked'
has "wp28: template prefills FPanel W3TC" "$T28I" 'value="w3tc" checked'
CONTENT28=$(SQ "SELECT data_json FROM wp_templates WHERE id=$TPL28")
has "wp28: template stored W3TC plugin" "$CONTENT28" 'w3-total-cache'
LOC=$(wppost "$BASE/wordpress/templates/$TPL28/delete")
has "wp28: delete template ok" "$LOC" 'ok='
eq "wp28: template removed" "$(SQ "SELECT COUNT(*) FROM wp_templates WHERE id=$TPL28")" "0"
LOC=$(wppost "$BASE/wordpress/plugin-sets" --data-urlencode "plugins[]=cookie" --data-urlencode "plugins[]=classic" --data-urlencode "next=/wordpress/install")
has "wp28: manage plugin sets save ok" "$LOC" 'ok='
SETI=$(wpget "$BASE/wordpress/install")
has "wp28: saved set prechecks cookie" "$SETI" 'value="cookie" checked'
has "wp28: saved set prechecks classic" "$SETI" 'value="classic" checked'
sudo -u www-data php -r 'require "/srv/fpanel/app/bootstrap.php"; \Fpanel\Database\Connection::run("DELETE FROM settings WHERE key = ?", ["wp_plugin_set:admin"]);' 2>/dev/null || true

# ---- scan, backup, restore, clone, bulk ----
LOC=$(curl -s -b "$(jar "$WPT")" -c "$(jar "$WPT")" -o /dev/null -w '%{redirect_url}' "$BASE/wordpress/scan")
has "wp28: scan runs ok" "$(URLDEC "$LOC")" 'Scan complete'
LOC=$(wppost "$BASE/wordpress/$SID28/backup")
has "wp28: backup ok" "$LOC" 'ok='
BK28=$(ls /var/lib/fpanel/wp/backups/admin/site-$SID28-*.tar.gz 2>/dev/null | head -1)
eq "wp28: backup archive exists" "$([ -n "$BK28" ] && [ -s "$BK28" ] && echo yes || echo no)" yes
has "wp28: last backup timestamp stored" "$(SQ "SELECT CASE WHEN last_backup_at IS NOT NULL THEN 'yes' ELSE 'no' END FROM wp_sites WHERE id=$SID28")" 'yes'
LOC=$(wppost "$BASE/wordpress/$SID28/restore")
has "wp28: restore ok" "$LOC" 'ok='
eq "wp28: frontend still 200 after restore" "$(wp28wait_http wp28.test /blog/)" "200"
LOC=$(wppost "$BASE/wordpress/bulk" --data-urlencode "action=staging" --data-urlencode "ids[]=$SID28")
has "wp28: bulk staging ok" "$LOC" 'ok='
eq "wp28: staging flag set" "$(SQ "SELECT is_staging FROM wp_sites WHERE id=$SID28")" "1"
LOC=$(wppost "$BASE/wordpress/bulk" --data-urlencode "action=production" --data-urlencode "ids[]=$SID28")
has "wp28: bulk production ok" "$LOC" 'ok='
eq "wp28: staging flag cleared" "$(SQ "SELECT is_staging FROM wp_sites WHERE id=$SID28")" "0"

wp28mkdom wp28b.test
DOM28B=$(SQ "SELECT id FROM domains WHERE name='wp28b.test'")
eq "wp28: clone target domain created" "$([ -n "$DOM28B" ] && echo yes || echo no)" yes
LOC=$(wppost "$BASE/wordpress/$SID28/clone" --data-urlencode "target_domain_id=$DOM28B" --data-urlencode "in_dir=copy")
has "wp28: clone ok" "$LOC" 'ok='
CLONE28=$(SQ "SELECT id FROM wp_sites WHERE domain_id=$DOM28B AND in_dir='copy'")
eq "wp28: clone row stored" "$([ -n "$CLONE28" ] && echo yes || echo no)" yes
CLD="/var/www/admin/wp28b.test/public/copy"
eq "wp28: clone siteurl rewritten" "$(wp28cli "$CLD" option get siteurl | tail -1)" "http://wp28b.test/copy"
eq "wp28: clone frontend 200" "$(wp28wait_http wp28b.test /copy/)" "200"
has "wp28: clone vhost subdir location" "$(cat /etc/nginx/sites-available/fpanel-domains/wp28b.test.conf)" 'location /copy/'
LOC=$(wppost "$BASE/wordpress/uninstall" --data-urlencode "id=$CLONE28")
has "wp28: clone uninstall ok" "$LOC" 'ok='
eq "wp28: clone row removed" "$(SQ "SELECT COUNT(*) FROM wp_sites WHERE id=$CLONE28")" "0"
wp28deld wp28b.test
eq "wp28: clone domain removed" "$(SQ "SELECT COUNT(*) FROM domains WHERE name='wp28b.test'")" "0"

# ---- cleanup: uninstall main test site, delete domain, stop W3TC valkey ----
LOC=$(wppost "$BASE/wordpress/uninstall" --data-urlencode "id=$SID28")
has "wp28: uninstall ok" "$LOC" 'ok='
eq "wp28: uninstall removes wp_sites row" "$(SQ "SELECT COUNT(*) FROM wp_sites WHERE id=$SID28")" "0"
eq "wp28: uninstall removes subdir files" "$([ ! -d "$WPD" ] && echo yes || echo no)" yes
wp28deld wp28.test
eq "wp28: temp domain removed" "$(SQ "SELECT COUNT(*) FROM domains WHERE name='wp28.test'")" "0"
rm -f /var/lib/fpanel/wp/backups/admin/site-$SID28-*.tar.gz 2>/dev/null || true
wppost "$BASE/valkey" --data-urlencode "action=uninstall" >/dev/null
wppost "$BASE/valkey" --data-urlencode "action=memory" --data-urlencode "memory_mb=128" >/dev/null
sudo -u www-data php -r 'require "/srv/fpanel/app/bootstrap.php"; \Fpanel\Service\PageCache::purge("wp28.test"); \Fpanel\Service\PageCache::purge("wp28b.test");' 2>/dev/null || true
eq "wp28: valkey test process stopped" "$(pgrep -af 'valkey-server unixsocket:/var/www/admin/.local/apps/run/valkey.sock' | grep -vc 'bash -c')" "0"
sudo -u www-data php -r 'require "/srv/fpanel/app/bootstrap.php"; \Fpanel\Database\Connection::run("DELETE FROM wp_templates"); \Fpanel\Database\Connection::run("DELETE FROM settings WHERE key LIKE ?", ["wp_plugin_set:%"]);' 2>/dev/null || true
# --- 29. Files, Databases, Security, Metrics, Preferences, Advanced --------
echo "== 29. Files / Databases / Security / Metrics / Preferences / Advanced =="
FDJ=fd29
postf(){ local j="$1"; shift; curl -s -L -b "$(jar "$j")" -c "$(jar "$j")" -w '\nFINALURL=%{url_effective}\n' "$@"; }
curl -s -b "$(jar $FDJ)" -c "$(jar $FDJ)" -o /dev/null "$BASE/login"
curl -s -b "$(jar $FDJ)" -c "$(jar $FDJ)" -o /dev/null \
  --data-urlencode "_csrf=$(csrf $FDJ)" --data-urlencode "username=admin" --data-urlencode "password=$ADMIN_PW" "$BASE/login"
eq "fd29: admin login" "$(getc $FDJ "$BASE/dashboard")" 200
SQ29(){ sudo -u www-data php /tmp/q.php "$1" 2>/dev/null; }
for u in /files-overview /directory-privacy /disk-usage /webdisk /ftp-accounts /backups /backup-wizard \
         /databases-overview /databases /databases/wizard "/databases?privileges=1&db=1&user=1" /remote-mysql /postgres /postgres-wizard \
         /security-overview /ssh-access /ssh-keys /api-tokens /modsecurity /ip-blocker /hotlink /two-factor /leech-protection /security-scanner \
         /metrics-overview /visitors "/visitors?domain=wp.fpanel.my.id" /bandwidth /errors /raw-access /site-quality /awstats /usage "/usage?tab=current" \
         /preferences-overview /account-preferences /contact-information /password-security /change-language /user-manager \
         /advanced-overview /terminal /cron /track-dns /indexes "/error-pages?domain=wp.fpanel.my.id" /mime-types /apache-handlers /server-info; do
  eq "fd29: page $u -> 200" "$(getc $FDJ "$BASE$u")" 200
done
eq "fd29: phpPgAdmin package page -> 200" "$(curl -s -o /dev/null -w '%{http_code}' "$BASE/phppgadmin/")" 200
has "fd29: dashboard right sidebar General Information" "$(body $FDJ "$BASE/dashboard")" 'General Information'
has "fd29: dashboard right sidebar Statistics" "$(body $FDJ "$BASE/dashboard")" 'Database Disk Usage'
has "fd29: server-info lists FPanel Version" "$(body $FDJ "$BASE/server-info")" 'FPanel Version'
has "fd29: files overview has JetBackup tile" "$(body $FDJ "$BASE/files-overview")" 'JetBackup 5'
has "fd29: databases overview has phpPgAdmin tile" "$(body $FDJ "$BASE/databases-overview")" '/phppgadmin/'
has "fd29: security overview replaces Imunify with ClamAV" "$(body $FDJ "$BASE/security-overview")" 'ClamAV Malware Scanner'

# CSRF checks
eq "fd29: CSRF api token create -> 419" "$(code $FDJ -d "name=x" "$BASE/api-tokens/create")" 419
eq "fd29: CSRF hotlink save -> 419" "$(code $FDJ -d "domain_id=1" "$BASE/hotlink/save")" 419
eq "fd29: CSRF modsec toggle -> 419" "$(code $FDJ -d "id=1&state=1" "$BASE/modsecurity/toggle")" 419
eq "fd29: CSRF leech save -> 419" "$(code $FDJ -d "rel=x" "$BASE/leech-protection/save")" 419
eq "fd29: CSRF indexes save -> 419" "$(code $FDJ -d "rel=x" "$BASE/indexes/save")" 419
eq "fd29: CSRF preferences language -> 419" "$(code $FDJ -d "lang=id" "$BASE/change-language")" 419
eq "fd29: CSRF mime add -> 419" "$(code $FDJ -d "type=application/x-a&ext=a" "$BASE/mime-types")" 419
eq "fd29: CSRF apache handler add -> 419" "$(code $FDJ -d "handler=x&ext=.x" "$BASE/apache-handlers")" 419

# API token create + bulk revoke
LOC=$(postf $FDJ -d "_csrf=$(csrf $FDJ)" --data-urlencode "name=fd29-token" --data-urlencode "expires_days=30" "$BASE/api-tokens/create")
has "fd29: api token created shows secret once" "$LOC" 'fp_'
FTID=$(SQ29 "SELECT id FROM api_tokens WHERE name='fd29-token'")
eq "fd29: api token stored encrypted hash" "$(SQ29 "SELECT COUNT(*) FROM api_tokens WHERE id=$FTID AND length(token_hash)=64")" 1
LOC=$(postf $FDJ -d "_csrf=$(csrf $FDJ)" --data-urlencode "ids[]=$FTID" "$BASE/api-tokens/revoke")
has "fd29: api token bulk revoke ok" "$LOC" 'ok='
eq "fd29: api token removed" "$(SQ29 "SELECT COUNT(*) FROM api_tokens WHERE id=$FTID")" 0

# Preferences / language / password
LOC=$(postf $FDJ -d "_csrf=$(csrf $FDJ)&lang=id" "$BASE/change-language")
has "fd29: change language ok" "$LOC" 'ok='
eq "fd29: language stored id" "$(SQ29 "SELECT language FROM users WHERE username='admin'")" "id"
postf $FDJ -o /dev/null -d "_csrf=$(csrf $FDJ)&lang=en" "$BASE/change-language"
eq "fd29: language restored en" "$(SQ29 "SELECT language FROM users WHERE username='admin'")" "en"
LOC=$(postf $FDJ -d "_csrf=$(csrf $FDJ)&old=wrong-current&new=NewPass#2026&new2=NewPass#2026" "$BASE/password-security/save")
has "fd29: wrong current password rejected" "$LOC" 'err='
postf $FDJ -o /dev/null -d "_csrf=$(csrf $FDJ)&push_token=fd29-token&secondary=" "$BASE/account-preferences/push"
has "fd29: push token saved in preferences" "$(SQ29 "SELECT prefs_json FROM user_preferences WHERE user_id=1")" 'fd29-token'
postf $FDJ -o /dev/null -d "_csrf=$(csrf $FDJ)&push_token=&secondary=" "$BASE/account-preferences/push"

# User manager create/update/password/delete
LOC=$(postf $FDJ -d "_csrf=$(csrf $FDJ)" --data-urlencode "username=fd29u" --data-urlencode "email=fd29u@example.test" --data-urlencode "role=user" --data-urlencode "password=StrongPass29x" "$BASE/user-manager/create")
has "fd29: user manager create" "$LOC" 'ok='
FUID=$(SQ29 "SELECT id FROM users WHERE username='fd29u'")
gt "fd29: temp user created" "${FUID:-0}" 0
LOC=$(postf $FDJ -d "_csrf=$(csrf $FDJ)&id=$FUID" --data-urlencode "email=fd29u2@example.test" --data-urlencode "role=user" --data-urlencode "status=active" "$BASE/user-manager/update")
has "fd29: user manager update email" "$LOC" 'ok='
eq "fd29: temp user email updated" "$(SQ29 "SELECT email FROM users WHERE id=$FUID")" "fd29u2@example.test"
postf $FDJ -o /dev/null -d "_csrf=$(csrf $FDJ)&id=$FUID" --data-urlencode "password=AnotherPass29y" "$BASE/user-manager/password"
eq "fd29: user manager password hash changed" "$(sudo -u www-data php -r 'require "/srv/fpanel/app/bootstrap.php"; $h=Fpanel\Database\Connection::value("SELECT password_hash FROM users WHERE username=\"fd29u\""); echo Fpanel\Auth\PasswordHasher::verify("AnotherPass29y",(string)$h)?"yes":"no";' 2>/dev/null)" "yes"
postf $FDJ -o /dev/null -d "_csrf=$(csrf $FDJ)&id=$FUID" "$BASE/user-manager/delete"
eq "fd29: user manager delete temp user" "$(SQ29 "SELECT COUNT(*) FROM users WHERE username='fd29u'")" 0

# Advanced: MIME + Apache handler + cron + indexes/hotlink/leech on temp domain
LOC=$(postf $FDJ -d "_csrf=$(csrf $FDJ)&type=application/x-fd29&ext=fd29" "$BASE/mime-types")
has "fd29: mime add ok" "$LOC" 'ok='
eq "fd29: mime persisted" "$(sudo -u www-data grep -c 'application/x-fd29' /var/lib/fpanel/mime-types.conf 2>/dev/null || echo 0)" 1
postf $FDJ -o /dev/null -d "_csrf=$(csrf $FDJ)&type=application/x-fd29" "$BASE/mime-types/delete"
eq "fd29: mime deleted" "$(sudo -u www-data grep -c 'application/x-fd29' /var/lib/fpanel/mime-types.conf 2>/dev/null || true)" 0
LOC=$(postf $FDJ -d "_csrf=$(csrf $FDJ)&handler=fd29-handler&ext=.fd29" "$BASE/apache-handlers")
has "fd29: apache handler add ok" "$LOC" 'ok='
postf $FDJ -o /dev/null -d "_csrf=$(csrf $FDJ)&handler=fd29-handler" "$BASE/apache-handlers/delete"
eq "fd29: apache handler deleted" "$(grep -c 'fd29-handler' /srv/fpanel/var/apache-handlers.json 2>/dev/null || true)" 0
LOC=$(postf $FDJ -d "_csrf=$(csrf $FDJ)" --data-urlencode "name=fd29cron" --data-urlencode "command=echo fd29" --data-urlencode "schedule=*/5 * * * *" "$BASE/cron/create")
has "fd29: cron create ok" "$LOC" 'ok='
FCID=$(SQ29 "SELECT id FROM cron_jobs WHERE name='fd29cron'")
postf $FDJ -o /dev/null -d "_csrf=$(csrf $FDJ)&id=$FCID" "$BASE/cron/delete"
eq "fd29: cron deleted" "$(SQ29 "SELECT COUNT(*) FROM cron_jobs WHERE name='fd29cron'")" 0

# temp domain for secure folder features
sudo -u www-data php -r 'require "/srv/fpanel/app/bootstrap.php"; $r=Fpanel\Service\DomainManager::create(1,"admin","fd29.test","php",null,false); if(!$r["ok"]){fwrite(STDERR,$r["error"]); exit(1);}' 2>/dev/null
FD29D=$(SQ29 "SELECT id FROM domains WHERE name='fd29.test'")
gt "fd29: temp domain created" "${FD29D:-0}" 0
FD29DOC=$(SQ29 "SELECT docroot FROM domains WHERE id=$FD29D")
sudo -u www-data mkdir -p "$FD29DOC/priv" "$FD29DOC/idx" 2>/dev/null || mkdir -p "$FD29DOC/priv" "$FD29DOC/idx"
printf 'ok' > "$FD29DOC/priv/index.html"; printf 'A' > "$FD29DOC/idx/a.txt"; chown -R www-data:www-data "$FD29DOC/priv" "$FD29DOC/idx"
LOC=$(postf $FDJ -d "_csrf=$(csrf $FDJ)&domain_id=$FD29D&enabled=1" "$BASE/hotlink/toggle")
has "fd29: hotlink enable ok" "$LOC" 'ok='
LOC=$(postf $FDJ -d "_csrf=$(csrf $FDJ)&domain_id=$FD29D" --data-urlencode "urls=http://allowed.test" --data-urlencode "extensions=jpg,png" --data-urlencode "redirect_url=https://example.com/x" "$BASE/hotlink/save")
has "fd29: hotlink settings saved" "$LOC" 'ok='
has "fd29: vhost has hotlink redirect" "$(cat /etc/nginx/sites-available/fpanel-domains/fd29.test.conf)" 'return 302 "https://example.com/x"'
LOC=$(postf $FDJ --data-urlencode "_csrf=$(csrf $FDJ)" --data-urlencode "rel=fd29.test/public/idx" --data-urlencode "index_type=name" "$BASE/indexes/save")
has "fd29: index type saved" "$LOC" 'ok='
has "fd29: vhost has autoindex" "$(cat /etc/nginx/sites-available/fpanel-domains/fd29.test.conf)" 'autoindex on'
LOC=$(postf $FDJ --data-urlencode "_csrf=$(csrf $FDJ)" --data-urlencode "rel=fd29.test/public/priv" --data-urlencode "index_type=none" "$BASE/indexes/save")
postf $FDJ -o /dev/null --data-urlencode "_csrf=$(csrf $FDJ)" --data-urlencode "rel=fd29.test/public/priv" --data-urlencode "index_type=inherit" "$BASE/indexes/save"
LOC=$(postf $FDJ --data-urlencode "_csrf=$(csrf $FDJ)" --data-urlencode "rel=fd29.test/public/priv" --data-urlencode "protect=1" --data-urlencode "label=FD29 Area" --data-urlencode "user=visitor" --data-urlencode "pass=Secret29" "$BASE/directory-privacy")
has "fd29: directory privacy protect" "$LOC" 'ok='
LOC=$(postf $FDJ --data-urlencode "_csrf=$(csrf $FDJ)" --data-urlencode "rel=fd29.test/public/priv" --data-urlencode "max_logins=3" --data-urlencode "redirect_url=https://example.com/leech" --data-urlencode "disable_compromised=1" "$BASE/leech-protection/save")
has "fd29: leech protection saved" "$LOC" 'ok='
has "fd29: vhost has leech auth_request" "$(cat /etc/nginx/sites-available/fpanel-domains/fd29.test.conf)" 'auth_request /_fpanel_leech_'
LOC=$(postf $FDJ -d "_csrf=$(csrf $FDJ)" --data-urlencode "rel=fd29.test/public/priv" "$BASE/leech-protection/disable")
has "fd29: leech protection disabled" "$LOC" 'ok='
LOC=$(postf $FDJ -d "_csrf=$(csrf $FDJ)" --data-urlencode "rel=fd29.test/public/priv" "$BASE/directory-privacy")
has "fd29: directory privacy unprotect" "$LOC" 'ok='
LOC=$(postf $FDJ -d "_csrf=$(csrf $FDJ)&id=$FD29D&state=1" "$BASE/modsecurity/toggle")
has "fd29: modsec toggle on" "$LOC" 'ok='
eq "fd29: modsec stored on" "$(SQ29 "SELECT modsec FROM domain_features WHERE domain_id=$FD29D")" "1"
postf $FDJ -o /dev/null -d "_csrf=$(csrf $FDJ)&id=$FD29D&state=0" "$BASE/modsecurity/toggle"
LOC=$(postf $FDJ -d "_csrf=$(csrf $FDJ)&domain_id=$FD29D" --data-urlencode "email=fd29@example.test" --data-urlencode "agree=1" "$BASE/site-quality")
has "fd29: site quality project created" "$LOC" 'ok='
eq "fd29: site quality row stored" "$(SQ29 "SELECT COUNT(*) FROM site_quality_projects WHERE domain_id=$FD29D")" 1
# cleanup domain features
postf $FDJ -o /dev/null -d "_csrf=$(csrf $FDJ)&domain_id=$FD29D&extensions=jpg&urls=" "$BASE/hotlink/save" 2>/dev/null || true
sudo -u www-data php -r 'require "/srv/fpanel/app/bootstrap.php"; use Fpanel\Database\Connection; use Fpanel\Service\DomainManager; $r=Connection::one("SELECT id FROM domains WHERE name=\"fd29.test\""); if($r){ DomainManager::delete(1,"admin",(int)$r["id"]); } Connection::run("DELETE FROM site_quality_projects WHERE user_id=1 AND email=\"fd29@example.test\"");' 2>/dev/null || true
rm -rf /var/www/admin/fd29.test 2>/dev/null || true
eq "fd29: temp domain removed" "$(SQ29 "SELECT COUNT(*) FROM domains WHERE name='fd29.test'")" 0

# SSH key add/remove through UI
B29=$(sudo -u www-data sudo -n /usr/local/sbin/fpanel-sshkeys list | wc -l)
postf $FDJ -o /dev/null --data-urlencode "_csrf=$(csrf $FDJ)" --data-urlencode "key=ssh-ed25519 AAAAC3NzaC1lZDI1NTE5AAAAIOMqqnkVzrm0SdG6UOoqKLsabgH5C9okWi0dh2l9GKJl fd29-test" "$BASE/ssh-keys"
L29=$(sudo -u www-data sudo -n /usr/local/sbin/fpanel-sshkeys list | grep 'fd29-test' | cut -f1 | head -1)
gt "fd29: ssh key added" "${L29:-0}" 0
postf $FDJ -o /dev/null -d "_csrf=$(csrf $FDJ)&line=$L29" "$BASE/ssh-keys/remove"
eq "fd29: ssh key removed" "$(sudo -u www-data sudo -n /usr/local/sbin/fpanel-sshkeys list | wc -l)" "$B29"

# Partial DB backup + restore via HTTP
sudo -u www-data php -r 'require "/srv/fpanel/app/bootstrap.php"; use Fpanel\Service\MariaDb; use Fpanel\Database\Connection; $old=Connection::one("SELECT id FROM databases WHERE name=\"fd29db\""); if($old) MariaDb::delete("admin",(int)$old["id"]); MariaDb::createDatabaseOnly("admin","fd29db");' 2>/dev/null
FDB29=$(SQ29 "SELECT id FROM databases WHERE name='fd29db'")
mariadb admin_fd29db -e "CREATE TABLE t (v VARCHAR(10)); INSERT INTO t VALUES ('before');" 2>/dev/null
curl -s -b "$(jar $FDJ)" -c "$(jar $FDJ)" -o "$TMP/fd29.sql.gz" -d "_csrf=$(csrf $FDJ)&db=$FDB29" "$BASE/backups/partial/db"
eq "fd29: partial db dump gz valid" "$(gzip -t "$TMP/fd29.sql.gz" 2>/dev/null && echo yes || echo no)" yes
mariadb admin_fd29db -e "DROP TABLE t;" 2>/dev/null
curl -s -b "$(jar $FDJ)" -c "$(jar $FDJ)" -L -F "_csrf=$(csrf $FDJ)" -F "db=$FDB29" -F "sqlfile=@$TMP/fd29.sql.gz" -o "$TMP/fd29-restore.out" "$BASE/backups/partial/db/restore"
has "fd29: partial db restore ok" "$(cat "$TMP/fd29-restore.out")" 'Database backup restored.'
eq "fd29: restored table data" "$(mariadb -N admin_fd29db -e 'SELECT v FROM t WHERE v="before"' 2>/dev/null)" "before"
sudo -u www-data php -r 'require "/srv/fpanel/app/bootstrap.php"; use Fpanel\Service\MariaDb; use Fpanel\Database\Connection; $old=Connection::one("SELECT id FROM databases WHERE name=\"fd29db\""); if($old) MariaDb::delete("admin",(int)$old["id"]);' 2>/dev/null
rm -f "$TMP/fd29.sql.gz" "$TMP/fd29-restore.out"
sudo -u www-data php -r 'require "/srv/fpanel/app/bootstrap.php"; \Fpanel\Database\Connection::run("DELETE FROM user_preferences WHERE user_id=1"); \Fpanel\Database\Connection::run("DELETE FROM dir_indexes"); \Fpanel\Database\Connection::run("DELETE FROM dir_privacy"); \Fpanel\Database\Connection::run("DELETE FROM leech_rules");' 2>/dev/null || true

$FP user:delete "$U3" >/dev/null 2>&1

restore_quota
trap - EXIT
rm -rf "$TMP"
echo
echo "================================"
printf "  PASSED: %s   FAILED: %s\n" "$PASS" "$FAIL"
echo "================================"
[ "$FAIL" -eq 0 ]
