<?php
declare(strict_types=1);
/* Unit/logic tests on a temp SQLite DB. Run: php tests/run.php
   Prints pass/fail counts; exits non-zero on any failure. */
$tmp = sys_get_temp_dir() . '/pdf031_test_' . bin2hex(random_bytes(6));
mkdir($tmp . '/private', 0775, true);
putenv('APP_SQLITE_PATH=' . $tmp . '/test.sqlite');
putenv('APP_STORAGE_PATH=' . $tmp . '/private');
require dirname(__DIR__) . '/app/bootstrap.php';
$_SESSION = [];

$pass = 0; $fail = 0; $failures = [];
function ok(bool $cond, string $name): void {
    global $pass, $fail, $failures;
    if ($cond) { $pass++; echo "PASS  $name\n"; }
    else { $fail++; $failures[] = $name; echo "FAIL  $name\n"; }
}
function throws(callable $fn, string $name): void {
    try { $fn(); ok(false, $name . ' (no exception)'); }
    catch (Throwable) { ok(true, $name); }
}
/* Verify every xref offset points exactly at "N 0 obj". */
function xref_valid(string $pdf): bool {
    if (!preg_match('/startxref\s+(\d+)\s+%%EOF/', $pdf, $m)) return false;
    $pos = (int)$m[1];
    if (substr($pdf, $pos, 4) !== 'xref') return false;
    if (!preg_match('/xref\s+0\s+(\d+)\s+/', substr($pdf, $pos), $m2)) return false;
    $count = (int)$m2[1];
    $lines = explode("\n", substr($pdf, $pos));
    // lines: xref, "0 N", free entry, then one per object
    for ($i = 1; $i < $count; $i++) {
        $entry = $lines[2 + $i] ?? '';
        if (!preg_match('/^(\d{10}) 00000 n/', $entry, $em)) return false;
        if (substr($pdf, (int)$em[1], strlen("$i 0 obj")) !== "$i 0 obj") return false;
    }
    return true;
}

$jpeg = base64_decode('/9j/4AAQSkZJRgABAQAAAQABAAD/2wBDAAgGBgcGBQgHBwcJCQgKDBQNDAsLDBkSEw8UHRofHh0aHBwgJC4nICIsIxwcKDcpLDAxNDQ0Hyc5PTgyPC4zNDL/2wBDAQkJCQwLDBgNDRgyIRwhMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjL/wAARCAAQABgDASIAAhEBAxEB/8QAHwAAAQUBAQEBAQEAAAAAAAAAAAECAwQFBgcICQoL/8QAtRAAAgEDAwIEAwUFBAQAAAF9AQIDAAQRBRIhMUEGE1FhByJxFDKBkaEII0KxwRVS0fAkM2JyggkKFhcYGRolJicoKSo0NTY3ODk6Q0RFRkdISUpTVFVWV1hZWmNkZWZnaGlqc3R1dnd4eXqDhIWGh4iJipKTlJWWl5iZmqKjpKWmp6ipqrKztLW2t7i5usLDxMXGx8jJytLT1NXW19jZ2uHi4+Tl5ufo6erx8vP09fb3+Pn6/8QAHwEAAwEBAQEBAQEBAQAAAAAAAAECAwQFBgcICQoL/8QAtREAAgECBAQDBAcFBAQAAQJ3AAECAxEEBSExBhJBUQdhcRMiMoEIFEKRobHBCSMzUvAVYnLRChYkNOEl8RcYGRolJicoKSo0NTY3ODk6Q0RFRkdISUpTVFVWV1hZWmNkZWZnaGlqc3R1dnd4eXqDhIWGh4iJipKTlJWWl5iZmqKjpKWmp6ipqrKztLW2t7i5usLDxMXGx8jJytLT1NXW19jZ2uHi4+Tl5ufo6erx8vP09fb3+Pn6/9oADAMBAAIRAxEAPwDkKKKK8U/TAooooA//2Q==');
$png  = base64_decode('iVBORw0KGgoAAAANSUhEUgAAABgAAAAQCAYAAAAMJL+VAAAAIUlEQVR4nGOUOyH3n4GGgImWho9aMGrBqAWjFoxaQC0AAJPwAiMraYvTAAAAAElFTkSuQmCC');

