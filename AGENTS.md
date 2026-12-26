# AGENTS.md — FPanel (VPS Leaseweb)

Panduan lanjut-kerja untuk agen berikutnya. Terakhir diperbarui: 2026-12-26.

## 1. Ringkas

FPanel = control panel hosting PHP tanpa framework, data di SQLite, aksi root lewat
helper `/usr/local/sbin/fpanel-*` + sudoers. Tampilan & alur meniru **cPanel Jupiter**
(branding teal `#0D9488`). Semua aset open source (Lucide, Open Sans, nginx, MariaDB,
PHP, pure-ftpd, NSD, GoAccess, ClamAV, Adminer, ttyd).

- VPS: 62.212.79.179 — 4 core, 5.9 GB RAM, Ubuntu 24.04
- Repo: https://github.com/flockman777/fpanel (branch `main`, semua sudah di-push)
- Panel: http://62.212.79.179:8090 — admin/admin (lemah, ganti sebelum produksi)
- Domain uji: wp.fpanel.my.id (WordPress 7.2, HTTPS, page cache ON)
- DNS: NSD otoritatif untuk zone fpanel.my.id (NS1 62.212.79.179, NS2 185.205.222.170 = VPS lama mati)

## 2. Lokasi penting

| Hal | Lokasi |
|---|---|
| Kode live | `/srv/fpanel` |
| Mirror di VPS | `/opt/fpanel-src` (rsync dari /srv/fpanel, tanpa var/.git) |
| SQLite kata | `/srv/fpanel/var/db/fpanel.sqlite` |
| Log nginx panel | `/srv/fpanel/var/log/nginx-*.log` |
| Kunci enkripsi | `/etc/fpanel/app-key` (jangan dihapus) |
| htpasswd Directory Privacy | `/etc/fpanel/htpasswd` (www-data) |
| Job WordPress | `/var/lib/fpanel/wp/*.json` (www-data) |
| Vhost domain | `/etc/nginx/sites-available/fpanel-domains/*.conf` |
| Include vhost | `/etc/nginx/conf.d/fpanel-domains.conf` |
| Cache FastCGI | `/etc/nginx/conf.d/fpanel-cache.conf`, `/var/cache/nginx/fpanel` |
| Zone DNS | `/etc/nsd/zones/*.zone` (db: dns_zones/dns_records) |
| Helper root | `/usr/local/sbin/fpanel-{app,backup,cron,dbadmin,offsite,php,ftp,dns,pg,cache,terminal,clamd,runtime}` |
| Runtime Manager | engine `mise` (`/usr/local/bin/mise`, MIT), data `/var/lib/fpanel/runtimes`, cache `/srv/fpanel/var/cache/runtime-manager-versions.json` |
| SSL manager | file upload/self-signed `var/ssl/{certs,keys,csr}` (keys 0700), LE tetap di `/etc/letsencrypt`; tabel `ssl_certificates`, `ssl_installs`, `ssl_keys`, `ssl_csrs`, `ssl_settings`; service `SslManager` |
| Billing | tabel `billing_requests` (request plan/invoice tersimpan, status `open`); service `Billing` |
| Repo helper & sudoers | `/Users/felix/fpanel/install/{helpers,sudoers}` (di repo GitHub) |

## 3. Alur kerja

1. Edit di repo lokal (`/Users/felix/fpanel`) atau clone GitHub.
2. Deploy: `rsync -az <file> root@62.212.79.179:/srv/fpanel/<path>` lalu
   `chown -R root:www-data /srv/fpanel/app /srv/fpanel/config /srv/fpanel/bin`
3. Mirror: `rsync -a --exclude var --exclude .git /srv/fpanel/ /opt/fpanel-src/`
4. Skema baru: tambah di `config/schema.sql` + case `db:migrate-*` di `bin/fpanel`,
   lalu `sudo -u www-data php /srv/fpanel/bin/fpanel db:migrate[-xxx]`.
5. Uji lewat HTTP (bukan cuma php -l), commit, push ke `main`.

Jangan pernah `rsync --delete` ke `/srv/fpanel/var` (data pengguna).
Jangan `git push --force`. Naikkan `app/public/assets/VERSION` tiap ubah CSS/JS.
Setelah menambah nama ikon Lucide baru: `node tools/build-icons.mjs` (butuh `npm install` sekali).

## 4. Karakteristik teknis yang sering bikin bug

- **CSRF token berputar tiap request** → ambil `_csrf` ulang dari halaman sebelum tiap POST.
- **Session panel bisa habis** → login ulang (`admin/admin`) kalau redirect ke /login.
- **Helper root**: PHP (www-data) memanggil `sudo -n /usr/local/sbin/fpanel-xxx`.
  Semua argumen harus divalidasi di helper; jangan percaya input dari PHP.
- **SSH MCP kadang flaky** (timeout/reset). `ssh -o ControlMaster=auto -o ControlPath=/tmp/fp-ssh.sock -fN root@62.212.79.179`
  lalu pakai `-S /tmp/fp-ssh.sock` untuk banyak perintah. Kalau rsync gagal, ulangi.
- **Vhost di-rebuild dari DB** oleh `Vhost::render()` + `DomainManager::rebuildFor()`.
  Perubahan fitur vhost: tambah di `Vhost.php`, lalu rebuild semua domain (contoh script
  pernah dipakai di /tmp/rb.php: loop `DomainManager::rebuildFor($username, $row)`).
- **Jangan menaruh `fastcgi_cache_path` di dalam server{}** — hanya di http{} (file conf.d).
- `Wp::own()` harus join `domains` (docroot, domain_name, domain_type).
- `Wp` job banner hanya tampil untuk `done` bila instalasi masih ada; `running`/`error` selalu tampil.

## 5. Fitur yang SUDAH jalan & teruji (2026-12-18)

- Shell: header putih, sidebar biru 8 item (Home, Services, Apps, Domains, File Manager,
  Database, Email, WP Manager — DomaiNesia Tools dihapus atas permintaan pemilik),
  Home 10 grup tile cPanel-style (ikon Lucide subset 134, Open Sans).
- Domains: create/delete, subdomain, alias, redirect, SSL Let's Encrypt, Domain Features
  (Force HTTPS, CSP, Hotlink, Block XML-RPC, Directory Indexes, Page Cache/FastCGI cache).
- Databases: MySQL create/delete DB+user, phpMyAdmin token, Remote MySQL (bind 0.0.0.0 + grant),
  PostgreSQL (optional start/stop, create/delete DB+role), Adminer di `/adminer/`.
- Files: File Manager lengkap (tree folder, toolbar, modal in-page, View/Edit/Download,
  permission grid 3x3, compress/extract, upload, search), Disk Usage, Directory Privacy
  (nginx auth_basic 401/200), FTP Accounts (pure-ftpd virtual user chroot).
- WordPress Manager: install background + progress bar polling `/wordpress/job`
  (persen 2→12→32→58→74→88→100), remove = hapus file+DB, login = auto-login one-time
  token (mu-plugin `app/wp-autologin.php`, cookie WordPress) buka tab baru.
  Quota: admin / tanpa package = unlimited.
- API Tokens + Dynamic DNS (`/api/dyndns?token=&host=&ip=` → update A record NSD).
- Metrics: Visitors/Errors/Raw Access (`/metrics`), Awstats=GoAccess (`/awstats`),
  Site Quality (`/site-quality`), Resource Usage (`/usage`).
- Security: 2FA, IP blocker (halaman security), Security Scanner ClamAV on-demand
  (`/security-scanner`), SSL manage di halaman Manage domain.
- Advanced: Cron, Track DNS (`/track-dns`), MIME Types (`/mime-types`), Error Pages
  (`/error-pages` → /404.html etc), Apache Handlers (info `/apache-handlers`),
  Terminal ttyd on-demand (`/terminal`, token di path `/terminal/<32hex>/`).
- Exclusive: Let's Encrypt (di domain), Git Deploy (`/git-deploy`), Panel Cleaner
  (`/panel-cleaner`), Cache Services Redis/Valkey/Memcached (`/cache`),
  Speed Booster/Nginx Cache/WP Accelerator (toggle Page Cache di Manage domain).
- Preferences (`/preferences`): Change Language (en/id), Contact Information.
- Backup + Backup Wizard (`/backup-wizard`, pakai Backup::create), Offsite (S3) — belum dicek ulang.
- Runtime Manager (`/runtime-manager`), FPanel Apps (`/fpanel-apps`).
- Status pages jujur (belum diimplementasikan, hanya penjelasan): `/modsecurity`
  (perlu nginx custom/Coraza), `/mongodb` (FerretDB belum diinstal), `/webdisk` (WebDAV belum).
- Update WordPress manual di `/wordpress/{id}/manage` (core/plugin/theme) — ada test lama.

## 6. Yang BELUM selesai / ide lanjutan

Sudah diselesaikan 2026-12-18:
- **FTPS**: pure-ftpd TLS aktif (ufw 21/tcp + 35000:35100/tcp dibuka; diuji dari luar: LIST/PUT/GET OK)
- **FTPS**: pure-ftpd TLS aktif (`/etc/pure-ftpd/conf/TLS` = 2, explicit TLS port 21, sertifikat
  self-signed baru SAN IP/hostname), `PassivePortRange` dipindah ke 35000–35100 agar tidak
  bertabrakan dengan port app 30000–30999. Diuji FTP_TLS login/list dari halaman FTP Accounts.
- **Setup App lain**: helper `fpanel-app` + `AppRuntime` + form `/apps` mendukung
  node/python/bun/deno/ruby/go/rust (runtime dicek terpasang; Ruby sudah diuji end-to-end).
  Bun/Deno/Go/Rust belum diinstal di server — tinggal pasang binernya.
- **Runtime Manager**: tombol Setup App per runtime terpasang; Catalog tidak ada link `#` lagi.
- **Panel apps**: katalog 14 entri (WordPress, Adminer, phpMyAdmin, static, Node/Python/Ruby/
  Bun/Deno/Go/Rust, Git Deploy, SSL, PostgreSQL+Adminer).
- **Tema**: security, usage, cron, backups, wordpress-manage, apps, section sudah pakai
  `fp-fm-top`/`fp-fm-crumbs`/`fp-fm-pane`; nama ikon Lucide yang dihapus sudah dibetulkan.
- **Test suite**: `SKIP_SECTIONS="16" bash tests/run.sh` → 626 PASS / 0 FAIL (seksi 16 backup
  dilewati karena menulis arsip besar). Test disesuaikan agar tidak bergantung data produksi.
- **Keamanan**: password admin sudah kuat (tersimpan di `/root/.fpanel-admin-pw`), fail2ban
  aktif dengan jail sshd (maxretry 5, bantime 1h); `PasswordAuthentication yes` tetap.
- **Bug nginx**: `map $http_upgrade $fp_connection_upgrade` ditambahkan di
  `/etc/nginx/conf.d/fpanel-domains.conf` (installer juga); tanpa ini vhost app gagal `nginx -t`.
  `fastcgi_cache_key` ditambahkan di fpanel-cache.conf. `python3-gunicorn` dan `qrencode`
  dipasang di server.
- **WordPress**: `/wordpress/forget` kini hanya hapus dari daftar (Wp::forget); tombol Remove
  di UI memakai `/wordpress/uninstall` (hapus file+DB). Form domain punya pilihan PHP/Static.

Masih tersisa (per 2026-12-19, setelah batch lanjutan):
- **Email** (ditunda pemilik): akun/forwarder — butuh port 25 + rDNS.
- **Bun/Deno/Go/Rust** sudah terpasang (bun 1.5.0, deno 2.9.9, go 1.22.2, rustc 1.75);
  Setup App untuk keempatnya belum diuji end-to-end (baru Ruby yang diuji).
