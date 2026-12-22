<?php
declare(strict_types=1);
require dirname(__DIR__) . '/app/bootstrap.php';
start_session();
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
header("Content-Security-Policy: default-src 'self'; img-src 'self' data: blob:; object-src 'self'; frame-src 'self'; style-src 'self'; script-src 'self'");
$r = (string)($_GET['r'] ?? 'home');
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
function post_csrf(): void { if (!csrf_ok()) { http_response_code(419); exit('Invalid or expired form token. Go back and try again.'); } }
function page(string $title, string $html): void { layout_start($title); echo $html; layout_end(); }
function field_errors(Throwable $ex): void { flash($ex->getMessage(), 'err'); }

try {
switch ($r) {

case 'home': {
    $u = current_user();
    $h = '<section class="hero"><h1>Turn images and text into real PDFs — privately.</h1>'
       . '<p>Convert photos and scans to a multi-page PDF, write text into a clean PDF, and keep your PDFs in a private library with preview, expiry and history. No account needed for the tools.</p>'
       . '<p><a class="btn" href="?r=image_pdf">Image to PDF</a> <a class="btn ghost" href="?r=text_pdf">Text to PDF</a>'
       . ($u ? ' <a class="btn ghost" href="?r=upload">Upload a PDF</a>' : ' <a class="btn ghost" href="?r=register">Create free account</a>') . '</p>'
       . '<p class="muted">Guest limit: ' . (int)cfg('guest_max_pages') . ' pages, ' . (int)cfg('max_upload_mb') . ' MB per file. Accounts keep a private history.</p></section>'
       . '<section class="grid3">'
       . '<div class="card"><h2>Image to PDF</h2><p>JPEG, PNG, WebP and GIF images become one PDF. Reorder pages, pick A4 / Letter / fit-to-image, margins and orientation.</p><a href="?r=image_pdf">Open tool →</a></div>'
       . '<div class="card"><h2>Text to PDF</h2><p>Type or paste text and download a paginated PDF with a title. Latin-1 characters; unsupported characters are reported, never silently mangled.</p><a href="?r=text_pdf">Open tool →</a></div>'
       . '<div class="card"><h2>Private PDF library</h2><p>Upload PDFs to preview in your browser, see size, page estimate, metadata and SHA-256, rename, download or delete. Files expire automatically.</p><a href="?r=' . ($u ? 'history' : 'register') . '">' . ($u ? 'My PDFs →' : 'Create account →') . '</a></div>'
       . '</section><section><h2>What this build does — honestly</h2>' . supported_table() . '</section>';
    page('Home', $h);
    break;
}

case 'features': {
    page('Features', '<h1>Features</h1><div class="grid3">'
      . '<div class="card"><h2>Real PDF generation</h2><p>PDFs are built on the server in pure PHP with a correct cross-reference table — not a print-dialog trick.</p></div>'
      . '<div class="card"><h2>Private by default</h2><p>Files live outside the public folder under random names and are served only to their owner through an authorized download route.</p></div>'
      . '<div class="card"><h2>Expiry &amp; history</h2><p>Every saved PDF has a job record and an expiry date (' . (int)cfg('expiry_days') . ' days by default); a cron script cleans up expired files.</p></div></div>'
      . '<h2>Supported vs not supported</h2>' . supported_table());
    break;
}

case 'pricing': {
    $h = '<h1>Pricing</h1><p class="flash warn">SAMPLE pricing only — payments are NOT connected and no checkout exists in this build. The owner must set real prices before launch.</p><div class="grid3">';
    foreach (sample_plans() as [$name, $price, $feats]) {
        $h .= '<div class="card"><h2>' . e($name) . '</h2><p class="price">' . '₹' . number_format($price) . '<span class="muted"> /month (sample)</span></p><ul>';
        foreach ($feats as $f) $h .= '<li>' . e($f) . '</li>';
        $h .= '</ul><a class="btn ghost" href="?r=register">Start free</a></div>';
    }
    page('Pricing (sample)', $h . '</div>');
    break;
}

case 'faq': {
    $qa = [
        ['Do I need an account?', 'No — image-to-PDF and text-to-PDF work as a guest within the page/size limits. An account adds a private library, history and PDF uploads.'],
        ['Which image formats work?', 'JPEG, PNG, WebP and GIF (whatever your browser can decode). Your browser converts each image to JPEG, then the server embeds it in the PDF. Without JavaScript, upload JPEG files directly.'],
        ['Can it merge, split or edit existing PDFs?', 'Not in this build — those need a PDF engine the owner must integrate. The supported/not-supported table on the home page lists exactly what works. Nothing is faked.'],
        ['Why did some characters disappear from my text PDF?', 'The built-in Helvetica core font covers Latin-1. Other characters are transliterated where possible and otherwise dropped; the tool tells you how many were affected.'],
        ['How long are files kept?', 'Saved PDFs expire after ' . (int)cfg('expiry_days') . ' days by default (owner-configurable) and are deleted by the cleanup cron. Guest conversions are downloaded immediately and not stored.'],
        ['Is email connected?', 'No. Password-reset links are shown on-screen in demo mode only and labelled as such.'],
    ];
    $h = '<h1>FAQ</h1>';
    foreach ($qa as [$qq, $aa]) $h .= '<details class="card"><summary>' . e($qq) . '</summary><p>' . e($aa) . '</p></details>';
    page('FAQ', $h);
    break;
}

case 'privacy': case 'terms': {
    $kind = $r === 'privacy' ? 'Privacy policy' : 'Terms of service';
    page($kind, '<h1>' . $kind . '</h1><p class="flash warn">Placeholder — owner review required. This text is not legal advice and must be replaced by the owner before launch.</p>'
      . '<p>Files you save are stored privately, shown only to your account, and deleted at expiry or when you delete them. Guest conversions are not stored. The owner must document data retention, subprocessors, refunds, acceptable use and contact details here.</p>');
    break;
}

case 'register': {
    if ($method === 'POST') {
        post_csrf();
        try {
            $u = create_user((string)($_POST['name'] ?? ''), (string)($_POST['email'] ?? ''), (string)($_POST['password'] ?? ''));
            session_regenerate_id(true); $_SESSION['uid'] = (int)$u['id'];
            flash('Welcome! ' . ((int)$u['is_admin'] ? 'You are the first user, so you are the admin.' : 'Your account is ready.'));
            redirect('dashboard');
        } catch (Throwable $ex) { field_errors($ex); redirect('register'); }
    }
    page('Create account', '<h1>Create account</h1><form method="post" class="form card">' . csrf_field()
      . '<label>Full name<input name="name" required maxlength="120" autocomplete="name"></label>'
      . '<label>Email<input name="email" type="email" required maxlength="190" autocomplete="email"></label>'
      . '<label>Password (min 8 characters)<input name="password" type="password" required minlength="8" autocomplete="new-password"></label>'
      . '<button class="btn" type="submit">Create account</button><p class="muted">The first registered user becomes admin. Email verification is NOT connected in this build.</p></form>');
    break;
}

case 'login': {
    if ($method === 'POST') {
        post_csrf();
        try {
            $u = authenticate((string)($_POST['email'] ?? ''), (string)($_POST['password'] ?? ''));
            if (!$u) { flash('Invalid email or password, or the account is disabled.', 'err'); redirect('login'); }
            session_regenerate_id(true); $_SESSION['uid'] = (int)$u['id'];
            redirect('dashboard');
        } catch (Throwable $ex) { field_errors($ex); redirect('login'); }
    }
    page('Log in', '<h1>Log in</h1><form method="post" class="form card">' . csrf_field()
      . '<label>Email<input name="email" type="email" required autocomplete="email"></label>'
      . '<label>Password<input name="password" type="password" required autocomplete="current-password"></label>'
      . '<button class="btn" type="submit">Log in</button><p><a href="?r=forgot">Forgot password?</a> · <a href="?r=register">Create account</a></p></form>');
    break;
}

case 'logout': {
    if ($method === 'POST') { post_csrf(); $_SESSION = []; session_destroy(); }
    redirect('home');
}

case 'forgot': {
    $extra = '';
    if ($method === 'POST') {
        post_csrf();
        $token = create_password_reset((string)($_POST['email'] ?? ''));
        if (is_demo() && $token) {
            $extra = '<p class="flash warn">DEMO ONLY — email is NOT connected, so the reset link is shown here instead of being emailed: '
                   . '<a href="?r=reset&amp;token=' . e($token) . '">?r=reset&amp;token=' . e($token) . '</a> (valid 1 hour)</p>';
        } else {
            $extra = '<p class="flash ok">If that email has an account, a reset link would be emailed. Email is NOT connected in this build — the owner must configure mail for production.</p>';
        }
    }
    page('Forgot password', '<h1>Forgot password</h1>' . $extra . '<form method="post" class="form card">' . csrf_field()
      . '<label>Email<input name="email" type="email" required autocomplete="email"></label>'
      . '<button class="btn" type="submit">Request reset link</button></form>');
    break;
}

case 'reset': {
    $token = (string)($_GET['token'] ?? $_POST['token'] ?? '');
    if ($method === 'POST') {
        post_csrf();
        try {
            if (reset_password_with_token($token, (string)($_POST['password'] ?? ''))) { flash('Password updated. Please log in.'); redirect('login'); }
            flash('That reset link is invalid or expired.', 'err'); redirect('forgot');
        } catch (Throwable $ex) { field_errors($ex); redirect('reset&token=' . urlencode($token)); }
    }
    page('Reset password', '<h1>Reset password</h1><form method="post" class="form card">' . csrf_field()
      . '<input type="hidden" name="token" value="' . e($token) . '">'
      . '<label>New password (min 8 characters)<input name="password" type="password" required minlength="8" autocomplete="new-password"></label>'
      . '<button class="btn" type="submit">Set new password</button></form>');
    break;
}

case 'dashboard': {
    $u = require_login(); $s = user_stats((int)$u['id']);
    $recent = all_rows('SELECT * FROM documents WHERE user_id=? ORDER BY id DESC LIMIT 5', [(int)$u['id']]);
    $h = '<h1>Dashboard</h1><div class="grid3">'
       . '<div class="card stat"><span>' . $s['documents'] . '</span>Saved PDFs</div>'
       . '<div class="card stat"><span>' . $s['pages'] . '</span>Total pages (est.)</div>'
       . '<div class="card stat"><span>' . e(fmt_bytes($s['bytes'])) . '</span>Storage used</div></div>'
       . '<p><a class="btn" href="?r=image_pdf">Image to PDF</a> <a class="btn ghost" href="?r=text_pdf">Text to PDF</a> <a class="btn ghost" href="?r=upload">Upload PDF</a> <a class="btn ghost" href="?r=history">History (' . $s['jobs'] . ' jobs)</a></p>'
       . '<h2>Recent PDFs</h2>';
    if (!$recent) $h .= '<p class="muted">Nothing saved yet. Convert an image or upload a PDF to get started.</p>';
    else {
        $h .= '<div class="table-scroll"><table><thead><tr><th>Title</th><th>Source</th><th>Size</th><th>Pages</th><th>Created (UTC)</th><th></th></tr></thead><tbody>';
        foreach ($recent as $d) $h .= '<tr><td>' . e($d['title']) . '</td><td>' . e($d['source']) . '</td><td>' . e(fmt_bytes((int)$d['size_bytes'])) . '</td><td>' . e($d['page_count'] ?? '—') . '</td><td>' . e($d['created_at']) . '</td><td><a href="?r=document&amp;id=' . (int)$d['id'] . '">Open</a></td></tr>';
        $h .= '</tbody></table></div>';
    }
    page('Dashboard', $h);
    break;
}

case 'profile': {
    $u = require_login();
    if ($method === 'POST') {
        post_csrf();
        try {
            if (($_POST['action'] ?? '') === 'password') {
                if (!password_verify((string)($_POST['current'] ?? ''), (string)$u['password_hash'])) throw new InvalidArgumentException('Current password is incorrect.');
                if (strlen((string)($_POST['password'] ?? '')) < 8) throw new InvalidArgumentException('New password must be at least 8 characters.');
                q('UPDATE users SET password_hash=?,updated_at=? WHERE id=?', [password_hash((string)$_POST['password'], PASSWORD_DEFAULT), now(), (int)$u['id']]);
                audit((int)$u['id'], 'user.password_change', '');
                flash('Password changed.');
            } else {
                $name = trim((string)($_POST['name'] ?? ''));
                if (mb_strlen($name) < 2) throw new InvalidArgumentException('Please enter your name.');
                q('UPDATE users SET name=?,updated_at=? WHERE id=?', [$name, now(), (int)$u['id']]);
                flash('Profile updated.');
            }
        } catch (Throwable $ex) { field_errors($ex); }
        redirect('profile');
    }
    page('Profile', '<h1>Profile</h1><form method="post" class="form card">' . csrf_field()
      . '<label>Full name<input name="name" required maxlength="120" value="' . e($u['name']) . '"></label>'
      . '<label>Email<input value="' . e($u['email']) . '" disabled></label>'
      . '<p class="muted">Role: ' . ((int)$u['is_admin'] ? 'Admin' : 'User') . ' · Member since ' . e($u['created_at']) . ' UTC</p>'
      . '<button class="btn" type="submit">Save profile</button></form>'
      . '<form method="post" class="form card">' . csrf_field() . '<input type="hidden" name="action" value="password">'
      . '<h2>Change password</h2><label>Current password<input name="current" type="password" required autocomplete="current-password"></label>'
      . '<label>New password<input name="password" type="password" required minlength="8" autocomplete="new-password"></label>'
      . '<button class="btn" type="submit">Change password</button></form>');
    break;
}

/* ----- core tools ----- */
case 'image_pdf': {
    $u = current_user();
    if ($method === 'POST') {
        post_csrf();
        try {
            if (!$u && !guest_rate_ok('image_pdf')) throw new RuntimeException('Guest hourly limit reached. Create a free account or try later.');
            $maxPages = $u ? (int)cfg('account_max_pages') : (int)cfg('guest_max_pages');
            $maxBytes = (int)cfg('max_upload_mb') * 1048576;
            $files = $_FILES['images'] ?? null;
            if (!$files || !is_array($files['tmp_name'] ?? null)) throw new InvalidArgumentException('Please choose at least one image.');
            $images = []; $total = 0;
            foreach ($files['tmp_name'] as $i => $tmp) {
                if (($files['error'][$i] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) continue;
                $bytes = file_get_contents($tmp);
                if ($bytes === false) throw new InvalidArgumentException('Could not read an uploaded image.');
                $total += strlen($bytes);
                if ($total > $maxBytes) throw new InvalidArgumentException('Total upload exceeds ' . (int)cfg('max_upload_mb') . ' MB.');
                jpeg_dimensions($bytes); // throws with guidance for non-JPEG
                $images[] = $bytes;
            }
            if (!$images) throw new InvalidArgumentException('Please choose at least one image.');
            if (count($images) > $maxPages) throw new InvalidArgumentException("Too many images: limit is $maxPages pages" . ($u ? '.' : ' for guests — create an account for more.'));
            $title = trim((string)($_POST['title'] ?? '')) ?: 'Images to PDF';
            $result = build_image_pdf($images, [
                'page_size' => (string)($_POST['page_size'] ?? 'a4'),
                'orientation' => (string)($_POST['orientation'] ?? 'portrait'),
                'margin_pt' => (float)($_POST['margin'] ?? 36), 'title' => $title,
            ]);
            if ($u) {
                $doc = save_document((int)$u['id'], $title, $result['pdf'], 'image_pdf', count($images) . ' image(s)');
                flash('PDF created with ' . $result['pages'] . ' page(s) and saved to your library.');
                redirect('document&id=' . (int)$doc['id']);
            }
            record_usage('image_pdf');
            header('Content-Type: application/pdf');
            header('Content-Disposition: attachment; filename="' . safe_download_name($title, 'pdf') . '"');
            header('Content-Length: ' . strlen($result['pdf']));
            echo $result['pdf']; exit;
        } catch (Throwable $ex) { field_errors($ex); redirect('image_pdf'); }
    }
    $h = '<h1>Image to PDF</h1><p>Add JPEG, PNG, WebP or GIF images. Your browser converts each to JPEG, then the server builds the PDF. '
       . ($u ? 'The result is saved to your private library.' : 'As a guest the PDF downloads immediately and is not stored — <a href="?r=register">create an account</a> to keep history.')
       . ' Limit: ' . ($u ? (int)cfg('account_max_pages') : (int)cfg('guest_max_pages')) . ' pages, ' . (int)cfg('max_upload_mb') . ' MB total.</p>'
       . '<form method="post" enctype="multipart/form-data" class="form card" id="image-pdf-form">' . csrf_field()
       . '<label>PDF title<input name="title" maxlength="200" placeholder="My document"></label>'
       . '<label>Images<input type="file" id="image-input" name="images[]" accept="image/jpeg,image/png,image/webp,image/gif" multiple required></label>'
       . '<div id="image-list" aria-live="polite"></div>'
       . '<div class="row"><label>Page size<select name="page_size"><option value="a4">A4</option><option value="letter">Letter</option><option value="fit">Fit to image</option></select></label>'
       . '<label>Orientation<select name="orientation"><option value="portrait">Portrait</option><option value="landscape">Landscape</option><option value="auto">Auto (per image)</option></select></label>'
       . '<label>Margin<select name="margin"><option value="0">None</option><option value="18">Small</option><option value="36" selected>Medium</option><option value="72">Large</option></select></label></div>'
       . '<label>JPEG quality (browser conversion)<input type="range" id="jpeg-quality" min="40" max="100" value="88"> <span id="jpeg-quality-val">88</span></label>'
       . '<button class="btn" type="submit">Create PDF</button>'
       . '<p class="muted">No JavaScript? Upload JPEG files directly — the server embeds them as-is. PNG/WebP/GIF need JavaScript for browser conversion.</p></form>';
    page('Image to PDF', $h);
    break;
}

case 'text_pdf': {
    $u = current_user();
    if ($method === 'POST') {
        post_csrf();
        try {
            if (!$u && !guest_rate_ok('text_pdf')) throw new RuntimeException('Guest hourly limit reached. Create a free account or try later.');
            $title = trim((string)($_POST['title'] ?? ''));
            $body = (string)($_POST['body'] ?? '');
            if (trim($body) === '') throw new InvalidArgumentException('Please enter some text.');
            if (strlen($body) > 200000) throw new InvalidArgumentException('Text is too long (200,000 characters max).');
            $result = build_text_pdf($title, $body, (int)($_POST['font_size'] ?? 11));
            $maxPages = $u ? (int)cfg('account_max_pages') : (int)cfg('guest_max_pages');
            if ($result['pages'] > $maxPages) throw new InvalidArgumentException("That text makes {$result['pages']} pages; the limit is $maxPages" . ($u ? '.' : ' for guests.'));
            $note = $result['lost_chars'] > 0 ? ' Note: ' . $result['lost_chars'] . ' character(s) had no Latin-1 equivalent and were transliterated or dropped.' : '';
            if ($u) {
                $doc = save_document((int)$u['id'], $title ?: 'Text document', $result['pdf'], 'text_pdf', '');
                flash('PDF created (' . $result['pages'] . ' page(s)).' . $note);
                redirect('document&id=' . (int)$doc['id']);
            }
            record_usage('text_pdf');
            if ($note) header('X-Pdf-Note: ' . $result['lost_chars'] . ' characters transliterated or dropped (Latin-1 font)');
            header('Content-Type: application/pdf');
            header('Content-Disposition: attachment; filename="' . safe_download_name($title ?: 'text-document', 'pdf') . '"');
            header('Content-Length: ' . strlen($result['pdf']));
            echo $result['pdf']; exit;
        } catch (Throwable $ex) { field_errors($ex); redirect('text_pdf'); }
    }
    page('Text to PDF', '<h1>Text to PDF</h1><p>Type or paste text; you get a paginated A4 PDF. '
      . ($u ? 'Saved to your library.' : 'Guest PDFs download immediately and are not stored.')
      . ' The built-in Helvetica font covers Latin-1 — other characters are transliterated or dropped and reported.</p>'
      . '<form method="post" class="form card">' . csrf_field()
      . '<label>Title<input name="title" maxlength="200" placeholder="Document title"></label>'
      . '<label>Text<textarea name="body" rows="14" required maxlength="200000" placeholder="Write or paste your text here…"></textarea></label>'
      . '<label>Font size<select name="font_size"><option value="10">10 pt</option><option value="11" selected>11 pt</option><option value="12">12 pt</option><option value="14">14 pt</option></select></label>'
      . '<button class="btn" type="submit">Create PDF</button></form>');
    break;
}

case 'upload': {
    $u = require_login();
    if ($method === 'POST') {
        post_csrf();
        try {
            $f = $_FILES['pdf'] ?? null;
            if (!$f || ($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) throw new InvalidArgumentException('Please choose a PDF file.');
            $bytes = file_get_contents($f['tmp_name']);
            if ($bytes === false) throw new InvalidArgumentException('Could not read the uploaded file.');
            $info = validate_pdf_bytes($bytes, (int)cfg('max_upload_mb') * 1048576);
            $title = trim((string)($_POST['title'] ?? '')) ?: ($info['title'] ?: pathinfo((string)$f['name'], PATHINFO_FILENAME));
            $doc = save_document((int)$u['id'], $title, $bytes, 'upload', (string)$f['name']);
            flash('PDF uploaded.' . ($info['encrypted'] ? ' Note: this PDF appears to be encrypted/password-protected; preview may ask for its password.' : ''));
            redirect('document&id=' . (int)$doc['id']);
        } catch (Throwable $ex) { field_errors($ex); redirect('upload'); }
    }
    page('Upload PDF', '<h1>Upload a PDF</h1><p>Stored privately under a random name, only visible to your account, expires after ' . (int)cfg('expiry_days') . ' days. Max ' . (int)cfg('max_upload_mb') . ' MB.</p>'
      . '<form method="post" enctype="multipart/form-data" class="form card">' . csrf_field()
      . '<label>Title (optional)<input name="title" maxlength="200"></label>'
      . '<label>PDF file<input type="file" name="pdf" accept="application/pdf,.pdf" required></label>'
      . '<button class="btn" type="submit">Upload</button></form>');
    break;
}

case 'history': {
    $u = require_login();
    $src = (string)($_GET['source'] ?? '');
    $docs = in_array($src, ['upload', 'image_pdf', 'text_pdf'], true)
        ? all_rows('SELECT * FROM documents WHERE user_id=? AND source=? ORDER BY id DESC LIMIT 100', [(int)$u['id'], $src])
        : all_rows('SELECT * FROM documents WHERE user_id=? ORDER BY id DESC LIMIT 100', [(int)$u['id']]);
    $jobs = all_rows('SELECT * FROM jobs WHERE user_id=? ORDER BY id DESC LIMIT 20', [(int)$u['id']]);
    $h = '<h1>My PDFs &amp; history</h1><p><a class="btn" href="?r=upload">Upload PDF</a> <a class="btn ghost" href="?r=image_pdf">Image to PDF</a> <a class="btn ghost" href="?r=text_pdf">Text to PDF</a></p>'
       . '<form method="get" class="row"><input type="hidden" name="r" value="history"><label>Filter by source<select name="source">'
       . '<option value="">All</option>' . implode('', array_map(fn($s) => '<option value="' . $s . '"' . ($src === $s ? ' selected' : '') . '>' . $s . '</option>', ['upload', 'image_pdf', 'text_pdf']))
       . '</select></label><button class="btn ghost" type="submit">Filter</button></form>';
    if (!$docs) $h .= '<p class="muted">No PDFs yet.</p>';
    else {
        $h .= '<div class="table-scroll"><table><thead><tr><th>Title</th><th>Source</th><th>Status</th><th>Size</th><th>Pages</th><th>Expires (UTC)</th><th></th></tr></thead><tbody>';
        foreach ($docs as $d) $h .= '<tr><td>' . e($d['title']) . '</td><td>' . e($d['source']) . '</td><td>' . (document_expired($d) ? '<span class="badge warn">expired</span>' : '<span class="badge ok">ready</span>') . '</td><td>' . e(fmt_bytes((int)$d['size_bytes'])) . '</td><td>' . e($d['page_count'] ?? '—') . '</td><td>' . e($d['expires_at'] ?? 'never') . '</td><td><a href="?r=document&amp;id=' . (int)$d['id'] . '">Open</a></td></tr>';
        $h .= '</tbody></table></div>';
    }
    $h .= '<h2>Recent jobs</h2>';
    if (!$jobs) $h .= '<p class="muted">No jobs yet.</p>';
    else {
        $h .= '<div class="table-scroll"><table><thead><tr><th>Job</th><th>Status</th><th>Detail</th><th>When (UTC)</th></tr></thead><tbody>';
        foreach ($jobs as $j) $h .= '<tr><td>' . e($j['kind']) . '</td><td>' . e($j['status']) . '</td><td>' . e($j['detail']) . '</td><td>' . e($j['created_at']) . '</td></tr>';
        $h .= '</tbody></table></div>';
    }
    page('My PDFs', $h);
    break;
}

case 'document': {
    $u = require_login();
    $doc = get_owned_document((int)($_GET['id'] ?? 0), (int)$u['id']);
    if (!$doc) { http_response_code(404); page('Not found', '<h1>Not found</h1><p>That PDF does not exist or is not yours.</p>'); break; }
    $expired = document_expired($doc);
    $h = '<h1>' . e($doc['title']) . '</h1>';
    if ($expired) $h .= '<p class="flash err">This file has expired and will be removed by cleanup. Downloads are disabled.</p>';
    else $h .= '<object class="pdf-preview" data="?r=download&amp;id=' . (int)$doc['id'] . '&amp;inline=1" type="application/pdf"><p>Your browser cannot preview PDFs inline. <a href="?r=download&amp;id=' . (int)$doc['id'] . '">Download it instead</a>.</p></object>';
    $h .= '<div class="table-scroll"><table><tbody>'
        . '<tr><th>Source</th><td>' . e($doc['source']) . '</td></tr>'
        . '<tr><th>Original name</th><td>' . e($doc['original_name'] ?: '—') . '</td></tr>'
        . '<tr><th>Size</th><td>' . e(fmt_bytes((int)$doc['size_bytes'])) . ' (' . number_format((int)$doc['size_bytes']) . ' bytes)</td></tr>'
        . '<tr><th>Pages (structural estimate)</th><td>' . e($doc['page_count'] ?? 'unknown') . '</td></tr>'
        . '<tr><th>Metadata title</th><td>' . e($doc['meta_title'] ?: '—') . '</td></tr>'
        . '<tr><th>Metadata author</th><td>' . e($doc['meta_author'] ?: '—') . '</td></tr>'
        . '<tr><th>SHA-256</th><td><code>' . e($doc['sha256']) . '</code></td></tr>'
        . '<tr><th>Created (UTC)</th><td>' . e($doc['created_at']) . '</td></tr>'
        . '<tr><th>Expires (UTC)</th><td>' . e($doc['expires_at'] ?? 'never') . '</td></tr></tbody></table></div>'
        . '<p>' . ($expired ? '' : '<a class="btn" href="?r=download&amp;id=' . (int)$doc['id'] . '">Download PDF</a> ')
        . '<a class="btn ghost" href="?r=history">Back to history</a></p>'
        . '<form method="post" action="?r=rename" class="form card">' . csrf_field()
        . '<input type="hidden" name="id" value="' . (int)$doc['id'] . '"><label>Rename<input name="title" maxlength="200" value="' . e($doc['title']) . '" required></label>'
        . '<button class="btn ghost" type="submit">Rename</button></form>'
        . '<form method="post" action="?r=delete" class="form card" data-confirm="Delete this PDF permanently?">' . csrf_field()
        . '<input type="hidden" name="id" value="' . (int)$doc['id'] . '"><button class="btn danger" type="submit">Delete permanently</button></form>';
    page('PDF details', $h);
    break;
}

case 'download': {
    $u = require_login();
    $doc = get_owned_document((int)($_GET['id'] ?? 0), (int)$u['id']);
    if (!$doc) { http_response_code(404); exit('Not found.'); }
    if (document_expired($doc)) { http_response_code(410); exit('This file has expired.'); }
    $path = storage_dir() . '/' . basename((string)$doc['stored_name']);
    if (!is_file($path)) { http_response_code(404); exit('File missing from storage.'); }
    $inline = ($_GET['inline'] ?? '') === '1';
    header('Content-Type: application/pdf');
    header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment') . '; filename="' . safe_download_name((string)$doc['title'], 'pdf') . '"');
    header('Content-Length: ' . filesize($path));
    readfile($path); exit;
}

case 'rename': {
    $u = require_login(); post_csrf();
    $doc = get_owned_document((int)($_POST['id'] ?? 0), (int)$u['id']);
    if (!$doc) { http_response_code(404); exit('Not found.'); }
    $title = trim((string)($_POST['title'] ?? ''));
    if ($title === '') { flash('Title cannot be empty.', 'err'); redirect('document&id=' . (int)$doc['id']); }
    q('UPDATE documents SET title=?,updated_at=? WHERE id=?', [mb_substr($title, 0, 200), now(), (int)$doc['id']]);
    flash('Renamed.');
    redirect('document&id=' . (int)$doc['id']);
}

case 'delete': {
    $u = require_login(); post_csrf();
    $doc = get_owned_document((int)($_POST['id'] ?? 0), (int)$u['id']);
    if (!$doc) { http_response_code(404); exit('Not found.'); }
    delete_document($doc);
    flash('PDF deleted.');
    redirect('history');
}

case 'admin': {
    $u = require_admin();
    if ($method === 'POST') {
        post_csrf();
        $target = one('SELECT * FROM users WHERE id=?', [(int)($_POST['user_id'] ?? 0)]);
        if ($target && (int)$target['id'] !== (int)$u['id']) {
            $new = (int)$target['is_active'] ? 0 : 1;
            q('UPDATE users SET is_active=?,updated_at=? WHERE id=?', [$new, now(), (int)$target['id']]);
            audit((int)$u['id'], 'admin.user_' . ($new ? 'enable' : 'disable'), (string)$target['email']);
            flash('User ' . ($new ? 'enabled' : 'disabled') . '.');
        } else flash('Cannot change your own account here.', 'err');
        redirect('admin');
    }
    $stats = one('SELECT (SELECT COUNT(*) FROM users) users, (SELECT COUNT(*) FROM documents) docs, (SELECT COALESCE(SUM(size_bytes),0) FROM documents) bytes, (SELECT COUNT(*) FROM jobs) jobs');
    $users = all_rows('SELECT u.*, (SELECT COUNT(*) FROM documents d WHERE d.user_id=u.id) doc_count FROM users u ORDER BY u.id LIMIT 200');
    $logs = all_rows('SELECT * FROM audit_logs ORDER BY id DESC LIMIT 50');
    $h = '<h1>Admin</h1><div class="grid3">'
       . '<div class="card stat"><span>' . (int)$stats['users'] . '</span>Users</div>'
       . '<div class="card stat"><span>' . (int)$stats['docs'] . '</span>Documents (' . e(fmt_bytes((int)$stats['bytes'])) . ')</div>'
       . '<div class="card stat"><span>' . (int)$stats['jobs'] . '</span>Jobs</div></div>'
       . '<p class="muted">Mode: ' . (is_demo() ? 'DEMO (SQLite)' : 'Production (MySQL)') . ' · Email: NOT connected · Payments: NOT connected · Advanced PDF engine: NOT integrated.</p>'
       . '<h2>Users</h2><div class="table-scroll"><table><thead><tr><th>Name</th><th>Email</th><th>Role</th><th>Docs</th><th>Status</th><th></th></tr></thead><tbody>';
    foreach ($users as $x) {
        $h .= '<tr><td>' . e($x['name']) . '</td><td>' . e($x['email']) . '</td><td>' . ((int)$x['is_admin'] ? 'Admin' : 'User') . '</td><td>' . (int)$x['doc_count'] . '</td><td>' . ((int)$x['is_active'] ? 'active' : 'disabled') . '</td><td>';
        if ((int)$x['id'] !== (int)$u['id']) $h .= '<form method="post" class="inline">' . csrf_field() . '<input type="hidden" name="user_id" value="' . (int)$x['id'] . '"><button class="btn small ghost" type="submit">' . ((int)$x['is_active'] ? 'Disable' : 'Enable') . '</button></form>';
        $h .= '</td></tr>';
    }
    $h .= '</tbody></table></div><h2>Audit log (latest 50)</h2><div class="table-scroll"><table><thead><tr><th>When (UTC)</th><th>Actor</th><th>Action</th><th>Detail</th></tr></thead><tbody>';
    foreach ($logs as $l) $h .= '<tr><td>' . e($l['created_at']) . '</td><td>' . e($l['actor_id'] ?? '—') . '</td><td>' . e($l['action']) . '</td><td>' . e($l['detail']) . '</td></tr>';
    page('Admin', $h . '</tbody></table></div>');
    break;
}

default:
    http_response_code(404);
    page('Not found', '<h1>404 — page not found</h1><p><a href="?r=home">Go home</a></p>');
}
} catch (Throwable $ex) {
    error_log('[' . cfg('app_name') . '] ' . $ex->getMessage());
    http_response_code(500);
    page('Error', '<h1>Something went wrong</h1><p>Please try again. The error was logged without exposing details.</p>');
}
