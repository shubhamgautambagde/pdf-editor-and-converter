<?php
declare(strict_types=1);
/* 031 PDF Editor & Converter — core bootstrap.
   Production = MySQL via config/config.php (see config/config.example.php).
   No config file => labelled SQLite DEMO fallback (storage/demo.sqlite).
   Pure-PHP PDF generation (image-to-PDF + text-to-PDF). No framework,
   no Composer, no CDN, no external runtime dependency. */
define('APP_ROOT', dirname(__DIR__));

function app_config(): array {
    static $cfg = null;
    if ($cfg !== null) return $cfg;
    $defaults = [
        'app_name' => 'PageCraft PDF', // generic placeholder brand — owner should rename
        'driver' => 'sqlite', 'sqlite_path' => APP_ROOT . '/storage/demo.sqlite',
        'db_host' => '127.0.0.1', 'db_port' => 3306, 'db_name' => '', 'db_user' => '', 'db_pass' => '',
        'demo_mode' => true, 'base_url' => '', 'mail_from' => '', // email NOT connected
        'storage_private' => APP_ROOT . '/storage/private',
        'max_upload_mb' => 10, 'guest_max_pages' => 20, 'account_max_pages' => 50,
        'guest_hourly_limit' => 20, 'expiry_days' => 30, 'currency' => 'INR',
    ];
    $file = APP_ROOT . '/config/config.php';
    if (is_file($file)) {
        $loaded = require $file;
        if (is_array($loaded)) $defaults = array_merge($defaults, $loaded);
        if (($defaults['driver'] ?? '') === 'mysql') $defaults['demo_mode'] = (bool)($loaded['demo_mode'] ?? false);
    }
    if (getenv('APP_SQLITE_PATH')) { $defaults['driver'] = 'sqlite'; $defaults['sqlite_path'] = getenv('APP_SQLITE_PATH'); $defaults['demo_mode'] = true; }
    if (getenv('APP_STORAGE_PATH')) $defaults['storage_private'] = getenv('APP_STORAGE_PATH');
    if (getenv('APP_DEMO_MODE') !== false) $defaults['demo_mode'] = getenv('APP_DEMO_MODE') === '1';
    return $cfg = $defaults;
}
function cfg(string $k, $d = null) { $c = app_config(); return $c[$k] ?? $d; }
function is_demo(): bool { return (bool)cfg('demo_mode', true); }
function storage_dir(): string {
    $d = (string)cfg('storage_private');
    if (!is_dir($d)) mkdir($d, 0775, true);
    return rtrim($d, '/');
}

function db(): PDO {
    static $pdo = null;
    if ($pdo) return $pdo;
    $c = app_config();
    if (($c['driver'] ?? 'sqlite') === 'mysql') {
        $pdo = new PDO(sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $c['db_host'], (int)$c['db_port'], $c['db_name']), $c['db_user'], $c['db_pass']);
    } else {
        $dir = dirname((string)$c['sqlite_path']);
        if (!is_dir($dir)) mkdir($dir, 0775, true);
        $pdo = new PDO('sqlite:' . $c['sqlite_path']);
        $pdo->exec('PRAGMA foreign_keys=ON');
    }
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    $pdo->setAttribute(PDO::ATTR_EMULATE_PREPARES, false);
    create_tables($pdo);
    return $pdo;
}
function driver(PDO $pdo): string { return (string)$pdo->getAttribute(PDO::ATTR_DRIVER_NAME); }