- **FerretDB v1.24** (SQLite backend) jalan di 127.0.0.1:27017 sebagai
  `fpanel-ferretdb.service`; belum ada pembuatan database per user (tanpa auth).
- **ModSecurity** aktif per domain (libnginx-mod-http-modsecurity + OWASP CRS,
  SecRuleEngine On di /etc/modsecurity/fpanel-modsec.conf). Toggle di Domain Features.
- **Web Disk (WebDAV)** port 2078, on-demand lewat `/webdisk`; password per akun
  di /etc/fpanel/webdisk.htpasswd. Ingat: ufw 2078 dibuka saat enable.
- **Upload WordPress / plugin besar**: batas 1MB untuk Wp::readText dipakai untuk view.
- **Test seksi 16 (backup)**: dijalankan terpisah saat disk aman.
- **Tema**: beberapa halaman (email, account, software) mungkin masih gaya lama.
- **Belum ada rewrite Rust** — diskusi sebelumnya: lakukan setelah fitur selesai.

## 7. Perintah berguna

```bash
# login cookies untuk tes curl
curl -s -c /tmp/j http://127.0.0.1:8090/login | grep -o 'name="_csrf" value="[^"]*"'
curl -s -b /tmp/j -c /tmp/j --data-urlencode '_csrf=...' --data-urlencode 'username=admin' \
     --data-urlencode 'password=admin' http://127.0.0.1:8090/login

# rebuild semua vhost domain
sudo -u www-data php -r 'require "/srv/fpanel/app/bootstrap.php";
use Fpanel\Database\Connection; use Fpanel\Service\DomainManager;
foreach (Connection::all("SELECT d.*, u.username FROM domains d JOIN users u ON u.id=d.user_id") as $d)
  DomainManager::rebuildFor((string)$d["username"], $d);'

# status layanan
systemctl is-active nginx mariadb redis-server nsd pure-ftpd fail2ban 2>&1
```

## 8. Aturan untuk agen

1. Jangan hapus data pengguna (`/var/www`, `/srv/fpanel/var`, database).
2. Tiap perubahan: php -l, tes HTTP nyata di VPS, lalu commit + push.
3. Menyentuh nginx: selalu `nginx -t` sebelum reload; rollback bila gagal.
4. Jangan menambah dependensi proprietary; kalau terpaksa, catat di sini.
5. Perbarui file ini setelah menambah fitur besar.

## 9. Update 2026-12-20

- **App Runtime (`/apps`)**: pemilih runtime seperti cPanel (Node.js, Python, Bun, Deno, Ruby, Go, Rust). Klik satu runtime → form setup terisi otomatis. Checkbox "Create starter app if missing" memanggil `AppRuntime::scaffold()` yang menulis starter minimal untuk tiap runtime (Node http, Python WSGI/gunicorn, Bun.serve, Deno.serve, Ruby WEBrick, Go net/http, Rust TcpListener+Cargo.toml), start systemd, dan vhost nginx diarahkan ke port app. `POST /apps/create` menerima `scaffold=1`; `AppRuntime::create(..., bool $scaffold=false)`.
- **Domain uji live** (semua aktif, HTTP 200): `nodejs.`, `python.`, `bun.`, `deno.`, `ruby.`, `go.`, `rust.`, `wp.` di `fpanel.my.id`; masing-masing app systemd `fpanel-app-<name>` port 30000–30006; WordPress 7.2 di `wp.fpanel.my.id` (title "FPanel Demo").
- **Terminal**: ttyd di-iframe di `/terminal` (1 halaman, tanpa tab baru). Tombol Reconnect (`POST /terminal/reload`) dan Stop. WebSocket `wss://panel.fpanel.my.id/terminal/<token>/ws` terbukti echo (`0echo ...`).
- **HTTPS panel**: `panel.fpanel.my.id` → sertifikat Let's Encrypt (`/etc/letsencrypt/live/panel.fpanel.my.id`), vhost `/etc/nginx/sites-available/fpanel-panel.conf` (80 redirect + 443 ssl http2, isi mirror vhost 8090), `config/local.php` berisi `app.base_url=https://panel.fpanel.my.id` dan `letsencrypt.email=admin@fpanel.my.id`. Port 8090 tetap jalan.
- **Dark mode**: `cpanel.css` sekarang punya override gelap lengkap; class util `fp-tb`, `fp-dim`, `fp-code-block`, `fp-frame`, `fp-bad`.
- **Account email**: `/account` punya kartu Account Email (`POST /account/email`, validasi + cek unik). Email admin sekarang `admin@fpanel.my.id`.

## 10. Update 2026-12-26 — Domains (List Domains)

- **Halaman `/domains` dirombak** menjadi gaya cPanel "Domains / List Domains" (`app/views/domains.php`, `.fp-dom-*` di `app/public/assets/css/cpanel.css`):
  - Breadcrumb Home › Domains, heading `Domains` + subtitle `List Domains`, intro + link `/documentation`.
  - Pencarian server-side `?q=` (cocok nama domain, docroot, path & target redirect) + pagination `?page=` 20 baris/halaman.
  - Toolbar: checkbox select-all, dropdown `Enable/Disable Force HTTPS Redirect`, tombol `Go`, teks `Displaying X through Y out of Z items`.
  - Tabel 6 kolom: checkbox, Domain, Document Root, Redirects To (dari `domain_redirects`), Force HTTPS Redirect (pill On/Off; On+no cert = pill warning `is-warn`), Actions (Manage + Visit).
  - Tombol `Create A New Domain` membuka modal in-page `#create-domain-modal` (fallback no-JS `GET /domains?create=1`); error create membuka ulang modal dgn nilai lama.
- **Route baru `POST /domains/bulk`** (`app/public/index.php`):
  - CSRF + cek kepemilikan domain; action `force_https_on` / `force_https_off`; pakai `DomainManager::features()` + `saveFeatures()` (flag lain dipertahankan, vhost diredeploy per domain); audit `domain.force_https`.
  - Redirect balik mempertahankan `q`/`page`; pesan `ok`/`err`. Jika force HTTPS di-On-kan tapi `LetsEncrypt::hasCert()` false, pesan memperingatkan agar issue SSL dari Manage (Vhost hanya redirect jika cert ada).
- `$domainView` sekarang select `COALESCE(f.force_https,1)` + join `domain_features`, kirim `total`, `from`, `to`, `pageNo`, `pages`, `q`, `createOpen`, `oldName`, `oldType`.
- Teruji live HTTPS: search (`?q=node` → 1 item), no-match, bulk off/on untuk `coba.ai.id` (DB `force_https` 1→0→1, flag lain tetap, `nginx -t` OK), create invalid → modal reopen + error, nilai `PHP (default)`/`Static (HTML/CSS only)`/`Node.js / Python App` tetap ada.
- Catatan: `domains-20261226-033117.tar` backup 4 file lama ada di `/root/fpanel-backups/`; file di `/opt/fpanel-src` sudah disinkronkan.

## 11. Update 2026-12-26 — Manage Domain

- **Halaman `/domains/manage?id=...` dirombak** mengikuti cPanel "Manage the Domain" (`app/views/domain-manage.php`, `.fp-dm-*` di `app/public/assets/css/cpanel.css`):
  - Header: `Domains`, breadcrumb `List Domains / Manage the Domain`, intro + link `/documentation`, judul `Manage the “<domain>” Domain`.
  - Grid 2 kolom: kiri kartu **UPDATE THE DOMAIN** (New Document Root input dengan prefix home `/`, Full path preview, Domain Name + tombol **Rename** modal in-page, tombol Update, link Return To Domains) dan kartu **REMOVE THE DOMAIN** (warning + tombol merah Remove Domain ke `POST /domains/delete`; hapus vhost + docroot + file).
  - Kanan: **DOMAIN INFORMATION** (Domain, Redirects To = `https://` jika cert aktif & force_https on selain itu `http://` + catatan jika force_https on tanpa cert, Document Root link ke `/files?path=<rel>`, toggle Show/Hide Additional Details via JS berisi Type/PHP, Status, SSL, Subdomain Of, jumlah Aliases/Redirects, Created) dan kartu **Additional Resources** (anchor `#ssl`, `#redirects`, `#aliases`, link `/subdomains`, `/apps`, `/multiphp`).
  - Panel SSL / HTTPS, Aliases, Redirects, Domain Features tetap ada di bawah (anchor `#ssl`, `#aliases`, `#redirects`, `#features`) dengan aksi/form yang sama.
- **Route baru `POST /domains/docroot`**: CSRF + cek kepemilikan; input relatif terhadap home `/var/www/<user>` (atau absolut di dalam home); validasi charset/segmen, tolak symlink dan file, mkdir 0755, pastikan realpath di dalam home; update `domains.docroot`, rebuild vhost (`DomainManager::rebuildFor`), rollback DB + vhost bila rebuild gagal; audit `domain.docroot`. File di folder lama tidak dihapus.
- **Route baru `POST /domains/rename`**: CSRF + validasi format & duplikat (`domains.name`, `domain_aliases.name`), tolak bila ada `runtime_apps` terpasang; bila docroot masih default `/var/www/<user>/<old>/public` folder di-rename dan docroot di-update; update `parent_domain` subdomain; hapus vhost lama (`Vhost::remove`), revoke cert lama bila ada (`LetsEncrypt::revoke`), reset `ssl_status`; deploy vhost baru; rollback best-effort bila gagal; audit `domain.rename`.
- Teruji live HTTPS pada domain sementara `mgrtest1.test`/`mgrtest3.test` (lalu dihapus, DB/vhost/docroot bersih): update docroot ke `mgrtest1.test/web` (`nginx -t` OK, vhost root berubah), tolak `../../etc`, rename custom docroot `mgrtest1.test → mgrtest2.test`, rename default docroot `mgrtest3.test → mgrtest4.test` (folder pindah, vhost baru, HTTP 200), validasi invalid/taken, warning force_https tanpa cert di `coba.ai.id`, delete domain sementara OK.
- Backup 4 file lama: `/root/fpanel-backups/domain-manage-*.tar`. `/opt/fpanel-src` disinkronkan.

## 12. Update 2026-12-26 — File Manager (cPanel Jupiter style)

- **Halaman `/files` dirombak total** mengikuti cPanel File Manager (`app/views/files.php`, namespace CSS baru `.fmgr-*` di `app/public/assets/css/cpanel.css`; CSS lama `.fp-fm-*` tidak disentuh untuk halaman lain).
  - Header gelap: logo FPanel + `FPanel File Manager`; kanan: form GET `/files/search` (`Search` + select `All Your Files`/`Current Folder` + `for` + input + `Go` + `Settings`).
  - Toolbar datar: `File`, `Folder`, `Copy`, `Move`, `Upload`, `Download`, `Delete`, `Restore`, `Rename`, `Edit`, `HTML Editor`, `Permissions`, `View`, `Extract`, `Compress` (ikon Lucide, disabled sesuai konteks; di Trash `Delete` = `Delete Permanently`).
  - Kiri: tombol Home, input path + `Go`, `Collapse All`, tree folder (expand/collapse, level 3, auto-buka path aktif). Kanan: action bar `Home`, `Up One Level`, `Back`, `Forward`, `Reload`, `Select All`, `Unselect All`, `View Trash`, `Empty Trash`.
  - Tabel `Name`, `Size`, `Last Modified`, `Type`, `Permissions` (header biru, ikon folder/file/mail/public_ftp/public_html, ukuran real recursive `N bytes`/`4 KB`, format tanggal `Today, g:i A` / `M j, Y, g:i A`, izin 4 digit `0755`). Baris dipilih dengan klik (tanpa kolom checkbox/titik); double-click buka folder/file; `/files/view` + `/files/download` tetap jalan.
  - Modal in-page `#fm-modal` untuk semua aksi (tanpa confirm/alert browser); Settings modal (`localStorage fpanel.fm.settings`: showHidden, confirmDelete).
  - Back/Forward memakai trail URL kanonik di sessionStorage (`fpanel.fm.trail`, `fpanel.fm.idx`, `fpanel.fm.pending`) dan `history.replaceState`.