/* --- text PDF --- */
$t = build_text_pdf('Hello (World) \\ test', "First line with (parens) and \\ backslash.\n\n" . str_repeat('Lorem ipsum dolor sit amet consectetur adipiscing elit. ', 120));
ok(str_starts_with($t['pdf'], '%PDF-1.4'), 'text PDF has %PDF header');
ok(xref_valid($t['pdf']), 'text PDF xref offsets point at objects');
ok($t['pages'] >= 2, 'long text paginates (' . $t['pages'] . ' pages)');
ok(str_contains($t['pdf'], '/Count ' . $t['pages']), 'text PDF /Count matches pages');
ok(str_contains($t['pdf'], 'Hello \\(World\\) \\\\ test'), 'text escaping of parens/backslash in title metadata');
ok(str_contains($t['pdf'], '/BaseFont /Helvetica'), 'text PDF uses Helvetica core font');
$info = pdf_info($t['pdf']);
ok($info['is_pdf'] && $info['pages'] === $t['pages'], 'pdf_info estimates generated page count');
ok($info['title'] === 'Hello (World) \\ test', 'pdf_info parses title metadata');
$t2 = build_text_pdf('', 'Café — naïve ₹100 हिन्दी');
ok($t2['lost_chars'] > 0, 'non-Latin-1 characters reported as lost/transliterated (' . $t2['lost_chars'] . ')');
ok(xref_valid($t2['pdf']), 'unicode-input text PDF still structurally valid');

/* --- image PDF --- */
[$w, $h] = jpeg_dimensions($jpeg);
ok($w === 24 && $h === 16, 'jpeg_dimensions reads fixture size');
throws(fn() => jpeg_dimensions($png), 'PNG bytes rejected by server JPEG check (browser must convert)');
throws(fn() => build_image_pdf([]), 'empty image list rejected');
$img = build_image_pdf([$jpeg, $jpeg, $jpeg], ['page_size' => 'a4', 'orientation' => 'auto', 'margin_pt' => 36, 'title' => 'Scans']);
ok(str_starts_with($img['pdf'], '%PDF-'), 'image PDF has %PDF header');
ok(xref_valid($img['pdf']), 'image PDF xref offsets point at objects');
ok($img['pages'] === 3 && substr_count($img['pdf'], '/Subtype /Image') === 3, 'image PDF has 3 image XObjects / pages');
ok(substr_count($img['pdf'], '/Filter /DCTDecode') === 3, 'images embedded via DCTDecode');
ok(str_contains($img['pdf'], $jpeg), 'original JPEG bytes embedded verbatim');
ok(pdf_info($img['pdf'])['title'] === 'Scans', 'image PDF title metadata set');
$fit = build_image_pdf([$jpeg], ['page_size' => 'fit', 'margin_pt' => 0]);
ok(xref_valid($fit['pdf']) && str_contains($fit['pdf'], '/MediaBox [0 0 18 12]'), 'fit page size matches image aspect (24x16px -> 18x12pt)');
$land = build_image_pdf([$jpeg], ['page_size' => 'letter', 'orientation' => 'landscape']);
ok(str_contains($land['pdf'], '/MediaBox [0 0 792 612]'), 'letter landscape MediaBox correct');

/* --- pdf info / validation --- */
throws(fn() => validate_pdf_bytes('not a pdf', 1000000), 'non-PDF upload rejected');
throws(fn() => validate_pdf_bytes($t['pdf'], 10), 'oversize PDF rejected');
$fake = "%PDF-1.7\n1 0 obj << /Type /Page >> endobj\n<< /Title (Report) /Author (Ada) >>\n<< /Encrypt 5 0 R >>";
$fi = pdf_info($fake);
ok($fi['version'] === '1.7' && $fi['pages'] === 1 && $fi['title'] === 'Report' && $fi['author'] === 'Ada' && $fi['encrypted'], 'pdf_info parses version/pages/title/author/encrypted');