function create_tables(PDO $pdo): void {
    $my = driver($pdo) === 'mysql';
    $id = $my ? 'INT UNSIGNED AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT';
    $eng = $my ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4' : '';
    $t = [
        "users(id $id, name VARCHAR(120) NOT NULL, email VARCHAR(190) NOT NULL UNIQUE, password_hash VARCHAR(255) NOT NULL, is_admin INT NOT NULL DEFAULT 0, is_active INT NOT NULL DEFAULT 1, created_at VARCHAR(19) NOT NULL, updated_at VARCHAR(19) NOT NULL)",
        "password_resets(id $id, user_id INT NOT NULL, token_hash VARCHAR(64) NOT NULL, expires_at VARCHAR(19) NOT NULL, used_at VARCHAR(19) NULL, created_at VARCHAR(19) NOT NULL)",
        "login_attempts(id $id, email VARCHAR(190) NOT NULL, ip VARCHAR(64) NOT NULL DEFAULT '', success INT NOT NULL DEFAULT 0, created_at VARCHAR(19) NOT NULL)",
        "audit_logs(id $id, actor_id INT NULL, action VARCHAR(80) NOT NULL, detail VARCHAR(255) NOT NULL DEFAULT '', created_at VARCHAR(19) NOT NULL)",
        "documents(id $id, user_id INT NOT NULL, title VARCHAR(200) NOT NULL, original_name VARCHAR(255) NOT NULL DEFAULT '', stored_name VARCHAR(80) NOT NULL, mime VARCHAR(80) NOT NULL DEFAULT 'application/pdf', size_bytes INT NOT NULL DEFAULT 0, sha256 VARCHAR(64) NOT NULL DEFAULT '', page_count INT NULL, meta_title VARCHAR(255) NOT NULL DEFAULT '', meta_author VARCHAR(255) NOT NULL DEFAULT '', source VARCHAR(30) NOT NULL DEFAULT 'upload', status VARCHAR(20) NOT NULL DEFAULT 'ready', expires_at VARCHAR(19) NULL, created_at VARCHAR(19) NOT NULL, updated_at VARCHAR(19) NOT NULL)",
        "jobs(id $id, user_id INT NULL, kind VARCHAR(40) NOT NULL, status VARCHAR(20) NOT NULL DEFAULT 'completed', detail VARCHAR(255) NOT NULL DEFAULT '', document_id INT NULL, created_at VARCHAR(19) NOT NULL)",
        "usage_events(id $id, ip_hash VARCHAR(64) NOT NULL, kind VARCHAR(40) NOT NULL, created_at VARCHAR(19) NOT NULL)",
    ];
    foreach ($t as $sql) $pdo->exec("CREATE TABLE IF NOT EXISTS $sql$eng");
    $idx = [['idx_docs_user','documents','user_id,created_at'],['idx_jobs_user','jobs','user_id,created_at'],
            ['idx_usage_ip','usage_events','ip_hash,created_at'],['idx_audit_created','audit_logs','created_at'],
            ['idx_login_email','login_attempts','email,created_at']];
    foreach ($idx as [$n, $tb, $cols]) {
        if ($my) { $q = $pdo->prepare('SELECT COUNT(*) c FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND INDEX_NAME=?'); $q->execute([$n]); if (!(int)$q->fetch()['c']) $pdo->exec("CREATE INDEX $n ON $tb($cols)"); }
        else $pdo->exec("CREATE INDEX IF NOT EXISTS $n ON $tb($cols)");
    }
}