- **`app/src/Service/FileManager.php`**:
  - `listing()` kini menyertakan `hidden` (dotfile) + ukuran folder recursive (`dirSize()`, cap 30.000 node, tanpa ikut symlink).
  - `search($user,$q,$scope,$rel)`: scope `all` rekursif (lewati symlink, hidden folder & node_modules, depth 10, cap 20.000 node/200 hasil), scope `current` hanya anak langsung; dipakai `GET /files/search`.
  - Trash nyata di `/srv/fpanel/var/trash/<user>/<id>/` (`item` + `meta.json`, di luar home): `trashDelete`, `trashList`, `trashCount`, `trashRestore` (kembali ke folder asal; jika bentrok jadi `nama (restored).ext`), `trashPurge`, `emptyTrash`. `FM::delete()` tetap hapus permanen (dipakai test/cleanup).
  - `zip()` mendukung file tunggal (arsip `namafile.zip` berisi file itu saja); `unzip()` menolak nama tujuan tidak valid (tidak lagi bisa jadi `null`), strip prefix folder tunggal hanya jika arsip punya nested path.
- **Route (`app/public/index.php`)**: `GET /files?view=trash`, `GET /files/search`; `POST /files/delete` → `trashDelete` (pesan "item(s) moved to Trash"), `POST /files/trash/restore`, `POST /files/trash/delete`, `POST /files/trash/empty` (semua via `$fileAction`: CSRF 419 + `Audit::log`). `$fileView` membaca `path` dari query atau POST dan mengirim `mode`, `trashItems`, `trashCount`, `search`, `query`, `scope`, `searchPath`. `VERSION` aset dinaikkan.
- **Test**: section 10 `tests/run.sh` ditambah uji HTTP Trash (delete→Trash, restore, hapus permanen, empty, CSRF, id traversal) + search (all/current/kosong/redirect); RESID dipersempit ke nama sisa test section 10 (home produksi bisa berisi `.cache`, `.cargo`, `fp-webdav-dir`). Hasil section 10: 79/79 PASS. Uji browser headless (CDP) 78/78 PASS (selection, toolbar state, modal, create/edit/html/copy/move/rename/chmod/compress/extract/delete/restore/purge/empty, settings hidden, search, trail Back/Forward, tree, upload).
- **Verifikasi visual**: desktop light/dark + mobile 390px dicek; tabel di layar sempit kini `min-width: 640px` + scroll horizontal agar kolom Name tidak kolaps.
- Backup file lama di `/root/fpanel-backups/20261226-*`; `/opt/fpanel-src` sudah disinkronkan.

## 13. Update 2026-12-26 — File Manager: checkbox selection, context menu, PHP edit

- **Seleksi baris**: klik biasa kini memilih satu baris saja (melepas pilihan lain). Ctrl/Cmd+klik toggle baris, Shift+klik memilih range dari baris jangkar. Sebelumnya handler toggle-additive sehingga klik beberapa baris menumpuk pilihan (terlihat seperti "select all").
- **Kolom checkbox cPanel**: setiap baris punya `<input type="checkbox" class="fm-row fmgr-check" name="names[]|ids[]">` di `td.col-check`; header punya checkbox `data-fm-check-all` dengan state indeterminate saat sebagian terpilih. Klik checkbox hanya mengubah baris itu (pilihan lain dipertahankan); `Select All` / `Unselect All` menyinkronkan header. Tombol toolbar tetap membaca selection yang sama.
- **Menu klik kanan in-page** (`#fm-ctx`, `.fmgr-ctx`): klik kanan baris membuka menu konteks — `Open`/`Open Folder`, `Download`, `View`, `Edit`, `HTML Editor` (hanya file HTML), `Copy`, `Move`, `Rename`, `Permissions`, `Compress`, `Extract` (hanya `.zip`), `Delete`; di Trash: `Restore` + `Delete Permanently`. Baris yang belum terpilih otomatis di-select dulu; menu ditutup dengan Esc, klik di luar, scroll, atau resize; aksi memakai modal & handler toolbar yang sama (`doAction`).
- **Edit PHP diaktifkan lagi**: `BLOCKED_EXT`/`blockedExt` dihapus dari `FileManager`; `readText`, `writeText`, `newFile`, upload, `?edit=`, `/files/view`, tombol `Edit` dan `HTML Editor` (HTML/CSS/JS) menerima `.php`/`.phtml`/`.phps`. `writeText` mempertahankan mode file yang sudah ada; batas baca edit tetap 1 MB. `.htaccess`/`.user.ini`/`.ssh` tetap reserved.
- **Test**: section 10 `tests/run.sh` **84 PASS** (tambah uji save `.php`, `/files/view` source `.php`, markup `fmgr-checkall`, `fmgr-check`, `#fm-ctx`). CDP `cdp-fm-flow.mjs` **78 PASS**; CDP baru `cdp-fm-select.mjs` **36 PASS** (single/ctrl/shift select, checkbox per baris + header indeterminate, Select All, context menu + posisi viewport + Esc/klik luar, Edit/Rename/Edit PHP, trash Restore via context menu).
- **Deploy**: file di-backup ke `/root/fpanel-backups/<TS>`; `/srv/fpanel` dan `/opt/fpanel-src` sinkron; `VERSION` dinaikkan; test residue dibersihkan (home admin tanpa `zz_*`, Trash kosong).

## 14. Update 2026-12-26 — Editor File Manager jadi overlay (Edit / HTML Editor langsung kelihatan)

- **Penyebab "gabisa diedit"**: tombol `Edit` / `HTML Editor` sebenarnya membuka editor, tetapi `<section class="fp-fm-editor">` dirender di bawah card File Manager (di luar viewport; di layar 1280×720 posisi top ±713px) sehingga tidak terlihat dan dikira tidak terjadi apa-apa. `.php`/`.html` sudah `data-editable="1"` dan tombol aktif.
- **Perbaikan**: editor kini dibungkus `.fp-fm-editor-overlay` (`position: fixed; inset: 0; z-index: 80`) dengan box `max-width: 1040px; max-height: calc(100vh - 36px)`, textarea `height: calc(100vh - 194px); min-height: 180px`, header menampilkan path file (`/folder/namafile`), tombol `Save`, `Close`, ukuran file, hint `Ctrl/⌘ + S to save`. Klik `Edit` (PHP) maupun `HTML Editor` (HTML/CSS/JS) sekarang langsung menampilkan overlay di tengah layar; `Ctrl/⌘+S` menyimpan; `autofocus` di textarea.
- Dark mode overlay: `.dark .fp-fm-editor-overlay`, border, tombol close, hint, path.
- **Test**: section 10 `tests/run.sh` **85 PASS** (+1: markup `fp-fm-editor-overlay` pada `?edit=testedit.php`). CDP `cdp-fm-flow.mjs` **78 PASS** (Edit di `hello.txt`, HTML Editor di `index.html`, save), cek live 1280×720: overlay `index.html` berada di rect top 51.5–bottom 668.5 (di dalam viewport 720), Edit PHP `index.php` overlay terbuka (`hasEditor: true`, nama `index.php`). Screenshot `/tmp/fm-debug-html.png`.
- Deploy ulang `app/views/files.php`, `app/public/assets/css/cpanel.css`, `app/public/assets/VERSION` (backup `/root/fpanel-backups/<TS>`) dan `tests/run.sh`; `/srv/fpanel` + `/opt/fpanel-src` sinkron; test residue dibersihkan.

## 15. Update 2026-12-26 — File Manager: editor code ala cPanel (CodeMirror 5, full-page)

- **Halaman `?edit=` kini editor full-page ala cPanel Jupiter** (menggantikan modal overlay): `#fm-editor.fp-fm-editor-overlay` fixed `inset:0`, `z-index:200`, `width:100vw; height:100dvh`, `body.fp-fm-editing { overflow:hidden }`; menutupi shell panel seperti cPanel editit.html.
  - **Top bar gelap** `#2f353c` (54px): `Editing:` + input path readonly (`/folder/file.php`), `Encoding:` select (utf-8 / iso-8859-1 / windows-1252, dikirim sebagai hidden `encoding`), tombol `Re-open` (reload dari disk; `fpConfirm` bila ada perubahan belum disimpan), kanan: `Use legacy editor` (toggle CodeMirror ↔ textarea polos, label jadi `Use syntax editor`, `aria-pressed`), `Save Changes` biru `#2f8bd0`, `Close` (link kembali ke `/files?path=...`).
  - **Toolbar putih** (46px): kiri `Keyboard shortcuts` (dialog in-page 7 shortcut); kanan: Search (bar find dengan counter `1/2`, prev/next, Enter/Shift+Enter, Esc), Go to line (`fpConfirm` input angka), Undo, Redo (inline SVG), Word wrap toggle (default ON, tombol `.is-on`), font-size select 11–20px (default 13px), syntax mode select: PHP / HTML / CSS / JavaScript / SQL / XML / Plain Text (auto dari ekstensi file).
- **CodeMirror 5.65.16 (MIT)** di-vendor lokal di `app/public/assets/vendor/codemirror/` (core JS+CSS, mode xml/javascript/css/htmlmixed/clike/php/sql, addon matchbrackets/closebrackets, LICENSE) — tanpa CDN. CSS dimuat via `$editorAssets` di `layout/head.php`; script hanya saat `?edit=`; logika editor di `app/public/assets/js/file-editor.js` (cache-bust `?v=VERSION`).
- Fitur editor: line numbers, syntax highlighting (PHP/HTML/CSS/JS/SQL/XML), auto-close bracket, match bracket, Tab = 4 spasi, `Ctrl/⌘+S` simpan, `Ctrl/⌘+F` find, `Ctrl/⌘+G` go to line, Esc tutup find/shortcuts; fallback otomatis ke textarea polos bila CodeMirror gagal load. Mode legacy menyinkronkan isi textarea↔CodeMirror; listener submit CodeMirror diatasi dengan capture listener `externalValue` sehingga submit dari legacy (atau yang menulis `textarea.value` langsung) tetap mengirim isi yang benar.
- **`FileManager::writeText()`**: menormalkan line ending kiriman browser (textarea POST = CRLF) agar file LF tetap LF dan file CRLF tetap CRLF; file baru default LF; mode file lama dipertahankan; owner www-data.
- **Test**: section 10 `tests/run.sh` **91 PASS** (+5 uji editor/aset: script CodeMirror dimuat, top bar actions, legacy+shortcuts, `/assets/vendor/codemirror/codemirror.min.js` 200, `/assets/js/file-editor.js` 200; +1 uji normalisasi CRLF->LF). CDP `cdp-fm-flow.mjs` **78 PASS**. CDP editor: load CodeMirror + line numbers + syntax spans + find 1/2→2/2 + wrap toggle + mode switch + legacy tampil + shortcuts dialog + go-to-line baris 3 + font 16px + 0 console error; save via tombol `Save Changes`, `Ctrl+S`, HTML save, dan save dari legacy textarea semuanya menulis isi file yang benar. Highlight HTML diverifikasi di DOM (`cm-tag`, `cm-attribute`, `cm-string`).
- **Visual**: `/tmp/fm-cpanel-editor-php.png` (top bar gelap, toolbar putih, gutter nomor baris, highlight PHP) dibandingkan dengan screenshot referensi cPanel. File contoh `bun.fpanel.my.id/public/index.php`/`index.html` milik user tidak diubah.
- **Deploy**: backup `/root/fpanel-backups/<TS>` (files.php, head.php, cpanel.css, VERSION); `/srv/fpanel` + `/opt/fpanel-src` sinkron termasuk `vendor/codemirror` + `file-editor.js`; `VERSION` dinaikkan; test residue dibersihkan (home admin bersih, Trash 0).

