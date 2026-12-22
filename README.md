<div align="center">

# ✍️ SignTrail — Digital Signature Platform

**Send documents for a simple electronic signature with a tamper-evident, hash-chained audit trail and a completion certificate.**

[![PHP](https://img.shields.io/badge/PHP-8.3%2B-777BB4?logo=php&logoColor=white)](https://www.php.net/)
[![MySQL](https://img.shields.io/badge/MySQL-8-4479A1?logo=mysql&logoColor=white)](https://www.mysql.com/)
[![Live Demo](https://img.shields.io/badge/Live%20Demo-Open%20in%20browser-14b8a6)](https://shubhamgautambagde.github.io/digital-signature-platform/demo/)

### 🚀 [Live Demo →](https://shubhamgautambagde.github.io/digital-signature-platform/demo/)

*Interactive browser demo — every tool works client-side with clearly labeled sample data and honest simulations where a server is required. The full app is Core PHP + MySQL for your own hosting.*

</div>

---

> ## ⚠️ Legal status — read first
> This is a **simple electronic signature** workflow. It is **NOT** a legally certified Digital Signature Certificate (DSC), **NOT** Aadhaar eSign, and **NOT** a qualified e-signature. **No licensed e-sign provider is connected**, and **no claim of legal enforceability is made**. For regulated or high-value signing, integrate a licensed/authorized e-sign provider and take legal advice for your jurisdiction. Signatures are **not embedded into the original document** — the deliverable is a package: original file + completion certificate + audit trail.

## ✨ Features

- **Envelopes** — upload PDF/PNG/JPG/TXT (≤10 MB, private storage, SHA-256 of the original recorded), 1–20 signers, sequential or parallel order, expiry, reminder note
- **Invite links** — 256-bit random token per signer, only the SHA-256 hash stored, expiry, single-use after signing, regenerable (the old link dies)
- **Signer flow (no account)** — document preview, explicit versioned consent (recorded), typed name must match the invite, sign by drawing, typing (script-style rendering), or uploading a signature image
- **Hash-chained audit trail** — created / invited / viewed / consented / signed / completed / declined / expired / voided events, each SHA-256 chained to the previous (genesis = document hash); verification recomputes the chain and re-hashes the document
- **Decline with reason, sender void/revoke, expiry** via cron and on-access checks
- **Completion certificate PDF** generated in pure PHP (hashes, signers, UTC timestamps, consent, audit summary, embedded JPEG signatures) plus a signed-package ZIP
- **Public verification page** — envelope ID + document SHA-256 → status and chain validity, without exposing the document
- **Admin** — user toggle, envelope void moderation, audit log

### 🛡️ Platform (all apps in this series)
- **Auth** — register/login/logout with `password_hash`, session rotation, login rate limiting; the first registered user becomes admin
- **Admin panel** — user management, moderation, plans, and an audit log
- Landing / features / pricing (sample) / FAQ pages; privacy and terms are placeholders marked for owner review
- **No framework, no Composer, no CDN** — Core PHP, PDO prepared statements, CSRF on all POSTs, output escaping, vanilla CSS/JS

## 🛠 Tech Stack

| Layer | Technology |
|---|---|
| Backend | Core PHP 8.3 (8.1+ works), no framework, no Composer |
| Database | MySQL 8 via PDO prepared statements (InnoDB / utf8mb4) |
| Demo fallback | Labeled SQLite demo when `config/config.php` is absent |
| Frontend | Vanilla HTML/CSS/JS (no CDN) |
| Hosting | cPanel / shared hosting friendly |

## 💰 Pricing (sample — owner-editable)

| Plan | Price | Includes |
|---|---:|---|
| Free (sample) | ₹0/month | 5 envelopes/month |
| Team (sample) | ₹999/month | 100 envelopes/month |
| Business (sample) | ₹2,999/month | 500 envelopes/month |

> Sample pricing only. **No payment gateway is connected** — nothing can be purchased online in this build; an admin assigns plans manually until the owner connects a gateway and sets real prices.

## 📦 Installation

### Quick demo (no MySQL needed)

```bash
php -S localhost:1831 -t public
```

Without `config/config.php` the app runs a clearly bannered **SQLite demo** with sample data. Register the first account to become admin.

### Production (cPanel / shared hosting)

1. Select **PHP 8.3+** with `pdo_mysql`, `openssl`, `mbstring`, `fileinfo` (plus `zip` where noted below). Create a MySQL database and a least-privilege user.
2. Upload the project; point the domain/subdomain document root at `public/` if possible (the root `.htaccess` is a shared-hosting fallback).
3. Open `public/install.php`, enter the database details, then **delete `public/install.php` afterwards**. Manual alternative: import `database/schema.sql` and copy `config/config.example.php` to `config/config.php` with real credentials (tables also auto-create on boot).
4. Enable HTTPS, register the first account (admin), and replace the sample pricing and privacy/terms placeholders before launch.
5. Requires the PHP `zip` extension for signed-package downloads. Schedule `php scripts/cron.php` hourly to expire due envelopes.

## 🧪 Demo vs Full App — Honest Limits

| | Browser demo (`demo/`) | Full PHP app |
|---|---|---|
| Signing flow + audit chain | Fully working in the browser (sample document) | Stored privately on the server; certificate PDF + ZIP package |
| Email invites/reminders | Simulated — copy the invite link | **Not connected** — the sender shares the link through their own channel |
| OTP / Aadhaar identity verification | Labeled not connected | **Not connected** — never faked |
| Licensed DSC / Aadhaar eSign / qualified e-signature | Not connected | **Not connected** — simple electronic signature only (see legal status) |
| Payments | Not connected | Not connected — sample pricing; an admin assigns plans |

The MySQL path uses the same portable PDO code as the tested SQLite demo; it was not live-tested against a MySQL server in the build environment.

## 📁 Project Structure

```text
.gitignore
.htaccess
README.md
app/bootstrap.php
config/config.example.php
database/schema.sql
demo/index.html
public/assets/app.js
public/assets/style.css
public/index.php
public/install.php
scripts/cron.php
storage/logs/.gitkeep
storage/private/.gitkeep
tests/run.php
tests/smoke.sh
```

## 🔐 Security

- Signer IP addresses are stored only as SHA-256 hashes, never in full
- Invite/reset tokens are stored hash-only; private document storage outside `public/` with random names
- PDO prepared statements, CSRF on all POSTs, output escaping, ownership checks on every record/download
- No live `config.php` or secrets in this repo; `.gitignore` blocks config, SQLite demo DB, private storage, and logs

## 🧪 Tests

`php tests/run.php` — hash chain + tamper detection, token hashing/expiry/single-use/regeneration, state transitions, certificate PDF validity, ZIP contents, public verify, ownership. `bash tests/smoke.sh` — HTTP smoke (register → envelope → signer signs → package/certificate download). Run them before deploying changes; both suites exit non-zero on failure.

## 🗺 Roadmap / Owner Setup

- [ ] Set real pricing and connect a payment gateway with verified webhooks
- [ ] Connect an SMTP sender for password-reset and notification email
- [ ] Replace placeholder brand, privacy, and terms with reviewed text
- [ ] Serve over HTTPS and delete `public/install.php` after installing

---

<div align="center">

**Built by Shubham Bagde** · Pixelio, Nagpur

</div>