/* ---------- helpers ---------- */
function now(): string { return gmdate('Y-m-d H:i:s'); }
function now_plus_days(int $d): string { return gmdate('Y-m-d H:i:s', time() + $d * 86400); }
function e($v): string { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
function q(string $sql, array $args = []): PDOStatement { $st = db()->prepare($sql); $st->execute($args); return $st; }
function one(string $sql, array $args = []): ?array { $r = q($sql, $args)->fetch(); return $r ?: null; }
function all_rows(string $sql, array $args = []): array { return q($sql, $args)->fetchAll(); }
function audit(?int $actor, string $action, string $detail = ''): void {
    try { q('INSERT INTO audit_logs(actor_id,action,detail,created_at) VALUES(?,?,?,?)', [$actor, $action, mb_substr($detail, 0, 255), now()]); } catch (Throwable) {}
}
function fmt_bytes(int $n): string {
    if ($n < 1024) return $n . ' B';
    if ($n < 1048576) return round($n / 1024, 1) . ' KB';
    return round($n / 1048576, 2) . ' MB';
}
function client_ip(): string { return (string)($_SERVER['REMOTE_ADDR'] ?? 'cli'); }
function ip_hash(): string { return hash('sha256', client_ip()); }

/* ---------- session / csrf / flash ---------- */
function start_session(): void {
    if (session_status() === PHP_SESSION_ACTIVE) return;
    if (PHP_SAPI === 'cli') { $_SESSION ??= []; return; }
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
    session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'secure' => $https, 'httponly' => true, 'samesite' => 'Lax']);
    session_name('pagecraft_sess');
    session_start();
}
function csrf_token(): string {
    start_session();
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
    return (string)$_SESSION['csrf'];
}
function csrf_field(): string { return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">'; }
function csrf_ok(): bool {
    start_session();
    return isset($_POST['csrf'], $_SESSION['csrf']) && hash_equals((string)$_SESSION['csrf'], (string)$_POST['csrf']);
}
function flash(string $msg, string $type = 'ok'): void { start_session(); $_SESSION['flash'][] = [$type, $msg]; }
function take_flashes(): array { start_session(); $f = $_SESSION['flash'] ?? []; unset($_SESSION['flash']); return $f; }
function redirect(string $route): void { header('Location: ?r=' . $route); exit; }

/* ---------- users / auth ---------- */
function create_user(string $name, string $email, string $password): array {
    $name = trim($name); $email = strtolower(trim($email));
    if (mb_strlen($name) < 2) throw new InvalidArgumentException('Please enter your name.');
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) throw new InvalidArgumentException('Please enter a valid email address.');
    if (strlen($password) < 8) throw new InvalidArgumentException('Password must be at least 8 characters.');
    if (one('SELECT id FROM users WHERE email=?', [$email])) throw new InvalidArgumentException('An account with this email already exists.');
    $isAdmin = ((int)one('SELECT COUNT(*) c FROM users')['c'] === 0) ? 1 : 0; // first user = admin
    q('INSERT INTO users(name,email,password_hash,is_admin,is_active,created_at,updated_at) VALUES(?,?,?,?,1,?,?)',
      [$name, $email, password_hash($password, PASSWORD_DEFAULT), $isAdmin, now(), now()]);
    $u = one('SELECT * FROM users WHERE id=?', [(int)db()->lastInsertId()]);
    audit((int)$u['id'], 'user.register', $email . ($isAdmin ? ' (first user, admin)' : ''));
    return $u;
}
function login_rate_limited(string $email): bool {
    $since = gmdate('Y-m-d H:i:s', time() - 900);
    $c = (int)one('SELECT COUNT(*) c FROM login_attempts WHERE email=? AND success=0 AND created_at>=?', [strtolower(trim($email)), $since])['c'];
    return $c >= 8;
}
function authenticate(string $email, string $password): ?array {
    $email = strtolower(trim($email));
    if (login_rate_limited($email)) throw new RuntimeException('Too many failed login attempts. Please wait 15 minutes and try again.');
    $u = one('SELECT * FROM users WHERE email=?', [$email]);
    $ok = $u && (int)$u['is_active'] === 1 && password_verify($password, (string)$u['password_hash']);
    q('INSERT INTO login_attempts(email,ip,success,created_at) VALUES(?,?,?,?)', [$email, client_ip(), $ok ? 1 : 0, now()]);
    if (!$ok) return null;
    audit((int)$u['id'], 'user.login', $email);
    return $u;
}
function current_user(): ?array {
    start_session();
    if (empty($_SESSION['uid'])) return null;
    $u = one('SELECT * FROM users WHERE id=? AND is_active=1', [(int)$_SESSION['uid']]);
    return $u ?: null;
}
function require_login(): array { $u = current_user(); if (!$u) { flash('Please log in first.', 'err'); redirect('login'); } return $u; }
function require_admin(): array { $u = require_login(); if (!(int)$u['is_admin']) { http_response_code(403); exit('Forbidden — admin only.'); } return $u; }
function create_password_reset(string $email): ?string {
    $u = one('SELECT * FROM users WHERE email=?', [strtolower(trim($email))]);
    if (!$u) return null;
    $token = bin2hex(random_bytes(32));
    q('INSERT INTO password_resets(user_id,token_hash,expires_at,created_at) VALUES(?,?,?,?)',
      [(int)$u['id'], hash('sha256', $token), gmdate('Y-m-d H:i:s', time() + 3600), now()]);
    audit((int)$u['id'], 'user.reset_requested', '');
    return $token;
}
function reset_password_with_token(string $token, string $newPassword): bool {
    if (strlen($newPassword) < 8) throw new InvalidArgumentException('Password must be at least 8 characters.');
    $r = one('SELECT * FROM password_resets WHERE token_hash=? AND used_at IS NULL', [hash('sha256', $token)]);
    if (!$r || strtotime((string)$r['expires_at'] . ' UTC') < time()) return false;
    q('UPDATE users SET password_hash=?,updated_at=? WHERE id=?', [password_hash($newPassword, PASSWORD_DEFAULT), now(), (int)$r['user_id']]);
    q('UPDATE password_resets SET used_at=? WHERE id=?', [now(), (int)$r['id']]);
    audit((int)$r['user_id'], 'user.password_reset', '');
    return true;
}