## 16. Update 2026-12-26 — File Manager: Edit / View / HTML Editor buka tab baru (seperti cPanel)

- **Edit, HTML Editor, dan View sekarang membuka tab browser baru**; tab File Manager asli tetap di daftar file (tidak berpindah halaman).
  - Toolbar: `kind === 'edit' || kind === 'html'` → `window.open('/files?path=...&edit=...', '_blank')`; `View` sudah `window.open('/files/view?...', '_blank')`.
  - Context menu klik kanan: `Edit`, `HTML Editor`, `View` → tab baru; `Open` pada file editable → tab baru (`a.target === '_blank'` → `window.open`); `Open Folder` tetap navigasi tab yang sama.
  - Double-click: file editable/HTML → tab baru editor; folder → navigasi tab yang sama; file non-editable → download.
  - Anchor nama file untuk file editable/HTML (`a.fmgr-name`) diberi `target="_blank" rel="noopener"` sehingga Enter/Ctrl+klik juga membuka tab baru; anchor folder tetap tanpa target.
- Ditambahkan 1 uji HTTP section 10: markup `target="_blank" rel="noopener"` pada link file editable.
- **Verifikasi**: section 10 `tests/run.sh` **92 PASS**. CDP baru `/tmp/cdp-newtab-test.mjs` (klik mouse nyata via `Input.dispatchMouseEvent` agar user-activation/popup-blocker realistis): **16 PASS** — toolbar Edit, toolbar View, toolbar HTML Editor (htmlmixed), context menu Edit, context menu Open file editable, double-click file editable semuanya membuka target page baru berisi editor/viewer yang benar; tab asli tetap `/files`; double-click folder tetap same-tab; link folder tanpa target. Editor save via CodeMirror/`Ctrl+S`/legacy tetap OK (diuji terpisah).
- Deploy `app/views/files.php`, `VERSION`, `tests/run.sh`; backup `/root/fpanel-backups/<TS>`; `/srv/fpanel` + `/opt/fpanel-src` sinkron; residue test (`zz_nt_*`) dibersihkan.

## 17. Update 2026-12-26 — File Manager standalone di tab baru (ala cPanel)

- **`/files` kini halaman standalone penuh** (tidak lagi dibungkus sidebar/topbar FPanel): `files.php` hanya `require layout/head.php` + `<main class="fmgr-standalone">`; `$bodyClass='fp-files-page'`; CSS: `.fmgr` full width `border:0; border-radius:0; min-height:100vh; display:flex; flex-direction:column`, `.fmgr-body` flex, `.fmgr-tree max-height: calc(100vh - 240px)`. Logo FPanel di header gelap menuju `/dashboard` (kembali ke panel).
- **Semua pintu masuk File Manager dari panel membuka tab baru** (`target="_blank" rel="noopener"`): link sidebar `nav.php`, tile File Manager di dashboard, tombol/breadcrumb File Manager di Directory Privacy, FTP Accounts, Disk Usage (+ link folder per baris), link docroot di Domain Manage, link di Apps, breadcrumb Backup Wizard & Web Disk, kartu Documentation. Di dalam tab File Manager sendiri, navigasi folder/Home/Trash/Search tetap tab yang sama; Edit / HTML Editor / View / double-click file tetap membuka tab baru terpisah (section 16).
- **Test**: section 10 `tests/run.sh` **95 PASS** (+3: halaman `/files` punya `main.fmgr-standalone`, tidak ada `#fp-nav`, tile File Manager dashboard `target="_blank"`). CDP `/tmp/cdp-standalone-fm.mjs` **11 PASS**: link sidebar & tile dashboard membuka tab baru, tab baru `/files` standalone tanpa sidebar/topbar, `headRect.left=0` dan lebar = viewport, 0 console error, mobile 390px tanpa overflow halaman, tab asli tetap di `/dashboard`, halaman panel lain tetap punya sidebar, tombol File Manager di Directory Privacy `target="_blank" rel="noopener"`.
- **Visual**: `/tmp/fm-standalone-desktop.png` (header gelap + toolbar + tree + tabel full width, tanpa chrome FPanel) dan `/tmp/fm-standalone-mobile.png` (390px; toolbar membungkus, tabel scroll di dalam wrapper).
- **Deploy**: backup `/root/fpanel-backups/<TS>`; 14 file (views + cpanel.css + VERSION + tests/run.sh) tersinkron ke `/srv/fpanel` dan `/opt/fpanel-src`; `VERSION` dinaikkan; `php -l` semua view OK; residue test bersih (home admin bersih, Trash 0).

## 18. Update 2026-12-26 — Runtime Manager sungguhan (mise) + Programming Language

- **Runtime Manager kini benar-benar install/remove runtime** (bukan UI dummy):
  - Engine **mise 2026.12.18** (MIT, satu binary) di `/usr/local/bin/mise`. Runtime yang dikelola tinggal di `/var/lib/fpanel/runtimes/` (`data`, `cache`, `state`, `config/config.toml`, `home`), terpisah dari runtime distro. Tidak ada dependensi proprietary.
  - Helper root `/usr/local/sbin/fpanel-runtime` + `/etc/sudoers.d/fpanel-runtime` (subcommand: `ping|version|list|versions|versions-all|install|remove|uninstall-all|verify`). Argumen runtime/version divalidasi ketat di helper (`node python go ruby rust bun deno`, versi `^[0-9]+(\.[0-9]+){1,2}$`); env mise dipatok ke direktori terkelola. `install` = `mise use -g rt@ver` + `reshim` + `chmod -R a+rX`; `remove` = `unuse -g` atau `uninstall` + aktifkan versi tersisa tertinggi; `uninstall-all` menghapus isi direktori runtimes saja (file proyek tidak disentuh); `verify` menjalankan shim `data/shims/*` untuk tiap runtime. Helper & sudoers juga disimpan di `install/helpers/` dan `install/sudoers/` (dibaca loop install.sh); `install.sh` mengunduh mise ke `/usr/local/bin/mise` bila belum ada dan membuat `/var/lib/fpanel/runtimes`.
  - Service baru **`app/src/Service/RuntimeManager.php`**: metadata 7 runtime (judul, deskripsi, fitur, label versi, ikon), daftar versi stabil upstream via `mise ls-remote` di-cache 6 jam di `/srv/fpanel/var/cache/runtime-manager-versions.json` (semua versi disimpan, UI menampilkan 20 terbaru per runtime; `?refresh=1` memuat ulang; bila upstream gagal pakai cache lama + peringatan), deteksi managed via `mise ls --json`, deteksi sistem via `Runtimes::detect()`, `install/remove/updateToLatest/uninstallAll/verify`, snippet shell & Quick Start per runtime.
  - Route (`app/public/index.php`, wajib admin untuk semua POST, CSRF 419, audit `runtime.*`): `GET /runtime-manager` (overview), `GET /runtime-manager/{nodejs|bun|deno|python|ruby|go|rust}` (detail; slug tak dikenal → redirect error), `POST /runtime-manager/install` (`runtime`, `version`, `back`), `POST /runtime-manager/remove`, `POST /runtime-manager/update`, `POST /runtime-manager/uninstall`; `GET /runtime-manager?verify=1` untuk verifikasi shim. Non-admin bisa melihat halaman read-only (tombol disabled + banner info).
  - View baru `app/views/runtime-manager.php` + `app/views/runtime-detail.php` (namespace CSS `.rtm-*` di `cpanel.css`, dark mode + responsive; JS `app/public/assets/js/runtime-manager.js` untuk tab Bash/Zsh/Verify, Quick Start, copy-to-clipboard, sinkron `?tab=`/`?verify=1`).
  - Overview: hero, status bar hijau “Runtime Manager is active” + badge `mise v…` + jumlah managed + Refresh; tabel **Install Runtime / Tool** (RUNTIME / VERSION / ACTION, select 20 versi stabil terbaru dengan label `(latest release)` / `(Latest Recommended)` dst., tombol hijau `+ Install`); **Installed Tools** (Tool, badge `installed`, versi + chip `active`, tombol merah Remove dengan konfirmasi modal); **Manage Individual Runtimes** 7 kartu; **Shell Setup** tab Bash / Zsh / Verify (snippet `export PATH="/var/lib/fpanel/runtimes/data/shims:$PATH"` … `source ~/.bashrc`); **Danger Zone** merah + tombol Uninstall Runtime Manager.
  - Halaman detail per runtime: hero sesuai referensi + kartu Install (fitur bercentang, select versi, tombol hijau; Rust label **Channel** dengan opsi `Stable Recommended`). Bila managed: bar hijau `<Runtime> Installed · managed vX · Run <cmd> in SSH to check version`, tombol **Update to Latest** (disabled bila sudah terbaru) + **Uninstall**, daftar versi managed, `details` “Install another … version”; bila belum managed tapi ada runtime sistem: info biru bahwa versi OS tidak dihitung managed. **Quick Start** 3 tab per runtime (Setup / app contoh / package manager) dengan tombol Copy. Sistem runtime (node/python/go/ruby/rust/bun/deno) tidak disentuh.
  - **Dashboard Programming Language** (`Catalog.php` + `views/dashboard.php`): ke-15 tile kini memakai ikon brand SVG di `app/public/assets/img/langs/*.svg` (field `img` opsional; dashboard render `<img class="fp-tool-img">` bila ada) dan tile runtime diarahkan ke `/runtime-manager/<slug>`; tile Setup Node/Ruby/Python ke `/apps?kind=…`; MultiPHP `/multiphp`; PHP PEAR → `/runtime-manager`; Select PHP Version → `/php-extensions`.
  - **Nginx panel** (`/etc/nginx/sites-available/fpanel` & `fpanel-panel.conf`, juga template `install/nginx/fpanel-site.conf` + `fpanel-panel.conf.example`): `fastcgi_read_timeout 300s;` di `location ~ \.php$` agar install runtime besar (python/ruby/rust) tidak kena timeout 60s.
  - Teruji live (admin): cache 886 node / 264 python / 297 go / 143 ruby / 157 rust / 212 bun / 312 deno; `bun 1.5.0` install 2.5s, `bun 1.4.5` lalu Update to Latest → 1.5.0 aktif kembali, remove non-active & active, python 3.15.3 install 3.5s + verify `python3 --version` → 3.15.3, uninstall-all; CSRF 419, runtime/version invalid ditolak; 7 halaman detail + dashboard 200; test section 24 `tests/run.sh` **91 PASS**.
  - Backup: `/root/fpanel-backups/rtm-*` (kode + nginx).

## 19. Update 2026-12-26 — SSL/TLS Certificates (cPanel 7 tab, nyata)

