# Deploying to Hostinger

This is a **PHP application**, not a Node or static site. That distinction decides which
Hostinger flow you use, and getting it wrong is not merely inconvenient.

---

## First: use the right import flow

If Hostinger asks for a `package.json`, or offers to *"continue as a static website"*, you
are in the **Node.js / static site importer**. Neither option is right here.

- `package.json` is a Node manifest. This application has no JavaScript build; adding a stub
  file only persuades the wrong importer to proceed.
- **"Continue as a static website" is dangerous.** A static host serves files verbatim
  instead of executing them, so `index.php`, every controller, and `.env` once you create it
  would be downloadable as plain text — database password included.

Use PHP hosting's Git deployment instead:

> hPanel → **Websites** → your domain → **Advanced** → **Git**
> Repository: `https://github.com/nafsinvk/schoo-demo`  ·  Branch: `main`  ·  Path: `public_html`

That screen never mentions `package.json`. If your plan has no Git section, use SSH
(`git clone` into `public_html`) or upload a ZIP through File Manager.

---

## The short version, over SSH

If you have SSH, the whole thing is three commands. Create the database and user in hPanel
first (MySQL users cannot be created over SSH on shared hosting), then:

```bash
cd ~/public_html
git clone https://github.com/nafsinvk/schoo-demo.git .
composer install --no-dev --optimize-autoloader
bash tools/setup-demo.sh          # prompts for the database credentials
```

`tools/setup-demo.sh` writes `.env`, creates the writable directories, imports the demo
database and then checks its own work — PHP version, required extensions, database
connection and branding. It is safe to re-run: an existing `.env` is left alone and an
already-populated database is not re-imported. It also refuses a database name ending in
`_app`, which is the guard against pointing a public demo at the production database.

The rest of this document explains what that script is doing, and covers the case where you
have no SSH.

---

## What Git deployment does not do for you

Pulling the repository is only part of it. Four things are deliberately **not** in the
repository and must exist on the server.

### 1. Dependencies — `vendor/`

`index.php` fails on its first line without `vendor/autoload.php`. Hostinger's Git
deployment does **not** run Composer.

**With SSH** (most Premium plans and above):

```bash
cd ~/domains/demo.schoo.ae/public_html
composer install --no-dev --optimize-autoloader
```

**Without SSH**, either use hPanel's Composer tool if your plan has one, or commit the
dependencies to the repository:

```bash
# run locally, once
composer install --no-dev --optimize-autoloader
sed -i '' '/^\/vendor\/$/d' .gitignore
git add -f vendor && git commit -m "chore: vendor dependencies for hosts without Composer"
git push
```

That adds about 27 MB. It is a normal trade-off on shared hosting: the deployment becomes a
plain file copy, at the cost of having to repeat it whenever a dependency changes.

### 2. Configuration — `.env`

Not in the repository, by design. Create it in `public_html` from `.env.example`.

The application **refuses to start** if any of `DB_HOST`, `DB_NAME`, `DB_USER`, `DB_PASS`,
`MAIL_HOST`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `APP_URL` is missing or empty — including
`DB_PASS`, so a passwordless database user will not do.

```ini
APP_NAME=Schoo
APP_INSTITUTION="Demo School"          # quote anything containing a space
APP_URL=https://demo.schoo.ae/         # keep the trailing slash
DB_HOST=localhost
DB_NAME=u123456789_schoo_demo
DB_USER=u123456789_demo
DB_PASS=...
MAIL_HOST=127.0.0.1                    # see the warning below
MAIL_PORT=1025
MAIL_USERNAME=demo
MAIL_PASSWORD=demo
```

> **Point mail somewhere that goes nowhere.** The application really does send: on
> enrolment, on password reset, on fee reminders. On a public demo that anyone can click
> through, a working SMTP server means real mail to `@example.com` addresses, bounce
> backscatter, and a fair chance of the domain being marked as a spam source. A closed port
> is the safest setting; a mail catcher is the most useful one.

### 3. Database

Create the database and user in hPanel, then import:

> hPanel → **Databases** → **phpMyAdmin** → select the database → **Import** →
> `demo-data/schoo-demo.sql`