/* ---------- guest rate limit ---------- */
function guest_usage_count(string $kind): int {
    $since = gmdate('Y-m-d H:i:s', time() - 3600);
    return (int)one('SELECT COUNT(*) c FROM usage_events WHERE ip_hash=? AND kind=? AND created_at>=?', [ip_hash(), $kind, $since])['c'];
}
function guest_rate_ok(string $kind): bool { return guest_usage_count($kind) < (int)cfg('guest_hourly_limit', 20); }
function record_usage(string $kind): void { q('INSERT INTO usage_events(ip_hash,kind,created_at) VALUES(?,?,?)', [ip_hash(), $kind, now()]); }

/* ---------- pure-PHP PDF writer ---------- */
/* Convert UTF-8 text to Latin-1 for the Helvetica core font.
   Returns [latin1_string, dropped_or_replaced_count]. Characters with no
   Latin-1 equivalent are transliterated where possible, else dropped. */
function pdf_latin1(string $s): array {
    $out = @iconv('UTF-8', 'ISO-8859-1//TRANSLIT//IGNORE', $s);
    if ($out === false) $out = preg_replace('/[^\x00-\x7F]/', '', $s);
    $lost = 0;
    foreach (mb_str_split($s, 1, 'UTF-8') as $ch) if (mb_ord($ch, 'UTF-8') > 0xFF) $lost++; // no Latin-1 slot: transliterated or dropped
    return [$out, $lost];
}
function pdf_escape(string $latin1): string {
    return str_replace(['\\', '(', ')', "\r", "\n"], ['\\\\', '\\(', '\\)', ' ', ' '], $latin1);
}
/* Assemble objects (1-indexed bodies) into a PDF with a correct xref table. */
function pdf_assemble(array $objects, int $rootId, ?int $infoId): string {
    $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
    $offsets = [];
    foreach ($objects as $id => $body) {
        $offsets[$id] = strlen($pdf);
        $pdf .= "$id 0 obj\n$body\nendobj\n";
    }
    $count = max(array_keys($objects)) + 1;
    $xrefPos = strlen($pdf);
    $pdf .= "xref\n0 $count\n0000000000 65535 f \n";
    for ($i = 1; $i < $count; $i++) $pdf .= sprintf("%010d 00000 n \n", $offsets[$i] ?? 0);
    $pdf .= "trailer\n<< /Size $count /Root $rootId 0 R" . ($infoId ? " /Info $infoId 0 R" : '') . " >>\nstartxref\n$xrefPos\n%%EOF\n";
    return $pdf;
}
function pdf_info_dict(string $title, string $author = ''): string {
    [$t] = pdf_latin1($title); [$a] = pdf_latin1($author);
    return '<< /Title (' . pdf_escape($t) . ') /Author (' . pdf_escape($a) . ') /Creator (' . pdf_escape((string)cfg('app_name')) . ') /Producer (pure-PHP writer) /CreationDate (D:' . gmdate('YmdHis') . "Z) >>";
}

/* Text -> PDF. Helvetica core font, word wrap, pagination.
   Returns ['pdf'=>bytes,'pages'=>int,'lost_chars'=>int]. Latin-1 only. */