- **Halaman `/ssl?tab=...`** dirombak mengikuti cPanel “SSL/TLS Certificates” (`app/views/ssl.php`, `.ssl-*` di `cpanel.css`, `assets/js/ssl.js`): tab **Wizard | Status | Certificates | Keys | Requests | Installation | Settings**. Panel SSL lama di `/domains/manage` (`POST /domains/ssl`) tetap ada.
- **Service `app/src/Service/SslManager.php`** + tabel `ssl_certificates`, `ssl_installs`, `ssl_keys`, `ssl_csrs`, `ssl_settings` (legacy `ssl_certs` tidak disentuh). Sumber sertifikat: `letsencrypt` (mirror dari certbot via `syncLetsEncrypt`), `upload`, `self-signed`. File kelolaan di `var/ssl/certs`, `var/ssl/keys` (0700), `var/ssl/csr`.
- **Wizard** “Issue a certificate”: daftar domain dengan search, page size, pagination, badge gagal DCV; issue Let's Encrypt nyata (`LetsEncrypt::issueDomains`/`issue` + key type) lalu install otomatis.
- **Status**: search, “Showing X of Y domains”, baris domain dengan ikon kunci hijau/error merah, teks validasi AutoSSL, tanggal kedaluwarsa, link **View Certificate**.
- **Certificates** (“Certificates on Server”): Upload a Certificate, Generate a self-signed certificate, tabel Domains/Issuer/Expiration (UTC)/Key Type/Description/Actions (Edit, Delete, Install). Upload memvalidasi cert cocok dengan private key; hapus cert melepas file key kelolaan bila tidak direferensikan lagi.
- **Keys**: generate/delete private key (RSA 2048/4096, ECDSA P-256/P-384); **Requests**: generate/edit/delete CSR + pilih key; **Installation** (“Manage Installed SSL Websites”): FQDNs, Certificate Expiration, Document Root, aksi Uninstall / Update Certificate / Certificate Details / Use Certificate for New Site; **Settings**: default key type per user (`system` → RSA 2048, RSA 2048/4096, ECDSA P-256/P-384).
- **Integrasi**: `Vhost::tlsBlock` membaca `SslManager::vhostCert($domain)`; install/uninstall/update membangun ulang vhost (`DomainManager::rebuildFor`) sehingga HTTPS nyata (nginx `-t`, SNI, HTTP 200) atau kembali HTTP-only. `DomainManager` issue/renew memperbarui `ssl_status='active'` + `recordLeInstall()` sebelum deploy vhost (rollback `forgetInstall()` bila gagal). Route `POST /ssl` (CSRF 419, cek kepemilikan, audit, PRG redirect `ok`/`err`).
- **Test**: section 25 `tests/run.sh` (7 tab, CSRF, settings, key, CSR, self-signed, upload invalid/mismatch, install/update/uninstall/vhost/TLS/nginx, cleanup key, wizard validation, regresi domain-manage) lulus semua (196 PASS, 1 FAIL pre-existing email login).
- **Backup**: `/root/fpanel-backups/ssl-*`; `var/ssl` dibuat oleh `install.sh` dan live.

## 20. Update 2026-12-26 — Dashboard “Exclusive For FPanel” + Billing

- **Grup `cat.exclusive` di dashboard** dirombak sesuai referensi: kartu putih border tipis `1px #e3e9ef`, header dengan ikon award bulat biru muda + judul **Exclusive For FPanel** + chevron collapse (JS `[data-fp-collapse]` di `panel.js`, class `is-collapsed`), grid **3 kolom** tile horizontal (ikon outline biru `#2aa3e8` tanpa lingkaran + label biru). Grup lain tidak diubah. CSS `.fp-cat-exclusive` / `.fp-tools-exclusive` / `.fp-ex-*` di `cpanel.css` (dark mode + responsive 1/3 kolom). Anchor rusak di `dashboard.php` diperbaiki.
- **Urutan 18 tile**: Lets Encrypt, Speed Booster, WordPress Accelerator, Redis, Valkey, Memcached, MongoDB, PostgreSQL, Nginx Cache, cP Cleaner, XML-RPC, CSP, Force to HTTPS, Git Deploy, How to Access SSH, **Billing**, Documentation, Server Status. Label `cP Cleaner` memakai key `tile.panelCleaner` (nilai “cP Cleaner”; halaman `/panel-cleaner` tetap berjudul “Panel Cleaner”); `tile.billing` ditambahkan ke `app/i18n/en.json`. Billing tile memakai ikon `app/public/assets/img/billing.svg` dan link `/billing`.
- **Halaman `/billing` nyata** (`app/views/billing.php`, `app/src/Service/Billing.php`, route `GET /billing` + `POST /billing/request`): kartu **Current plan & account** (paket dari `users.package_id` bila ada; jika belum ada, dijelaskan jujur), kartu **Send a billing request** (select jenis upgrade/downgrade/invoice/other + pesan 5–2000 karakter), tabel **Plan allowances & usage** (pemakaian nyata dari `Stats`/DB: domains, subdomains, databases, applications, WordPress, cron, disk, bandwidth + bar persentase bila paket punya limit), tabel **Your billing requests** (riwayat status). POST wajib CSRF (419), validasi jenis/pesan, simpan ke tabel `billing_requests`, audit `billing.request.create`, redirect `ok`/`err`. Tabel ditambahkan di `config/schema.sql` + `db:migrate`.
- **Test**: section 26 `tests/run.sh` (grup exclusive, 18 tile berurutan, ikon Billing, halaman/route Billing, CSRF 419, validasi, simpan/baca status, cleanup) lulus semua. Gabungan section 25+26: 245 PASS / 1 FAIL pre-existing (email login).

## 21. Update 2026-12-26 — Exclusive group pages (semua tile Exclusive, nyata)

- **Rombakan seluruh halaman tile Exclusive** mengikuti screenshot cPanel/DomaiNesia (`app/views/*.php`, namespace CSS `.ex-*` di `cpanel.css`, JS `app/public/assets/js/exclusive.js`: filter tabel client-side, copy-to-clipboard, toggle switch label, helper tombol Security Headers). Hero gradient biru→teal `.ex-hero` (partial `app/views/partials/ex-hero.php`), kartu `.ex-card`, tabel `.ex-table`, chip `.ex-chip`/`.ex-type` (MAIN/ADDON/SUB dari `AccountDomains::forUser()` — baris non-subdomain tertua = MAIN), dark mode + responsive. Topbar placeholder jadi `Search Tools (/)`.
- **Link katalog** (`Catalog.php`): WordPress Accelerator → `/wordpress-accelerator`, Redis → `/redis`, Valkey → `/valkey`, Memcached → `/memcached`, Nginx Cache → `/nginx-cache`, CSP → `/security-headers`. Speed Booster tetap `/speed`; rute lama `/cache`, `/csp`, `/hotlink`, `/autoindex` tetap ada. `/csp` legacy masih pakai `feature.php`.
- **Redis / Valkey / Memcached per akun** (`app/src/Service/UserCache.php`, `app/views/usercache.php`, rute `GET/POST /redis|/valkey|/memcached`):
  - Instance user-level milik akun di `/var/www/<user>/.local/apps/`: socket `run/<svc>.sock`, konfigurasi `<svc>/<svc>.conf`, pid `<svc>/<svc>.pid`, log `<svc>/<svc>.log`, meta `<svc>/meta.json`, data `<svc>/data/` (Redis/Valkey RDB persisten; SIGTERM menyimpan dump). Dijalankan sebagai www-data (tanpa root), hanya unix socket (`port 0`), `unixsocketperm 700`.
  - Redis/Valkey langsung tersedia (install = true); Memcached punya kartu **Install Memcached** (pilih 64/128/256/512 MB) sampai `meta.installed=true`. Aksi POST (CSRF 419, audit `cache.account.*`): `install`, `start`, `stop`, `memory` (64–512 MB; berlaku saat start berikutnya, ditulis ulang ke conf), `flush` (RESP `FLUSHALL` / memcached `flush_all` via stream socket), `uninstall` (stop + hapus conf/pid/log/meta; data tetap disimpan).
  - Halaman: status card (Stopped/Running + Start/Stop), Settings memory limit, Connection (socket path + copy, tab contoh PHP/Python/Node.js; untuk PHP Memcached `addServer('/path/memcached.sock', 0)`), Danger zone (Flush all, Uninstall). Test memakai `redis-cli -s`, `valkey-cli -s`, PHP `Memcached` unix socket.
  - Rute lama `/cache` (admin, systemd service global) tidak diubah.