/* --- users / auth --- */
$admin = create_user('Admin One', 'Admin@Example.com', 'password123');
ok((int)$admin['is_admin'] === 1, 'first registered user is admin');
$user = create_user('User Two', 'user@example.com', 'password456');
ok((int)$user['is_admin'] === 0, 'second user is not admin');
throws(fn() => create_user('Dup', 'user@example.com', 'password789'), 'duplicate email rejected');
throws(fn() => create_user('Short', 'short@example.com', 'abc'), 'short password rejected');
ok(authenticate('user@example.com', 'password456') !== null, 'login with correct password');
ok(authenticate('user@example.com', 'wrong-password') === null, 'login with wrong password rejected');
$token = create_password_reset('user@example.com');
ok(is_string($token) && strlen($token) === 64, 'password reset token issued');
ok(reset_password_with_token($token, 'newpassword1'), 'password reset with token works');
ok(!reset_password_with_token($token, 'anotherpass1'), 'reset token cannot be reused');
ok(authenticate('user@example.com', 'newpassword1') !== null, 'login with reset password');
ok(create_password_reset('nobody@example.com') === null, 'reset for unknown email returns null (no enumeration leak in UI)');

/* --- csrf --- */
$tok = csrf_token();
$_POST['csrf'] = $tok; ok(csrf_ok(), 'valid CSRF token accepted');
$_POST['csrf'] = 'bogus'; ok(!csrf_ok(), 'invalid CSRF token rejected');

/* --- documents / ownership / expiry --- */
$doc = save_document((int)$user['id'], 'My Scans', $img['pdf'], 'image_pdf', '3 image(s)');
ok(is_file(storage_dir() . '/' . $doc['stored_name']), 'saved document exists in private storage');
ok((int)$doc['page_count'] === 3 && strlen((string)$doc['sha256']) === 64, 'document records page count + sha256');
ok(get_owned_document((int)$doc['id'], (int)$user['id']) !== null, 'owner can fetch document');
ok(get_owned_document((int)$doc['id'], (int)$admin['id']) === null, 'other user cannot fetch document (ownership)');
ok(!document_expired($doc), 'fresh document not expired');
q('UPDATE documents SET expires_at=? WHERE id=?', ['2000-01-01 00:00:00', (int)$doc['id']]);
$doc2 = get_owned_document((int)$doc['id'], (int)$user['id']);
ok(document_expired($doc2), 'past expiry detected');
$removed = cleanup_expired();
ok($removed === 1 && get_owned_document((int)$doc['id'], (int)$user['id']) === null, 'cleanup_expired deletes expired document row');
ok(!is_file(storage_dir() . '/' . $doc['stored_name']), 'cleanup_expired deletes expired file');
$stats = user_stats((int)$user['id']);
ok($stats['jobs'] === 1 && $stats['documents'] === 0, 'user stats reflect jobs/documents');
ok(safe_download_name('../../etc/passwd', 'pdf') === 'etc-passwd.pdf', 'download filename sanitized');

/* --- guest rate limit --- */
for ($i = 0; $i < (int)cfg('guest_hourly_limit'); $i++) record_usage('text_pdf');
ok(!guest_rate_ok('text_pdf'), 'guest hourly rate limit enforced');
ok(guest_rate_ok('image_pdf'), 'rate limit is per tool kind');

/* cleanup temp */
foreach (glob($tmp . '/private/*') ?: [] as $f) @unlink($f);
@unlink($tmp . '/test.sqlite'); @rmdir($tmp . '/private'); @rmdir($tmp);

echo "\n$pass passed, $fail failed\n";
exit($fail ? 1 : 0);