The file is about 4 MB. If phpMyAdmin's upload limit rejects it, import over SSH instead:

```bash
mysql -u u123456789_demo -p u123456789_schoo_demo < demo-data/schoo-demo.sql
```

Every account then signs in with **`demo1234`** — `admin1` for the super admin, or any
`@example.com` teacher or parent address visible in the interface.

### 4. Writable directories

```bash
mkdir -p ~/domains/demo.schoo.ae/public_html/logs
mkdir -p ~/domains/demo.schoo.ae/rsc_storage/student_photos
chmod 770 ~/domains/demo.schoo.ae/rsc_storage/student_photos
```

`rsc_storage` sits **beside** `public_html`, not inside it. Student photographs are personal
data and are served through an access-checked controller, never as static files. If that
directory cannot be created the application falls back to `public_html/storage/`, which is
protected by `.htaccess` rules but is a weaker guarantee — so create it properly.

---

## Settings to check in hPanel

| Setting | Value | Why |
|---|---|---|
| PHP version | **8.3** | The code uses 8.x syntax throughout and is tested on 8.3 |
| PHP extensions | `pdo_mysql`, `gd`, `mbstring`, `zip`, `curl` | `gd` resizes student photos; `zip` backs the Excel export |
| `memory_limit` | 256M or more | PDF and Excel generation are the heavy paths |
| `upload_max_filesize` | 8M or more | Photo uploads are capped at 8 MB in the application |
| Document root | `public_html` | `index.php` sits at the repository root |
| SSL | On, with forced HTTPS | Sessions and sign-in should never travel in the clear |

`.htaccess` needs `mod_rewrite`, which Hostinger has on by default. It also sets
`error_log logs/php_error.log`; if your account prefers an absolute path, change that line
to your own `~/domains/<domain>/logs/php_error.log`.

---

## After the first deploy

1. Open `/admin/login` — it should be titled **Schoo**, not show a PHP error.
2. Sign in as `admin1` / `demo1234`.
3. Open **Active Students** — 312 students should list, with `@example.com` addresses.
4. Open a student's fee page and generate a receipt PDF — this exercises dompdf, the logo
   and the writable temp path in one go.
5. Confirm `https://demo.schoo.ae/.env` returns **403**, and that `/app/`, `/vendor/` and
   `/migrations/` return **404**. The `.htaccess` rules cover all of these; verifying takes
   ten seconds and tells you the rules were actually applied.

### If the page is blank or shows a fatal error

| Symptom | Cause |
|---|---|
| *".env file not found"* | Step 2 — `.env` is not in `public_html` |
| *"Missing required environment variable(s)"* | A key is present but empty. `DB_PASS=` counts as missing |
| Blank white page | `vendor/` is absent — step 1 |
| Styles missing, links 404 | Document root is not `public_html`, or `mod_rewrite` is off |
| Logo missing on screen and in PDFs | `public/uploads/logo.png` was not deployed |
| Parent portal shows a PHP fatal about `MPGS_API_URL` | Fixed — the card gateway is optional now. If you see this, the deployment predates that fix: either pull, or set the three `MPGS_*` variables. |
| *"Database connection error"* — but `mysql` on the command line works fine | The credentials are right and something about how the application reads them is not. Two causes, both common: an **unquoted password containing `#`**, which dotenv truncates at the `#` because it reads the rest as a comment; or `DB_HOST=localhost`, where the client finds the unix socket through `my.cnf` and PDO looks for it at `pdo_mysql.default_socket` instead. Run `php tools/diagnose-db.php` — it prints the driver's own message and tries both hosts. `tools/setup-demo.sh` now quotes the password and picks a host PDO can actually reach. |

Errors are never rendered to visitors, by design — read `logs/php_error.log`.

---

## Refreshing the demo later

The demo database drifts as people click through it. To reset:

```bash
mysql -u USER -p DB < demo-data/schoo-demo.sql     # re-import, replacing everything
```

To rebuild the seed from newer production data, see **Demo data** in
[README.md](README.md); `tools/anonymise-demo-data.php` is committed for exactly that.