- **MongoDB Server per akun** (`app/src/Service/Ferret.php`, `app/views/mongodb.php`, `GET/POST /mongodb`): aktivasi per akun menjalankan proses `ferretdb1` terpisah: `--handler=sqlite --sqlite-url=file:/var/www/<user>/.local/apps/mongodb/data/ --state-dir=.../state --listen-unix=.../run/mongodb.sock --listen-addr= --debug-addr= --telemetry=disable`, pid/log di `.../mongodb/`. Aksi activate/start/stop/deactivate (CSRF+audit `mongodb.*`); deactivate menghapus meta/config, data tetap. UI jujur: FerretDB v1 belum punya autentikasi user, akses dilindungi permission socket privat akun (bukan klaim "login required").
- **WordPress Accelerator** (`/wordpress-accelerator`, `GET/POST`): deteksi WP via `Wp::installedCore(docroot)` (`wp-includes/version.php` `$wp_version`); tabel Domain/Type/WordPress/Accelerator/Cache/Actions; chip cache backends mengecek status UserCache valkey/memcached + binary `/usr/local/bin/wp`; tombol `Enable All WP Sites` dan `Enable/Disable` per domain menyalakan `domain_features.page_cache` (nginx FastCGI cache) lewat `DomainManager::saveFeatures`; domain non-WP ditolak (`WordPress was not found...`); link `Install WP` ke `/wordpress`.
- **Nginx Cache** (`/nginx-cache`, `GET`, `POST /nginx-cache/purge`): `PageCache::countsByDomain()` memindai file cache dan parse baris `KEY: <scheme><method><host><path>` (2048 byte awal); strip total domain/file; tabel Domain/Type/Cached Files (Clean/blue/red)/Purge per domain; `Purge All` hanya purge domain milik user (`PageCache::purgeMany`). CSRF + cek kepemilikan domain + audit `nginx_cache.purge`.
- **cP Cleaner** (`/panel-cleaner`, `GET/POST`): menampilkan baris `.trash` (jumlah item + ukuran dari `FileManager::trashList($username)`, link ke `/files?view=trash`), tombol Clean memanggil `FileManager::emptyTrash($username)` (audit `cleaner.trash`), link Return to Home. `POST action=panel` (admin saja) masih menjalankan `PanelCleaner::clean()` housekeeping.
- **XML-RPC Access** (`/xmlrpc-block`, view `xmlrpc.php`): memakai `domain_features.xmlrpc_block`; status Blocked/Allowed + tombol Allow/Block via `POST /feature/toggle`; vhost memasang `location = /xmlrpc.php { deny all; access_log off; }` → HTTP 403. Setelah toggle, worker nginx reload bisa butuh ±0.3–1 dtk (tes polling).
- **Force to HTTPS** (`/force-https`, view `force-https.php`): status efektif: `force_https` default 1 bila belum ada row `domain_features`, tetapi **Active** hanya jika `ssl_live`; bila on tanpa cert tampil `Inactive — needs SSL`; `POST /feature/toggle` menolak mengaktifkan tanpa sertifikat (`err=An SSL certificate is required...`); tombol Deactivate/Activate via feature toggle.
- **Security Headers** (`/security-headers`, `app/src/Service/SecurityHeaders.php`, view `security-headers.php`): tabel baru `domain_security_headers(domain_id PK, enabled_json, values_json, updated_at)` (schema.sql + `db:migrate` + ensureTable). 7 header: X-Frame-Options (SAMEORIGIN/DENY), X-Content-Type-Options (nosniff fixed), X-XSS-Protection (1; mode=block/1/0), Referrer-Policy (6 opsi), Permissions-Policy (pola `[A-Za-z0-9_=(),: .*/-]`), Content-Security-Policy (pola `[A-Za-z0-9 _=(),:.;'*/+&?#~%-]`, textarea), Strict-Transport-Security (4 opsi HSTS; only HTTPS). `POST /security-headers/save` & `/security-headers/remove` (CSRF, kepemilikan, validasi nilai → `not allowed` bila pola gagal, rebuild vhost via `DomainManager::rebuildFor`, audit `security_headers.*`). UI inline editor per domain (`?configure=<domain>`), toggle switch + tombol Recommended/Enable All/Disable All/Remove All/Save. `Vhost::render` menambahkan `add_header ... always;` dari konfigurasi; baseline header TLS lama di-skip untuk header yang dikonfigurasi (tidak duplikat), HSTS hanya di blok 443, CSP legacy `features['csp']` di-skip bila CSP custom aktif.
- **Git Deploy Manager** (`/git-deploy`, view + `GitDeploy.php`): panduan collapsible `How to use Git Deploy` (3 langkah + REQUIREMENTS/WHAT HAPPENS/TIPS + CI/CD webhook), tombol `+ Add Deployment` (`?add=1` form Domain/Repo/Branch), kartu per deployment (domain, repo/branch, status chip Success/Failed + waktu relatif, tombol Deploy, Log `<details>` menampilkan `last_log`, Enable/Disable CI/CD, Remove). Kolom baru `git_deploys.last_log`, `ci_enabled`, `webhook_token` (schema.sql + `db:migrate` + `GitDeploy::ensureSchema()` untuk DB lama). `GitDeploy::run()` membungkus seluruh rantai perintah dengan `(export HOME=/tmp GIT_TERMINAL_PROMPT=0; ...) 2>&1` agar stderr semua langkah (log clone/error) terekam. Deploy tidak lagi `rsync --delete` (file docroot yang tidak ada di repo dipertahankan); Remove hanya hapus baris DB, file tetap. CI/CD: enable → token 32 hex; webhook publik `POST /git-deploy/hook/{token}` (tanpa sesi) menerima payload JSON GitHub/GitLab: `zen` tanpa `ref` → pong tanpa deploy, `ref` branch lain → `skipped`, branch cocok/`[]` → deploy dan balas JSON `{ok:true,domain,branch}`; token salah/disabled → 404. CSRF 419, audit `git.*`.
- **PostgreSQL Manager** (`/postgres`, view `postgres.php`, `Postgres.php`): hero + strip status (chip PostgreSQL, versi asli dari `SHOW server_version` mis. 16.16, jumlah DB/user, Refresh, Stop admin) + tab `?tab=databases|users|privileges|sql` (Databases: Create Database prefix + password + tabel ukuran/hapus; Users: Create User, Reset password `<details>`, Delete (disabled jika punya DB); Privileges: Grant/Revoke CONNECT/CREATE/TEMP/ALL pada database + daftar ACL eksplisit; SQL Query: pilih DB, textarea, hasil `<pre>`). `POST /postgres/create|delete` sekarang PRG redirect `?tab=databases&ok|err`; `/postgres/user`, `/postgres/privilege`, `/postgres/query` baru (CSRF+audit `pg.*`). Password rule: 8–128 char `[A-Za-z0-9._@#%+=:-]`. `/postgres/service` tetap admin-only start/stop; halaman stopped menampilkan tombol Start untuk admin.
  - **Helper `/usr/local/sbin/fpanel-pg` dirombak** (helper baru di `install/helpers/fpanel-pg`; versi lama tersimpan di `/root/fpanel-backups/excl-20261226-110418/usr/local/sbin/fpanel-pg`): subcommand `start|stop|status|info|dbs <prefix>|users <prefix>|grants <prefix>|create-db <db> <role> <pass>|drop-db <db>|create-user <role> <pass>|drop-user <role>|set-password <role> <pass>|grant|revoke <db> <role> <CONNECT|CREATE|TEMP|ALL>|query <db> <role> <sql>|sql (legacy)`. Semua identifier divalidasi regex `^[a-z][a-z0-9_]{0,62}$`, prefix `^[a-z0-9_]{1,40}$`, password `^[A-Za-z0-9._@#%+=:-]{8,128}$`; `sudoers.d/fpanel-pg` jadi `www-data ALL=(root) NOPASSWD: /usr/local/sbin/fpanel-pg *` (helper yg memvalidasi; `visudo -cf` OK). `query`: tolak `;`/`\`, whitelist statement awal (`SELECT|WITH|INSERT|UPDATE|DELETE|CREATE/ALTER/DROP TABLE|TRUNCATE|EXPLAIN|SHOW|VALUES|TABLE`), tolak fungsi berbahaya (`pg_read_file`, `pg_authid`, `pg_shadow`, `dblink`, `lo_import` dll), lalu `psql -X -q -P pager=off -v ON_ERROR_STOP=1 -d <db> -c "SET ROLE \"<owner>\"" -c "<sql>"` (role owner non-superuser; `SET ROLE` diblok sehingga tidak bisa balik jadi postgres).
  - Test helper: `dbs/users` pakai `d.datdba = r.oid` (bukan `pg_get_userbyid(datdba)=oid` yang error tipe), `grants` ORDER BY nama eksplisit.
- **Test section 27** (`tests/run.sh`, setelah section 26): 279 PASS / 1 FAIL pre-existing (email login) saat standalone; mencakup semua halaman 200 + judul, CSRF 419 semua POST baru, dashboard link baru, Redis persist/flush/memory/uninstall, Valkey, Memcached install/unix client/memory/uninstall, WP Accelerator toggle pada WP palsu (`wp-includes/version.php`), Nginx Cache fake cache file + purge kepemilikan, Security Headers save/vhost/HTTP header/HSTS HTTP-only/invalid value/remove, XML-RPC 403→404, Force HTTPS tanpa SSL, cP Cleaner empty trash, MongoDB activate/stop/start/deactivate, PostgreSQL create DB/user/grant/query/blocked query/password/revoke/delete/stop, Git Deploy add/deploy/log/CI webhook (+skip branch, ping)/disable/remove.
- **Backup file lama**: `/root/fpanel-backups/excl-20261226-110418/` (view/service/index/topbar/CSS/schema/bin/helper/sudoers/VERSION asli). `install/helpers/fpanel-pg` dan `install/sudoers/fpanel-pg` di repo sudah disamakan.

## 22. Update 2026-12-26 — WordPress Manager (Softaculous-style installer + management)

- **Halaman WordPress Manager dirombak total** mengikuti referensi Softaculous (standalone penuh, tanpa sidebar/topbar FPanel; `$bodyClass='wps-body'`, CSS `.wps-*` di `cpanel.css`, JS `app/public/assets/js/wp-suite.js`):
  - `/wordpress` = **WordPress Management**: header logo + judul, pill nav (Install, Scan, Remote Import, Manage Sets, Security Measures, Featured Plugins), bar **Installations**, kartu per instalasi: checkbox bulk, judul + URL, badge Version/Up to date/Staging, tombol **Login** + **Manage Users**, collapse chevron; body 2 kolom: **Site Info** (iframe screenshot situs live, Website URL, Website Path + tombol folder ke `/files?path=...`, Site Name editable auto-save ke `POST /wordpress/{id}/site-info`, `<details>` Database Details berisi DB/USER/HOST/prefix, View Database) dan **Configuration** (Manage Plugins / Manage Themes hijau, Version + badge, Auto Upgrade WP Core select minor/major/disabled, radio Auto Upgrade Plugins/Themes, Search Engine Visibility, WordPress Cron, Debug Mode — auto-submit `data-wps-autosave` ke `POST /wordpress/{id}/settings`); action row (Security Measures, Create Template, Clone, Staging, Backup, Restore, Remove, Uninstall); bottom `With Selected` bulk form (`POST /wordpress/bulk`: remove/uninstall/staging/production).
  - `/wordpress/install` = **Installer**: header WordPress + bintang + versi/release date + tabs (Install dropdown Quick/Custom, Overview, Features, Screenshots, Demo, Ratings, Reviews, Import), tab non-install menampilkan info; form **Software Setup** (URL protocol+domain+in directory, preview URL live via JS, versi), Site Settings/Admin Account/Select Plugins (grid 16 plugin tile nyata wordpress.org) / Extended Settings (FPanel W3TC + Elementor, Select Language) / Advanced Options (`auto_core`, `debug_mode`, daftar template) / Install / Email installation details; mode `?mode=custom` (layout ringkas seperti referensi). Password strength meter + Show/Hide + key generator di JS (`wps-pw-*`).
  - **Install nyata**: `POST /wordpress/install` menerima `protocol`, `domain`, `in_dir`, `version`, `title`, `desc`, `admin_user`, `admin_password` (≥8), `admin_email`, `language` (14 bahasa), `multisite`, `disable_cron`, `debug_mode`, `auto_core`, `plugins[]` (key katalog), `sets[]` (`w3tc`, `elementor`), `email_to`; validasi https butuh sertifikat SSL; `in_dir` divalidasi (`normalizeInDir`, tanpa `..`/slash aneh). Job background `wp:install` menyimpan langkah (`steps` dengan timestamp, digabung per fase oleh `friendlyStep`), URL/admin URL, warnings, email_sent. Redirect sukses ke `/wordpress/install/progress?job=ID` (halaman progress kartu Softaculous polling `/wordpress/job?id=ID`, step checklist + timer + bar; auto-redirect ke `/wordpress/install/done?job=ID` halaman **Congratulations** dengan link situs/admin dan tombol Return).
  - **Subdirektori WordPress**: kolom baru `wp_sites.in_dir` (schema.sql + `db:migrate` + `GitDeploy`-style fallback; `Wp::composeDocroot()` dipakai di listing/own/management/syncSiteUrl/uninstall); `Vhost::render` menambahkan `location /<in_dir>/ { try_files $uri $uri/ /<in_dir>/index.php?$query_string; }` untuk tiap `wp_sites.in_dir` domain sehingga permalink/admin di subdirektori bekerja; `cleanup()` ikut menghapus `.htaccess`, `nginx.conf`, `web.config` lalu `rmdir` subdir kosong.
  - **FPanel W3TC** (`Wp::configureW3tc`): menggantikan checkbox “DomainNesia W3TC” dengan **FPanel W3TC**; saat dipilih installer memasang plugin `w3-total-cache` lalu mengonfigurasi via `wp w3-total-cache option set`: `pgcache.enabled=true`, `browsercache.enabled=true`, `objectcache.enabled=true`, `objectcache.engine=redis`, `objectcache.redis.servers=["unix:/var/www/<user>/.local/apps/run/valkey.sock"]`, `WP_CACHE=true`, membuat drop-in `advanced-cache.php` + `object-cache.php`, `fix_environment nginx`, flush; sekaligus menyalakan instance **Valkey per-akun** (`UserCache::start('valkey')`) sehingga socket sudah siap (jika Valkey tak tersedia fallback Memcached). Elementor set memasang plugin `elementor`. Plugin katalog nyata: limit-login-attempts-reloaded, cookie-notice, mcp-adapter, ai, contact-form-7, updraftplus, seo-by-rank-math, elementor, wp-mail-smtp, social-share-button, feed-them-social, file-manager, supportcandy, fluent-boards, wp-live-chat-support, classic-editor.
  - **Konfigurasi wp-config**: `writeConfig()` kini menyertakan anchor `/* That's all, stop editing! Happy publishing. */`; untuk situs lama tanpa anchor, `Wp::setConfigConstant()` menulis/mengganti `define('NAME', value)` langsung dengan aman (dipakai `DISABLE_WP_CRON`, `WP_DEBUG`, `WP_AUTO_UPDATE_CORE`, `WP_CACHE`) dan `saveSettings()` memakainya. `WP_AUTO_UPDATE_CORE`: minor→`'minor'`, major→`true`, disabled→`false`. Auto-updates plugin/tema memakai `wp plugin/theme auto-updates enable|disable --all`; exit 1 “already disabled / No … auto-updates” dianggap sukses.
  - **Settings situs**: `Wp::saveSettings()` (blogname, blogdescription, auto_core, auto_plugins, auto_themes, search_visible→`blog_public`, cron_enabled→`DISABLE_WP_CRON` terbalik, debug_mode→`WP_DEBUG`); `Wp::renameSite()`. `Wp::management()` membaca opsi via satu `wp eval` + plugin/theme list, meng-cache hasil 20 dtk di `/var/lib/fpanel/wp/cache/site-<id>.json` (+ static per-request) dan invalidasi eksplisit di semua mutasi.
  - **Modal Manage Plugins / Manage Themes / Manage Users** dirender server-side via query `?modal=plugins|themes|users|security|template|clone|sets&id=<wp_site_id>&tab=...` di atas halaman management (backdrop `.wps-modal-backdrop`):
    - Plugins: tab **Featured** (katalog + link wordpress.org + Install / cek hijau terpasang), **Installed** (tabel Name/Version/Status toggle/Delete + search/pagination/show entries JS, plugin internal `fpanel-autologin` disembunyikan), **Add Plugins** (cari nyata ke WordPress.org API, hasil + Install), **Upload Plugin** (dropzone `.zip`, checkbox activate, `POST /wordpress/{id}/plugins/upload`, limit 30 MB). Endpoint: `POST /wordpress/{id}/plugins/install|toggle|delete|upload` (CSRF, audit `wp.plugin.*`); `Wp::pluginInstall` juga memanggil `configureW3tc` bila slug `w3-total-cache`.
    - Themes: tab Installed (search/pagination, toggle aktivasi — menonaktifkan tema aktif otomatis mengaktifkan tema lain terpasang, Delete), Add Themes (cari WordPress.org), Upload Theme (zip). Endpoint `POST /wordpress/{id}/themes/install|toggle|delete|upload`.
    - Users: tab **Change Password** (select username + password Show/key, `POST /wordpress/{id}/users/password`) dan **Add User** (username/email/password/role, `POST /wordpress/{id}/users/add`); password diverifikasi via `wp_check_password`.
    - Security Measures: `Wp::securityScan()` (cek nyata: HTTPS cert, Force HTTPS, XML-RPC blocked, WP_DEBUG off, DISALLOW_FILE_EDIT, admin username default, core auto update, backup terakhir) + link aksi.
    - Create Template: simpan `wp_templates` (site_title, site_desc, language, plugins terpasang yang dikenal termasuk `w3-total-cache`/`elementor`); installer `?template=ID` mem-prefill form. Manage Plugin Sets (`POST /wordpress/plugin-sets`, disimpan di settings `wp_plugin_set:<user>`) memilih plugin yang pre-check di installer; `next` redirect aman.
    - Clone: `POST /wordpress/{id}/clone` target domain + in_dir; `Wp::cloneSite` export archive (files + `database.sql` + `manifest.json`) → `importArchiveToDomain` bikin DB baru, rewrite `DB_*` di wp-config, import SQL, `wp search-replace` URL lama→baru, insert wp_sites, aktifkan page cache + rebuild vhost.
  - **Backup / Restore / Remote Import**: `Wp::backup` menyimpan `/var/lib/fpanel/wp/backups/<user>/site-<id>-<Ymd-His>.tar.gz` (docroot files + database.sql + manifest, exclude wp-content/cache) dan update `last_backup_at`; `Wp::restore` mengimpor DB + rsync file terbaru; `Wp::remoteImport` (`/wordpress/remote-import`) mengunduh archive dari URL publik (menolak localhost/private IP, max 200MB) lalu memakai `importArchiveToDomain` yang sama. `POST /wordpress/{id}/backup|restore`, `POST /wordpress/remote-import`.
  - **Scan**: `GET /wordpress/scan` (`Wp::scan`) memindai docroot domain PHP + subdir langsung untuk `wp-includes/version.php`, menambah/memperbarui baris `wp_sites` yang belum terdaftar. `GET /wordpress/{id}/manage` lama tetap redirect (err bila bukan milik user; valid redirect ke `/wordpress?site=ID`). Route lama `/wordpress/update`, `/wordpress/login`, `/wordpress/staging`, `/wordpress/forget`, `/wordpress/uninstall` tetap ada (redirect ke `/wordpress?...`).
- **Schema**: `wp_sites.in_dir TEXT NOT NULL DEFAULT ''`; tabel `wp_templates(id,user_id,name,data_json,created_at)`; ditambahkan ke `config/schema.sql`, `bin/fpanel db:migrate` (ALTER `wp_sites`), dan `Wp::ensureTemplates()`.
- **Test section 28** (`tests/run.sh`): UI management/installer/custom/tabs/modal sets, CSRF 419 semua POST baru, validasi https tanpa cert / `in_dir` traversal / email details, install nyata ke subdirektori `blog` dengan classic-editor + FPanel W3TC (opsi W3TC, engine redis, socket `unix:/var/www/admin/.local/apps/run/valkey.sock`, Valkey proses, drop-in, WP_CACHE, front controller `/blog/`, frontend 200, admin 302, progress→done/success), modal plugins/themes/users/security/template/clone, rename & settings (auto core/plugins/themes, visibility, cron, debug + restore), toggle/install/delete plugin wordpress.org, upload plugin zip + theme zip, add user + ganti password (`wp_check_password`), template + prefill classic/W3TC, plugin sets, scan, scan/backup/restore, bulk staging/production, clone ke `wp28b.test/copy` (URL rewrite + frontend), cleanup uninstall (termasuk subdirektori), valkey stop. Standalone **253 PASS / 1 FAIL** (pre-existing email login).
- **Backup file lama**: `/root/fpanel-backups/wp-20261226-120626/` (Wp.php, Vhost.php, index.php, wordpress views, cpanel.css, schema.sql, bin/fpanel, VERSION, AGENTS.md, tests/run.sh).

### 22b. Koreksi tampilan WordPress Manager — embed di dalam shell + logo bulat
- **`/wordpress`, `/wordpress/install`, progress/done, `/wordpress/remote-import` sekarang berada DI DALAM shell FPanel** (`require layout/topbar.php` + `layout/nav.php`, `<main class="px-4 py-4 sm:px-6 lg:pl-[264px]">`), dibungkus kartu putih `.wps-embed` (border tipis, max-width 1080, padding 8px 24px 16px) di atas background panel — bukan halaman standalone lagi. Sidebar “WP Manager” aktif; modal tetap overlay fixed.
- **Logo WordPress** memakai `app/public/assets/img/wordpress-wmark.png` (lingkaran W, 1000×1000) di header WordPress Management dan header installer — menggantikan `wordpress-standard.png` yang ternyata wordmark horizontal 2000×680 sehingga tampil gepeng/aneh saat dipaksa kotak. Test section 23 diperbarui mengecek `wordpress-wmark.png`.
- **Bug variabel**: manager view memakai `$items` padahal `layout/nav.php` juga memakai `$items` (loop sidebar) — variabel daftar instalasi di-rename jadi `$wpItems` sebelum `require nav.php` agar daftar situs tidak tertimpa menu sidebar.
- Deploy ulang `app/views/wordpress.php`, `app/views/wordpress-install.php`, `app/views/partials/wp-wphead.php`, `cpanel.css`, `tests/run.sh`; `VERSION` dinaikkan; mirror `/opt/fpanel-src` disinkronkan.

### 22c. Performa WordPress Manager (load cepat)
- **Penyebab lemot**: (1) `Wp::management()` memanggil WP-CLI 3× per situs (eval opsi + `plugin list` + `theme list`), masing-masing spawn ~0.4–1 dtk; (2) `Wp::versions()` menghitung umur cache dengan `strtotime(updated_at)` padahal `updated_at` UTC (gmdate) sedangkan PHP timezone `Asia/Jakarta` (+7 jam) → umur selalu ~7 jam > TTL 6 jam, sehingga SETIAP halaman memanggil `api.wordpress.org` (~0.4 dtk/situs); (3) cache management hanya 20 dtk.
- **Perbaikan**:
  - `Wp::versions()`: `strtotime($updated_at . ' UTC')` → cache 6 jam benar-benar dipakai (setelah warmed 0ms).
  - `Wp::siteSnapshot($id,$docroot)`: satu snapshot JSON berisi options/constants + plugins + themes + users; ada **fast path** `fastSiteSnapshot()` yang membaca `wp-config.php`, connect PDO MariaDB langsung (query `wp_options`, `wp_users`, `wp_usermeta`), scan header plugin/theme di disk — ~3–5 ms/situs, fallback otomatis ke satu panggilan `wp eval --skip-plugins --skip-themes` bila config/DB bermasalah. Dipakai `management()`, `plugins()`, `themes()`, `users()`.
  - Cache management `site-<id>.json` TTL 20 dtk → **300 dtk**; cache snapshot `snap-<id>.json` 60 dtk; `invalidateSiteCache()` menghapus keduanya di semua mutasi (settings, plugin, theme, user, backup, restore, uninstall/forget, scan).
  - Hasil ukur live (2 situs produksi): cold `/wordpress` **0.04 dtk** (sebelumnya 3.7–4.0 dtk), warm **0.02 dtk**; modal plugins/themes/users ~0.02–0.03 dtk; installer ~0.5 dtk (mayoritas `LetsEncrypt::hasCert()` memanggil `certbot certificates` sekali per request); modal Security Measures ~0.5 dtk karena `hasCert()` yang sama.

### 22d. Preview website di Site Info + perbaikan kontras font
- **Penyebab preview kosong**: iframe memuat langsung `siteurl` (domain lain) sedangkan vhost HTTPS situs mengirim `X-Frame-Options: SAMEORIGIN`, jadi browser memblokir frame lintas-origin. Solusi: route terautentikasi `GET /wordpress/{id}/preview` → `Wp::previewHtml($siteurl)` fetch homepage server-side via cURL dengan `CURLOPT_RESOLVE host:port:127.0.0.1` (tetap vhost lokal + SNI, TLS verify off), injeksi `<base href="...">` + meta viewport 1280, kirim header `Content-Security-Policy: sandbox` + `Cache-Control: private, max-age=30`. Iframe di Site Info memakai `src="/wordpress/{id}/preview" sandbox=""` sehingga CSS/gambar situs tampil aman tanpa script; bila situs tak merespons ditampilkan placeholder “Live preview unavailable”. Teruji: preview `wp.fpanel.my.id` & `felix.fpanel.my.id` 200 (~9 ms), ada `<title>` + `<base>`, tanpa auth 401, id bukan milik 404.
- **Kontras font/blue**: semua hover/active state tab/pill/tombol dipastikan tetap teks putih (`:hover:not(.is-active)`, `.is-active:hover`), override dark mode lengkap untuk tab/pill/modal-tab/user-tabs/radio/label/link; warna biru background teks putih digelapkan ke `#0b82bc` (kontras cukup), link actions ke `#086fa5`; tombol hijau `#2b8f58`; link di header tabel pakai `#9fd8f7`.
- Deploy: `Wp.php`, `index.php`, `wordpress.php`, `cpanel.css`; `VERSION` dinaikkan; mirror disinkronkan.