function build_text_pdf(string $title, string $body, int $fontSize = 11): array {
    $fontSize = max(8, min(24, $fontSize));
    $pageW = 595.28; $pageH = 841.89; $margin = 56.0; // A4 points
    $maxChars = max(20, (int)floor(($pageW - 2 * $margin) / ($fontSize * 0.5)));
    $lineH = $fontSize * 1.45;
    $linesPerPage = max(5, (int)floor(($pageH - 2 * $margin - 40) / $lineH));
    $lost = 0;
    $wrap = function (string $text, int $width) use (&$lost): array {
        [$lat, $l] = pdf_latin1($text); $lost += $l;
        $out = [];
        foreach (preg_split('/\r\n|\r|\n/', $lat) as $para) {
            if (trim($para) === '') { $out[] = ''; continue; }
            foreach (explode("\n", wordwrap($para, $width, "\n", true)) as $ln) $out[] = $ln;
        }
        return $out;
    };
    $titleLines = trim($title) !== '' ? $wrap($title, max(20, (int)($maxChars * 0.62))) : [];
    $bodyLines = $wrap($body, $maxChars);
    $pages = [];
    $first = true;
    while ($bodyLines || $first) {
        $cap = $linesPerPage - ($first ? count($titleLines) + 1 : 0);
        $pages[] = array_splice($bodyLines, 0, max(1, $cap));
        $first = false;
        if (!$bodyLines) break;
    }
    $objects = [1 => '<< /Type /Catalog /Pages 2 0 R >>', 3 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>',
                4 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>'];
    $next = 5; $kids = [];
    foreach ($pages as $pi => $lines) {
        $content = '';
        $y = $pageH - $margin;
        if ($pi === 0 && $titleLines) {
            $content .= 'BT /F2 ' . ($fontSize + 7) . ' Tf ' . $margin . ' ' . round($y, 2) . " Td\n";
            foreach ($titleLines as $i => $ln) { if ($i) $content .= '0 -' . round(($fontSize + 7) * 1.3, 2) . " Td\n"; $content .= '(' . pdf_escape($ln) . ") Tj\n"; }
            $content .= "ET\n";
            $y -= count($titleLines) * ($fontSize + 7) * 1.3 + 14;
        }
        $content .= "BT /F1 $fontSize Tf $margin " . round($y, 2) . " Td " . round($lineH, 2) . " TL\n";
        foreach ($lines as $i => $ln) { if ($i) $content .= "T*\n"; if ($ln !== '') $content .= '(' . pdf_escape($ln) . ") Tj\n"; }
        $content .= "ET\n";
        $contentId = $next++; $pageId = $next++;
        $objects[$contentId] = '<< /Length ' . strlen($content) . " >>\nstream\n$content" . 'endstream';
        $objects[$pageId] = "<< /Type /Page /Parent 2 0 R /MediaBox [0 0 $pageW $pageH] /Resources << /Font << /F1 3 0 R /F2 4 0 R >> >> /Contents $contentId 0 R >>";
        $kids[] = "$pageId 0 R";
    }
    $objects[2] = '<< /Type /Pages /Kids [' . implode(' ', $kids) . '] /Count ' . count($kids) . ' >>';
    $infoId = $next;
    $objects[$infoId] = pdf_info_dict($title !== '' ? $title : 'Untitled document');
    ksort($objects);
    return ['pdf' => pdf_assemble($objects, 1, $infoId), 'pages' => count($pages), 'lost_chars' => $lost];
}

/* Validate one JPEG byte string. Returns [width,height] or throws. */
function jpeg_dimensions(string $bytes): array {
    if (strlen($bytes) < 4 || substr($bytes, 0, 2) !== "\xFF\xD8") throw new InvalidArgumentException('Only JPEG images can be embedded by the server. Enable JavaScript so PNG/WebP/GIF are converted to JPEG in your browser first, or upload JPEG files.');
    $info = @getimagesizefromstring($bytes);
    if (!$info || $info[2] !== IMAGETYPE_JPEG) throw new InvalidArgumentException('One of the uploaded files is not a valid JPEG image.');
    return [(int)$info[0], (int)$info[1]];
}

/* Images (JPEG bytes) -> multi-page PDF, DCTDecode embedding.
   $opts: page_size a4|letter|fit, orientation portrait|landscape|auto,
          margin_pt float, title string. Returns ['pdf','pages']. */
function build_image_pdf(array $images, array $opts = []): array {
    if (!$images) throw new InvalidArgumentException('Please add at least one image.');
    $size = in_array($opts['page_size'] ?? 'a4', ['a4', 'letter', 'fit'], true) ? ($opts['page_size'] ?? 'a4') : 'a4';
    $orient = in_array($opts['orientation'] ?? 'portrait', ['portrait', 'landscape', 'auto'], true) ? ($opts['orientation'] ?? 'portrait') : 'portrait';
    $margin = max(0.0, min(144.0, (float)($opts['margin_pt'] ?? 36)));
    $title = (string)($opts['title'] ?? 'Images');
    $base = $size === 'letter' ? [612.0, 792.0] : [595.28, 841.89];
    $objects = [1 => '<< /Type /Catalog /Pages 2 0 R >>'];
    $next = 3; $kids = [];
    foreach ($images as $img) {
        [$iw, $ih] = jpeg_dimensions($img);
        if ($size === 'fit') {
            $scale = min(1.0, 1190.0 / max($iw, $ih)); // cap very large pages
            $pageW = round($iw * 0.75 * $scale + 2 * $margin, 2);
            $pageH = round($ih * 0.75 * $scale + 2 * $margin, 2);
        } else {
            [$pageW, $pageH] = $base;
            $landscape = $orient === 'landscape' || ($orient === 'auto' && $iw > $ih);
            if ($landscape) [$pageW, $pageH] = [$pageH, $pageW];
        }
        $availW = max(10.0, $pageW - 2 * $margin); $availH = max(10.0, $pageH - 2 * $margin);
        $s = min($availW / $iw, $availH / $ih);
        $dw = round($iw * $s, 2); $dh = round($ih * $s, 2);
        $x = round(($pageW - $dw) / 2, 2); $y = round(($pageH - $dh) / 2, 2);
        $imgId = $next++; $contentId = $next++; $pageId = $next++;
        $objects[$imgId] = "<< /Type /XObject /Subtype /Image /Width $iw /Height $ih /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode /Length " . strlen($img) . " >>\nstream\n" . $img . "\nendstream";
        $content = "q $dw 0 0 $dh $x $y cm /Im$imgId Do Q\n";
        $objects[$contentId] = '<< /Length ' . strlen($content) . " >>\nstream\n$content" . 'endstream';
        $objects[$pageId] = "<< /Type /Page /Parent 2 0 R /MediaBox [0 0 $pageW $pageH] /Resources << /XObject << /Im$imgId $imgId 0 R >> >> /Contents $contentId 0 R >>";
        $kids[] = "$pageId 0 R";
    }
    $objects[2] = '<< /Type /Pages /Kids [' . implode(' ', $kids) . '] /Count ' . count($kids) . ' >>';
    $infoId = $next;
    $objects[$infoId] = pdf_info_dict($title);
    ksort($objects);
    return ['pdf' => pdf_assemble($objects, 1, $infoId), 'pages' => count($images)];
}

/* Best-effort structural info for an uploaded PDF (no full parser). */
function pdf_info(string $bytes): array {
    $info = ['is_pdf' => str_starts_with($bytes, '%PDF-'), 'encrypted' => str_contains($bytes, '/Encrypt'),
             'pages' => null, 'title' => '', 'author' => '', 'version' => ''];
    if (!$info['is_pdf']) return $info;
    if (preg_match('/^%PDF-([0-9.]+)/', $bytes, $m)) $info['version'] = $m[1];
    $n = preg_match_all('/\/Type\s*\/Page(?![a-zA-Z])/', $bytes);
    if ($n > 0) $info['pages'] = $n;
    elseif (preg_match_all('/\/Count\s+(\d+)/', $bytes, $mm)) $info['pages'] = max(array_map('intval', $mm[1]));
    foreach (['title' => 'Title', 'author' => 'Author'] as $key => $field) {
        if (preg_match('/\/' . $field . '\s*\(((?:\\\\.|[^\\\\()])*)\)/', $bytes, $m)) {
            $raw = stripcslashes($m[1]);
            $info[$key] = mb_convert_encoding($raw, 'UTF-8', 'ISO-8859-1');
        } elseif (preg_match('/\/' . $field . '\s*<([0-9A-Fa-f\s]+)>/', $bytes, $m)) {
            $hex = preg_replace('/\s+/', '', $m[1]);
            if (strlen($hex) % 2) $hex .= '0';
            $raw = hex2bin($hex);
            if (str_starts_with($raw, "\xFE\xFF")) $info[$key] = mb_convert_encoding(substr($raw, 2), 'UTF-8', 'UTF-16BE');
            else $info[$key] = mb_convert_encoding($raw, 'UTF-8', 'ISO-8859-1');
        }
        $info[$key] = mb_substr(trim($info[$key]), 0, 255);
    }
    return $info;
}
function validate_pdf_bytes(string $bytes, int $maxBytes): array {
    if (strlen($bytes) === 0) throw new InvalidArgumentException('The uploaded file is empty.');
    if (strlen($bytes) > $maxBytes) throw new InvalidArgumentException('File is too large. Maximum is ' . fmt_bytes($maxBytes) . '.');
    $info = pdf_info($bytes);
    if (!$info['is_pdf']) throw new InvalidArgumentException('That file is not a PDF (missing %PDF header).');
    return $info;
}

/* ---------- documents ---------- */
function save_document(int $userId, string $title, string $bytes, string $source, string $originalName = ''): array {
    $info = pdf_info($bytes);
    $stored = bin2hex(random_bytes(20)) . '.pdf';
    if (file_put_contents(storage_dir() . '/' . $stored, $bytes) === false) throw new RuntimeException('Could not store the file. Check storage permissions.');
    $expiry = (int)cfg('expiry_days', 30);
    q('INSERT INTO documents(user_id,title,original_name,stored_name,mime,size_bytes,sha256,page_count,meta_title,meta_author,source,status,expires_at,created_at,updated_at) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
      [$userId, mb_substr($title !== '' ? $title : 'Untitled', 0, 200), mb_substr($originalName, 0, 255), $stored, 'application/pdf',
       strlen($bytes), hash('sha256', $bytes), $info['pages'], $info['title'], $info['author'], $source, 'ready',
       $expiry > 0 ? now_plus_days($expiry) : null, now(), now()]);
    $doc = one('SELECT * FROM documents WHERE id=?', [(int)db()->lastInsertId()]);
    q('INSERT INTO jobs(user_id,kind,status,detail,document_id,created_at) VALUES(?,?,?,?,?,?)',
      [$userId, $source, 'completed', mb_substr($title, 0, 255), (int)$doc['id'], now()]);
    audit($userId, 'document.create', $source . ' #' . $doc['id']);
    return $doc;
}
function get_owned_document(int $id, int $userId): ?array {
    return one('SELECT * FROM documents WHERE id=? AND user_id=?', [$id, $userId]);
}
function document_expired(array $doc): bool {
    return !empty($doc['expires_at']) && strtotime((string)$doc['expires_at'] . ' UTC') < time();
}
function delete_document(array $doc): void {
    $path = storage_dir() . '/' . basename((string)$doc['stored_name']);
    if (is_file($path)) @unlink($path);
    q('DELETE FROM documents WHERE id=?', [(int)$doc['id']]);
    audit((int)$doc['user_id'], 'document.delete', '#' . $doc['id']);
}
function cleanup_expired(): int {
    $rows = all_rows('SELECT * FROM documents WHERE expires_at IS NOT NULL AND expires_at<?', [now()]);
    foreach ($rows as $r) delete_document($r);
    q('DELETE FROM password_resets WHERE expires_at<?', [now()]);
    q('DELETE FROM login_attempts WHERE created_at<?', [gmdate('Y-m-d H:i:s', time() - 7 * 86400)]);
    q('DELETE FROM usage_events WHERE created_at<?', [gmdate('Y-m-d H:i:s', time() - 86400)]);
    return count($rows);
}
function user_stats(int $userId): array {
    $d = one('SELECT COUNT(*) c, COALESCE(SUM(size_bytes),0) bytes, COALESCE(SUM(page_count),0) pages FROM documents WHERE user_id=?', [$userId]);
    $j = one('SELECT COUNT(*) c FROM jobs WHERE user_id=?', [$userId]);
    return ['documents' => (int)$d['c'], 'bytes' => (int)$d['bytes'], 'pages' => (int)$d['pages'], 'jobs' => (int)$j['c']];
}
function safe_download_name(string $title, string $ext): string {
    $n = preg_replace('/[^A-Za-z0-9._-]+/', '-', trim($title));
    $n = trim((string)$n, '-.');
    return ($n !== '' ? mb_substr($n, 0, 80) : 'document') . '.' . $ext;
}

/* ---------- layout ---------- */
function layout_start(string $title): void {
    $u = current_user();
    $name = e(cfg('app_name'));
    echo '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">';
    echo '<title>' . e($title) . ' · ' . $name . '</title><meta name="description" content="Convert images and text to PDF, preview and manage PDFs privately.">';
    echo '<link rel="stylesheet" href="assets/style.css"></head><body>';
    if (is_demo()) echo '<div class="demo-banner">DEMO MODE — SQLite fallback, sample data only. Configure MySQL via <a href="install.php">install.php</a> for production. Email is NOT connected.</div>';
    echo '<header class="site-header"><a class="brand" href="?r=home">' . $name . '</a><nav>';
    echo '<a href="?r=image_pdf">Image to PDF</a><a href="?r=text_pdf">Text to PDF</a><a href="?r=features">Features</a><a href="?r=pricing">Pricing</a><a href="?r=faq">FAQ</a>';
    if ($u) {
        echo '<a href="?r=dashboard">Dashboard</a><a href="?r=history">My PDFs</a><a href="?r=profile">Profile</a>';
        if ((int)$u['is_admin']) echo '<a href="?r=admin">Admin</a>';
        echo '<form method="post" action="?r=logout" class="inline">' . csrf_field() . '<button class="linklike" type="submit">Log out (' . e($u['name']) . ')</button></form>';
    } else echo '<a href="?r=login">Log in</a><a class="btn small" href="?r=register">Create account</a>';
    echo '</nav></header><main class="wrap">';
    foreach (take_flashes() as [$type, $msg]) echo '<div class="flash ' . e($type) . '">' . e($msg) . '</div>';
}
function layout_end(): void {
    echo '</main><footer class="site-footer"><span>' . e(cfg('app_name')) . ' — placeholder brand, owner to rename.</span>'
       . '<nav><a href="?r=privacy">Privacy</a><a href="?r=terms">Terms</a><a href="?r=faq">Help / FAQ</a></nav></footer>'
       . '<script src="assets/app.js" defer></script></body></html>';
}
function supported_table(): string {
    $rows = [
        ['Image to PDF (JPEG/PNG/WebP/GIF)', 'Supported', 'Browser converts each image to JPEG; server builds a real multi-page PDF. Direct JPEG upload also works without JavaScript.'],
        ['Text to PDF', 'Supported', 'Pure-PHP writer, Helvetica, word wrap + pagination. Latin-1 characters only — others are transliterated/dropped with a notice.'],
        ['PDF upload, preview, info, rename, download, delete, expiry', 'Supported', 'Private storage, browser-native preview, structural page-count estimate + metadata when parseable.'],
        ['Merge / split PDFs', 'NOT available in this build', 'Needs an owner-integrated PDF engine. Not faked.'],
        ['PDF to Word / Excel, OCR', 'NOT available in this build', 'Needs an owner-integrated conversion/OCR engine or API.'],
        ['Edit existing PDF text, annotate, sign', 'NOT available in this build', 'Needs an owner-integrated PDF editor engine.'],
        ['PDF compression', 'NOT available in this build', 'Needs an owner-integrated PDF engine.'],
        ['Email delivery / password-reset email', 'NOT connected', 'No mail service configured. Reset links are shown on-screen in demo mode only.'],
        ['Payments', 'NOT connected', 'Pricing shown is SAMPLE only; no checkout.'],
    ];
    $h = '<div class="table-scroll"><table><thead><tr><th>Capability</th><th>Status</th><th>Notes</th></tr></thead><tbody>';
    foreach ($rows as $r) $h .= '<tr><td>' . e($r[0]) . '</td><td><span class="badge ' . (str_starts_with($r[1], 'Supported') ? 'ok' : 'warn') . '">' . e($r[1]) . '</span></td><td>' . e($r[2]) . '</td></tr>';
    return $h . '</tbody></table></div>';
}
function sample_plans(): array {
    return [
        ['Free (sample)', 0, ['Guest image/text to PDF', 'Up to ' . (int)cfg('guest_max_pages') . ' pages per file', 'Account history with ' . (int)cfg('expiry_days') . '-day expiry']],
        ['Pro (sample)', 999, ['Up to ' . (int)cfg('account_max_pages') . ' pages per file', 'Private PDF library', 'Priority limits (owner to define)']],
        ['Team (sample)', 2499, ['Everything in Pro', 'Shared workspace (not in this build)', 'Owner to define seats']],
    ];
}
