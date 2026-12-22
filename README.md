<div align="center">

# 📄 PageCraft PDF — PDF Editor & Converter

**Turn images and text into real PDFs — privately, on your own server.**

[![PHP](https://img.shields.io/badge/PHP-8.1%2B-777BB4?logo=php&logoColor=white)](https://www.php.net/)
[![MySQL](https://img.shields.io/badge/MySQL-8-4479A1?logo=mysql&logoColor=white)](https://www.mysql.com/)
[![Live Demo](https://img.shields.io/badge/Live%20Demo-Open%20in%20browser-2563eb)](https://shubhamgautambagde.github.io/pdf-editor-and-converter/demo/)
[![No Dependencies](https://img.shields.io/badge/Dependencies-None-16a34a)](#-tech-stack)

### 🚀 [Live Demo →](https://shubhamgautambagde.github.io/pdf-editor-and-converter/demo/)

*Convert images and text to genuine PDFs, manage a private library with preview, file info, rename, download and expiry — all in your browser. The full app is core PHP + MySQL with no framework, no Composer and no CDN.*

</div>

---

## ✨ Features

### 🖼️ Converters (real, pure PHP)
- **Image to PDF** — JPEG/PNG/WebP/GIF (whatever the browser can decode); the browser converts each image to JPEG via Canvas (quality slider, reorder/remove), then the server builds a real multi-page PDF in pure PHP (DCTDecode embedding, correct xref table, A4/Letter/fit-to-image, portrait/landscape/auto, margins, title metadata). Direct JPEG upload also works without JavaScript.
- **Text to PDF** — pure-PHP writer, Helvetica core font, word wrap and pagination, title + font size. **Latin-1 only**: characters without a Latin-1 equivalent are transliterated where possible, otherwise dropped, and the count is reported.
- **Guests** can use both converters with page/size limits and an hourly rate limit; guest PDFs download immediately and are not stored.
### 🗄️ Private PDF library
- Upload PDFs to private storage (random names, outside `public/`), browser-native preview, info page (size, structural page-count estimate, metadata title/author when parseable, SHA-256, encrypted-PDF notice), rename, authorized download, delete, configurable expiry with cron cleanup, history + job list.
### 🔐 Platform
- **Accounts** — register/login/logout (`password_hash`, session regeneration, login rate limit), forgot/reset, profile and password change. First registered user is admin (user enable/disable, stats, audit log).
- CSRF on every POST, output escaping, ownership check on every document access, security headers.

## 🛠 Tech Stack

| Layer | Technology |
|---|---|
| Backend | Core PHP 8.1+ (8.3 tested, no framework, no Composer) |
| Database | MySQL 8 via PDO prepared statements (InnoDB / utf8mb4) |
| Demo fallback | SQLite with a clearly labeled DEMO banner when `config/config.php` is absent |
| Frontend | Vanilla HTML/CSS/JS |
| Hosting | cPanel / shared hosting friendly |

## 💰 Pricing (sample — owner-editable)

| Plan | Price | Includes |
|---|---:|---|
| Free | ₹0/month | Guest image/text to PDF, up to 20 pages per file, account history with 30-day expiry |
| Pro | ₹999/month | Up to 50 pages per file, private PDF library, priority limits (owner to define) |
| Team | ₹2,499/month | Everything in Pro; shared workspace is not in this build, owner to define seats |

> Sample pricing in ₹ — the owner sets real prices before launch. **Payment gateway is not connected** in this build; an admin assigns plans manually until the owner connects one. The placeholder brand “PageCraft PDF” can be renamed via `app_name` in config.

## 📦 Installation

### Quick demo (no MySQL needed)

```bash
php -S 127.0.0.1:1831 -t public
```

Without `config/config.php` the app runs in labeled **SQLite demo mode** (`storage/demo.sqlite`). Register the first account — it becomes admin.

### Production (cPanel / shared hosting)

1. Select **PHP 8.1+** with `pdo_mysql`, `mbstring`, `openssl`, `fileinfo`, `zip` and `json`. Create a MySQL database and a least-privilege user.
2. Upload the project and point the domain/subdomain document root at `public/` if possible (the root `.htaccess` routes to `public/` and blocks private directories on Apache; add equivalent rules on Nginx).
3. Open `install.php` and enter your brand and MySQL details — it tests the connection, writes `config/config.php` and creates tables without dropping data. Manual alternative: copy `config/config.example.php` to `config/config.php`, or import `database/schema.sql`.
4. Register in the app — the first user becomes admin. **Delete `public/install.php` afterwards.**
5. Make `storage/private` and `storage/logs` writable by PHP and keep them outside the public root / blocked by `.htaccess`. Cron (hourly is fine): `php scripts/cron.php` deletes expired files, old reset tokens, attempts and usage rows.
6. Enable HTTPS and replace the sample pricing, placeholder privacy/terms and brand before charging anyone.

## 🧪 Demo vs Full App — Honest Limits

| | Browser demo (`demo/`) | Full PHP app |
|---|---|---|
| Image/text to PDF | Real PDFs built in your browser (same structure: xref table, JPEG streams, Helvetica text) | Real PDFs built server-side in pure PHP |
| Library storage | Metadata in your browser; file bytes in tab memory (re-upload after reload) | Private server storage, owner-checked downloads, expiry + cron |
| Merge/split, OCR, PDF-to-Word, editing, signing, compression | Not available — labeled honestly | Not available — needs an owner-integrated PDF engine/API |
| Email / payments | Not connected | Not connected — reset links on-screen in demo mode only; plans are admin-assigned |

Nothing is faked: unconnected services are labeled in the UI and in this README, and sample data is marked as sample.

## 📁 Project Structure

```text
app/bootstrap.php        config, PDO, schema, auth, pure-PHP PDF writer, layout
public/index.php         front controller (?r= routes)
public/install.php       one-time MySQL installer (self-locking)
public/assets/           style.css, app.js (canvas JPEG conversion + reorder)
config/config.example.php  config template (no secrets)
database/schema.sql      MySQL 8 reference schema
storage/private|logs/    private files (contents gitignored)
scripts/cron.php         expiry cleanup
tests/run.php, tests/smoke.sh
demo/index.html          standalone interactive browser demo
```

## 🔐 Security

- No live `config.php`, `.env` or secrets in this repo; `.gitignore` blocks `config/config.php`, `.env*`, SQLite databases, private storage contents and logs.
- Uploads validated by content (`%PDF` header / JPEG signature + `getimagesize`), size caps, random stored names, served only via the owner-checked download route.
- PDO prepared statements everywhere; passwords via `password_hash`; HttpOnly + SameSite=Lax session cookies (+Secure on HTTPS) with ID regeneration.
- Before production: HTTPS/HSTS, real privacy/terms, a mail provider, backups of DB + `storage/private`, and an independent security review for sensitive files.

## 🧪 Tests

```bash
php tests/run.php     # unit/logic tests on temp SQLite (PDF structure, xref offsets, auth, ownership, expiry, rate limit)
bash tests/smoke.sh   # HTTP smoke on port 1831
find . -name '*.php' -exec php -l {} \;
```

The MySQL path uses the same portable SQL as the fully tested SQLite demo; verify against your MySQL server during installation.

## 🗺 Roadmap / Owner Setup

- [ ] Integrate a PDF engine for merge/split/compression (owner choice)
- [ ] Connect email (SMTP/API) for password resets
- [ ] Connect a payment gateway with verified webhooks; replace sample pricing
- [ ] Replace placeholder brand, privacy and terms

---

<div align="center">

**Built by Shubham Bagde** · PageCraft PDF — PDF Editor & Converter

[Live Demo](https://shubhamgautambagde.github.io/pdf-editor-and-converter/demo/)

</div>