## 23. Update 2026-12-26 — Files tab + seluruh halaman Files

- **Tab Files** (`/files-overview`): kotak kategori gaya cPanel berisi File Manager (buka tab baru), Directory Privacy, Disk Usage, Web Disk, FTP Accounts, Backup, Backup Wizard, dan JetBackup 5 (ditandai not installed — tidak ada dummy). Sidebar utama kini punya tab Files, Databases, Security, Metrics, Preferences, Advanced.
- **Directory Privacy** dirombak: browser folder home (Home/Settings toggle hidden), kolom Private + Edit; halaman edit punya checkbox protect, label/auth_basic realm, username+password (disimpan ke htpasswd per folder), Back. `DirectoryPrivacy::scopeFor()` memetakan folder home ke domain/docroot; `dir_privacy.label` baru; Vhost memakai label sebagai `auth_basic` realm.
- **Disk Usage**: ringkasan `Files in home directory` / `Files in hidden subdirectories` + semua folder top-level (bar relatif), total & quota paket, tabel pohon expandable via `GET /disk-usage/children?path=...` (JSON, `DiskUsage::children()`), sort Name/Disk Usage, dalam MB 2 desimal + bytes, link ke `/files?path=...`.
- **Web Disk**: halaman WebDAV nyata dengan akun utama + akun tambahan (`webdisk_accounts`: login `sub@domain`, folder relatif, permission `rw`/`ro`, hash SHA1) via helper `/usr/local/sbin/fpanel-webdisk apply` yang menulis `/etc/fpanel/webdisk.htpasswd` + map nginx `/etc/nginx/conf.d/fpanel-webdisk-accounts.conf` (`$remote_user` → folder + RO, metode tulis ditolak 403 untuk RO). Konfigurasi client (modal inline + download `.txt`), change password, change directory, set read-only/read-write, delete; enable/disable endpoint port 2078 (admin). Digest auth tidak tersedia di nginx ini dan tidak ditampilkan palsu.
- **FTP Accounts**: form Add FTP Account (login+domain = `user@domain`, password + strength/generator, directory auto-create di dalam home, quota MB/unlimited), tabel FTP Accounts + Special FTP Accounts (akun utama), usage/quota bar, Change Password/Quota/Delete, Configure FTP Client (panel manual settings + download config CoreFTP `.ftp` / Cyberduck `.cyberduckprofile`). Helper `fpanel-ftp` mendukung `add <login> <absHome> <quotaMb>` (pure-pw `-N`), `pass`, `quota`, `del`, `list`; tabel `ftp_accounts` tambah kolom `domain_id`, `rel_dir`, `quota_mb`.
- **Backup**: halaman Backup gaya cPanel: Full Backup (`?full=1` → Generate Backup), Account Backups dengan archive list + Download (`GET /backups/download?name=...` via helper `fpanel-backup download`), Verify, Delete, Last run log; Partial Backups: download home directory (tar.gz) / database (`.sql.gz` via helper `fpanel-dbadmin dump-db`), restore upload home tar.gz (validasi path/symlink) / database `.sql`/`.sql.gz` (`import-db`), seksi email jujur "Email hosting is not active". Service baru `PartialBackup` (dir `/srv/fpanel/var/backups/<user>`); `Response::streamCommand()` untuk streaming file root helper. Restore DB/home nyata diuji round-trip.
- **Backup Wizard**: 3 langkah (Back Up or Restore → Full or Partial → Download/Restore) dengan back up full/home/database, restore home/database, dan unduhan via `/backup-wizard/download`.
- **Schema/migrasi**: `dir_privacy.label`, `ftp_accounts.domain_id/rel_dir/quota_mb`, `webdisk_accounts`, `remote_db_hosts`, `hotlink_settings`, `leech_rules`, `leech_logins`, `site_quality_projects`, `user_preferences`, `dir_indexes`, `api_tokens.expires_at`; `db:migrate` idempoten (termasuk rebuild `db_users` unik `(database_id,name,host)`).
- Test section 29 (105 assertion) lulus.

