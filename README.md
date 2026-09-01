# Schoo — demo deployment

A school management system: enrolment, fees, attendance, admissions, transport, staff and
parent portals. This repository is the **demo build** — the same application as the
production one, with all branding made configurable and a database that carries four years
of realistic history and no personal data at all.

Intended to be deployed at `demo.schoo.ae` and shown to anyone, without a confidentiality
conversation first.

---

## What makes this the demo build

| | |
|---|---|
| **Branding is configuration, not code** | `APP_NAME`, `APP_INSTITUTION`, `APP_DOMAIN` in `.env` drive every page title, e-mail, receipt, PDF and PWA manifest. No institution name appears in a source file. |
| **The data is synthetic but not sparse** | 700 students, 557 families, 8,448 payments, 5,625 attendance records, 1,246 enrolments — real volume and real relationships, with every name, contact detail and identifier replaced. |
| **Nothing personal survives** | See [Demo data](#demo-data) for what is replaced and how it was verified. |

---

## Deploying

**On Hostinger, use PHP hosting's Git deployment — not the Node/static importer.** If it
asks for a `package.json` you are in the wrong flow, and "continue as a static website"
would serve `index.php` and `.env` as downloadable plain text. See **[DEPLOY.md](DEPLOY.md)**
for the full checklist, including the four things Git deployment does not do for you.

---

## Quick start

```bash
# 1. Dependencies
composer install

# 2. Configuration
cp .env.example .env      # then set DB_* and, importantly, a mail host that goes nowhere

# 3. Database
mysql -u root -p -e "CREATE DATABASE schoo_demo CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
mysql -u root -p schoo_demo < demo-data/schoo-demo.sql

# 4. Point the web root at this directory. Apache reads .htaccess; on nginx, route
#    everything that is not a real file to index.php.
```

### Signing in

Every account in the demo uses the password **`demo1234`**.

| Portal | Sign in with |
|---|---|
| Admin — `/admin/login` | `admin1` (super admin), `admin2`, `admin3` |
| Teacher — `/teacher/login` | any teacher e-mail from Staff Management |
| Parent — `/parent/login` | any parent e-mail from the student list |

**Every** account works, not a chosen few — all 557 parents and all 44 staff. Whoever is
being shown around can copy any address off an admin screen and it will sign in. Addresses
are all `@example.com`.

Three parents with several children and a long payment history, if you want one to hand:

| | Children |
|---|---|
| `kareem.bakr202@example.com` | Elias, Maryam and Nadia Bakr |
| `amir.nasser110@example.com` | Idris, Sami and Sufyan Nasser |
| `yasmin.haddad447@example.com` | Basma, Lina and Zeina Haddad |

---

## Demo data

`demo-data/schoo-demo.sql` is produced from a real database by
[`tools/anonymise-demo-data.php`](tools/anonymise-demo-data.php), which is committed so the
process is repeatable and auditable rather than a one-off someone did by hand.

### What is replaced

Names, e-mail addresses, phone and WhatsApp numbers, national ID (CPR) numbers, addresses
and pick-up points, occupations, photographs, dates of birth, payment references, gateway
payloads, IP addresses, session and device tokens, and every free-text field that could
quote a person — comments, remarks, termination reasons, audit-log descriptions.

Substitutions are **deterministic**, derived from each row's primary key, so a family keeps
a shared surname across parents and children and a rerun does not reshuffle everyone.
Values are chosen to be obviously synthetic:

| | |
|---|---|
| e-mail | `@example.com` — reserved by RFC 2606, cannot route |
| phone | `3` + 7 digits — a valid Bahrain mobile shape, sequential |
| CPR | `9` + 8 digits — real CPRs open with a birth year, so `9` is impossible |
| IP | `203.0.113.x` — RFC 5737 documentation range |

Dates of birth are shifted by a deterministic ±14 days: the age distribution that makes
class lists look plausible survives, the exact date matches nobody.

### What is kept

Amounts, dates, enrolments, attendance, payment history, class structure and the
relationships between them — everything that makes the demo behave like a school with four
years behind it rather than a handful of seeded rows. Course and plan names are genericised
(`Online Programme`, `Standard + Transport`) because they described the character of one
particular institution.

### How it was verified

Three independent checks, all run against the finished database:

1. **Overlap** — every masked column joined back against the source. Zero values in common.
2. **Sweep** — 324 checks across every text column in all 53 tables for real e-mail domains
   or any address outside `example.com`. Zero findings.
3. **Residual** — every text column compared row by row with the source to find any that
   were *not* rewritten. This is the check that matters, and it is what caught the misses
   the first two passes did not: 432 plaintext passwords in the legacy `login` table, book
   titles embedded inside a JSON charge payload, and pick-up addresses on archived students.

The finished dump contains **no** occurrence of the original institution's name, no address
outside `example.com`, and one distinct password value across every credential column.

### Regenerating it

```bash
mysql -u root -p -e "CREATE DATABASE schoo_demo_new"
mysql -u root -p schoo_demo_new < your-source-dump.sql
php tools/anonymise-demo-data.php --db=schoo_demo_new --user=root --pass=secret
mysqldump -u root -p schoo_demo_new > demo-data/schoo-demo.sql
```

The tool refuses to run against a database whose name does not look like a scratch copy,
which is the guard against pointing it at production by accident.

---

## Requirements

| | |
|---|---|
| PHP | 8.3, with `pdo_mysql`, `gd`, `mbstring`, `zip` |
| Database | MariaDB 11 or MySQL 8 |
| Web server | Apache with `mod_rewrite` (`.htaccess` is included), or nginx routing to `index.php` |

Two things to get right on a public demo:

- **Point mail at a catcher.** The application really does send on enrolment, on password
  reset and on fee reminders. Set `MAIL_HOST` to MailHog or a closed port so those paths
  run without anything leaving the host.
- **Keep `storage/` out of the webroot.** Student photos are served through an
  access-checked controller, never as static files. `STUDENT_PHOTO_PATH` should point
  somewhere the web server will not serve directly.

---

## Layout

```
app/
  Config/       APP_NAME, APP_INSTITUTION and the PDO connection
  Core/         router, session, views, CSRF, academic-year rules
  Controllers/  one per module
  Models/       PDO data access
  Services/     business logic
  Views/        templates, by module
migrations/     schema changes, each documenting its own reasoning
demo-data/      the anonymised seed database
tools/          the anonymiser and the data-health reports
```

---

## Licence and provenance

Private. The demo database is derived from a real deployment and has been anonymised as
described above; it contains no personal data and is not covered by the original
institution's confidentiality obligations. The anonymiser is committed so that claim can be
checked rather than taken on trust.