## 24. Update 2026-12-26 — Databases tab + halaman Databases

- **Databases landing** `/databases-overview`: tile phpMyAdmin → `/phpmyadmin` (redirect ke token `/pma/<token>/` untuk DB/user pertama; bila belum ada memberi pesan), Manage My Databases, Database Wizard (`/databases/wizard`), Remote Database Access, PostgreSQL Databases (`/postgres`), PostgreSQL Database Wizard (`/postgres-wizard`), phpPgAdmin (`/phppgadmin/`).
- **Manage My Databases** (`/databases`): Create New Database (hanya DB; `MariaDb::createDatabaseOnly`), Modify Databases Check/Repair (helper `check-db`/`repair-db`), Current Databases (cari, ukuran, privileged users link ke privileges, Rename via `rename-db`, Delete), Database Users (Add New User dengan password + strength + pilih DB; Add User To Database `attachUser`; Current Users gabungan per nama dengan Change Password, Rename, Delete akun). Halaman privileges `/databases?privileges=1&db=&user=` dengan 18 checkbox + ALL PRIVILEGES, Make Changes/Reset/Go Back (`MariaDb::setPrivileges` revoke+grant). Helper `fpanel-dbadmin` tambah `set-password`, `rename-user`, `rename-db`, `check-db`, `repair-db`, `clone-host`, `dump-db`, `import-db`, `version`; whitelist privilege ditambah ALTER ROUTINE, CREATE ROUTINE. `db_users` sekarang boleh nama sama di beberapa DB (attachUser pakai hash sama; deleteUser revoke/drop sesuai sisa).
- **Database Wizard**: langkah 1 buat DB, langkah 2 buat user + ALL PRIVILEGES, langkah 3 selesai.
- **Remote Database Access** (`/remote-mysql`): form Add Access Host (host + comment) & Manage Access Hosts (edit comment inline + delete). Menambah host otomatis enable bind 0.0.0.0 + ufw 3306 (`fpanel-dbremote`), clone semua user DB akun ke host tsb dengan hash password sama (`clone-host`) + grant tiap DB; hapus host terakhir mematikan remote access. Tabel `remote_db_hosts`.
- **PostgreSQL Databases** (`/postgres`): tampilan satu halaman ala cPanel: Create New Database (nama saja, password owner otomatis), Current Databases (cari, ukuran, privileged users, delete), PostgreSQL Users (Add New User password+strength+generator, Current Users Change Password/Delete, Synchronize Grants POST `/postgres/sync`), Manage Privileges (grant/revoke), SQL Query. Endpoint & tab lama tetap kompatibel. `/postgres-wizard` 3 langkah; phpPgAdmin 7.14.7 dipasang via apt, PHP 8.3 `pgsql`/`pdo_pgsql` dipasang, nginx snippet `fpanel-phppgadmin.conf` di include vhost panel (`/phppgadmin/` 200).
- **Catatan systemd**: upgrade `php8.3-fpm` (ikut paket `php8.3-pgsql`) membawa `ProtectSystem=full` yang membuat `/etc` read-only di namespace FPM → semua `Vhost::deploy`, helper cron, HTpasswd, phpMyAdmin token gagal. Ditambahkan drop-in `/etc/systemd/system/php8.3-fpm.service.d/fpanel.conf` dengan `ReadWritePaths=/etc/nginx ... /etc/cron.d ... /etc/phpmyadmin ...` lalu daemon-reload + restart FPM. Salinan di repo: `install/systemd/php8.3-fpm.service.d/fpanel.conf`.
- Test section 29 (lanjutan) lulus.

## 25. Update 2026-12-26 — Security, Metrics, Preferences, Advanced, sidebar kanan

- **Security landing** `/security-overview` + sidebar Security. Halaman Security: **SSH Access** `/ssh-access` + **Manage SSH Keys** `/ssh-keys` (helper `fpanel-sshkeys list|add|remove` ke `/root/.ssh/authorized_keys`, validasi OpenSSH key; admin-only untuk ubah); **API Tokens** `/api-tokens` gaya cPanel (search, select-all, Revoke bulk `/api-tokens/revoke`, Create modal dengan expiry, Manage detail, kolom Expires; `api_tokens.expires_at` dicek saat verify); **ModSecurity** `/modsecurity` (global toggle `/modsecurity/toggle-all` + per-domain On/Off `/modsecurity/toggle`); **IP Blocker** `/ip-blocker` (format IP/range, tabel Server Setting/Beginning/Ending, delete); **Hotlink Protection** `/hotlink` (per domain, URL allowlist, extensions, allow direct, redirect URL; `hotlink_settings`; Vhost `valid_referers` + 302/403); **Two-Factor Authentication** `/two-factor` (status + link ke wizard `/security` yang sudah nyata); **Leech Protection** `/leech-protection` (browser folder + Settings dialog Home/Web Root/Document Root; setup max login per 2 jam, redirect URL, email alert, disable compromised; nginx `auth_request` ke `/_leech-check` internal panel yang verifikasi htpasswd Directory Privacy, hitung login per user per 2 jam di `leech_logins`, blokir/hapus user dari htpasswd bila compromised, redirect 302; Manage Users link ke Directory Privacy); **ClamAV Malware Scanner** `/security-scanner` (pengganti Imunify360 open source; brand ClamAV, tab Malicious/Scan/History, riwayat scan disimpan di `/srv/fpanel/var/malware-scans.json`, scan nyata via `Scanner::scan`).
- **Metrics landing** `/metrics-overview`: Visitors `/visitors` (pilih domain + detail 1000 baris terbaru IP/URL/Time/Size/Referrer/User-Agent dari log nginx via `DomainLogs::visitorRows`), Site Quality Monitoring `/site-quality` (form project + cek nyata, tabel `site_quality_projects`), Errors `/errors` (textarea log error per domain + suEXEC note), Bandwidth `/bandwidth` (grafik SVG 24 jam / minggu / tahun + rincian bulanan per domain & total, dari log nyata `Bandwidth::report`), Raw Access `/raw-access` (setting log, tabel log aktif + arsip `.gz`, download, delete arsip), Awstats `/awstats` (pilih domain → laporan GoAccess), Resource Usage `/usage` (tab Dashboard/Current usage/Snapshot/Options, data server nyata memori/proses/CPU + charts + tabel; errors dashboard pakai 5xx). `/metrics` lama tetap jalan untuk kompatibilitas.
- **Preferences landing** `/preferences-overview`: Account Preferences `/account-preferences` (Contact Information, Contact Preferences, System Notifications, Change Language, Push Notifications, Change Password), Contact Information `/contact-information`, Password & Security `/password-security` (old/new/again + strength/generator, validasi password), Change Language `/change-language`, User Manager `/user-manager` (daftar kartu, Add User, Edit email/role/status, Change Password per user, Delete; admin-only). Preferensi per user di `user_preferences.prefs_json`.
- **Advanced landing** `/advanced-overview`: Terminal `/terminal` (gaya cPanel, ttyd on-demand), Cron Jobs `/cron` (form 5 field + common settings + PHP example + tabel + edit/delete; fallback nama dari command), Track DNS `/track-dns` (lookup A/AAAA/MX/NS/CNAME/TXT + Trace Route via traceroute/tracepath), Indexes `/indexes` (browser folder + mode Inherit/No Indexing/Show Filename Only/Show Filename & Description; tabel `dir_indexes`; Vhost `autoindex` per folder), Error Pages `/error-pages` (Step 1 pilih domain, Step 2 common/all HTTP code + editor), Apache Handlers `/apache-handlers` (form + user-defined JSON `/srv/fpanel/var/apache-handlers.json` + system list, jujur CGI tidak dieksekusi nginx), MIME Types `/mime-types` (Create, user-defined + delete, system list).
- **Sidebar kanan dashboard** (`layout/infocard.php`): kartu **General Information** (Current User, Primary Domain, SSL Certificate Active/View SSL Certificate, Shared IP, Home Directory, Last Login IP, Theme, link Server Information) dan **Statistics** (Number of Processes, Physical Memory, Disk, Database Disk Usage, File Usage, PostgreSQL Disk Usage, Bandwidth, Addon/Sub/Alias Domains, Email, FTP, Databases, PostgreSQL DBs, CPU, Entry Processes, IOPS, I/O Usage) dengan angka nyata dari sistem/log. Halaman `/server-info` tabel Item/Detail (Hosting Package, Server Name, FPanel Version, Web Server, Database Version, Architecture, OS, Shared IP, Sendmail, Perl, Kernel).
- **Systemd/install**: salin drop-in FPM + nginx snippet phpPgAdmin ke repo install.
- Test section 29 total **105 PASS / 0 FAIL**; full suite (SKIP_SECTIONS=16) dijalankan ulang setelah semua perubahan.
