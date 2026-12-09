# DexxozzBD

A subscription-reseller storefront: colourful catalogue, smooth cart and checkout,
manual mobile-payment verification, a floating WhatsApp chat head, and a full
admin panel. Native PHP 8.5 + Tailwind CSS + MySQL. No framework, no Node needed
on the server.

Reference site for product shape only; the brand, design and code are original.

---

## Requirements

| Component | Needed | Verified with |
| --- | --- | --- |
| PHP | 8.3+ (built on 8.5.12) | `/f/Xamp/php/php.exe -v` |
| MySQL/MariaDB | running, reachable | `127.0.0.1:3307` in this setup |
| Apache | `mod_rewrite`, docroot at `public_html/` | 2.4.65 |
| Composer | for dependencies | vendor/ is committed here |
| Node/npm | only to rebuild the CSS | optional; `public_html/assets/css/app.css` is committed |

## Install

```bash
composer install
cp .env.example .env      # then fill in DB_* and the SEED_* passwords
composer key              # writes a fresh APP_KEY into .env
composer migrate          # Phinx creates every table
composer seed             # settings, catalogue, plans, FAQs and the owner account
npm install && npm run build:css   # only if you change resources/
```

For Webuzo/cPanel, keep the project root one directory above the domain's
`public_html/`: upload `app/`, `config/`, `database/`, `resources/`,
`routes/`, `storage/`, `vendor/`, `.env` and the Composer files beside it. Put
only the web entry point, `.htaccess` and browser assets in `public_html/`.
Set the domain document root to `public_html/`; do not move the application
folders into it. The front controller loads Composer from the parent directory,
and the parent `.htaccess` denies direct web access to the project files.

### Environment

`.env` holds the database credentials, `APP_KEY`, the encryption marker and the
rate-limit budgets (`RATE_LOGIN=5,900` and friends). `SEED_ADMIN_PASSWORD`,
`SEED_STAFF_PASSWORD` and `SEED_CUSTOMER_PASSWORD` feed the user seeder; the
seeder refuses to run with a blank or short value, and nothing like a password is
ever stored in this file's comments or in git.

Read your own value in PowerShell with:

```powershell
(Select-String '^SEED_ADMIN_PASSWORD=' .env).Line
```

### Seeding safety

Seeders are non-destructive on an existing database. `SettingsSeeder` inserts only
missing keys and never overwrites a value saved in admin; `UserSeeder` creates an
administrator only when none exists and never resets a password; `ContentSeeder`
adds missing FAQs and leaves existing questions alone. `CatalogSeeder` leaves an
existing catalogue untouched, refuses to rebuild when real (non-`ZS-DEMO`) orders
exist, and only truncates when `SEED_REBUILD_CATALOGUE=true` (or
`SEED_DEMO_DATA=true`) is set deliberately.

Old demo copy (test emails, `01712-345678`-style numbers, invented trust figures,
demo coupons and inbox messages) is **not** deleted by a normal seed run. That
cleanup is opt-in: set `SEED_PURGE_LEGACY_PLACEHOLDERS=true` once, after a backup,
if the previous database still shows those values. It matches exact placeholder
strings only, so a value the owner edited is never touched.

Demo rows are written only when `SEED_DEMO_DATA=true`, and they use `.invalid`
addresses and `ZS-DEMO-*` order numbers so they cannot be mistaken for trade. To
remove them from a database that once ran in demo mode:

```sql
delete from orders where order_no like 'ZS-DEMO%';
delete from contact_messages where email like '%@dexxozzbd.invalid';
delete from users where email like '%@dexxozzbd.invalid';
```

### Upgrading an existing database

The migrations added for image management and user status are additive: they add
nullable columns and indexes, and never rename, rewrite or drop existing columns
or rows. The only data they write is the brand-new `users.status` column, derived
from the existing `is_active` flag.

Safe order for a live shop:

```bash
# 1. Back up first (mysqldump or your host's snapshot tool).
mysqldump -u USER -p DB_NAME > backup-$(date +%F).sql

# 2. See which migrations Phinx has already recorded.
composer status

# 3. Apply only the outstanding ones.
composer migrate

# 4. Optional: insert missing settings rows without touching saved values.
composer seed
```

`composer migrate` is safe to re-run: the new migrations check for an existing
column before adding it. `composer seed` only inserts rows whose key/slug/email is
missing.

If `composer status` reports every migration as pending but the tables already
exist, that database predates Phinx. Do **not** run `composer migrate` blindly -
Phinx would try to `CREATE TABLE` over the existing tables. Verify the schema,
then seed the `phinxlog` table with the baseline versions (after a backup), or
apply the two additive `ALTER TABLE` statements manually:

```sql
alter table services add column image_path varchar(255) null after logo_mark;
alter table plans    add column image_path varchar(255) null after badge;
alter table users    add column status enum('active','suspended','blocked') not null default 'active' after is_active;
alter table users    add index users_status_index (status);
update users set status = 'suspended' where is_active = 0;
```


---

## Layout

```
app/            Core (router, request, session, crypto, limiter), controllers,
                models, services, middleware, exceptions, helpers
config/         php arrays read through Config::get('app.debug') style keys
database/       migrations/ (Phinx) and seeders/
resources/      views/ (layouts, partials, components, pages, admin) and css/input.css
public_html/    the only web-exposed directory: index.php, assets/, .htaccess
routes/web.php  every route, grouped with middleware
storage/        logs/, rate/ (limiter buckets), cache/ - outside the web root
tests/          bootstrap.php, TestCase.php, Unit/, Mysql/
```

URL: `http://localhost/DexxoxxBD/public_html/`. The folder is still named `DexxoxxBD`
while the brand is DexxozzBD; nothing depends on the directory name (`APP_BASE_PATH`
in `.env` handles the sub-folder mount), so rename it if you like.

---

## Money path

1. The subscription selection lives in the session and is re-priced from MySQL on
   every request, so a tampered price never survives a page load. A plan is one
   subscription - there is no quantity to tamper with.
2. `POST /checkout` writes an order with `payment_status = unpaid`.
3. The customer declares a payment (`bKash`/`Nagad`/`Rocket`/card) with a TrxID.
   That only produces `pending_verification` and a `pending` payment row.
4. An administrator or staff member verifies it in `/admin/orders/{id}`.
   `OrderService::verifyPayment()` is the only code that writes `paid`, and it
   requires a real staff account (`verified_by`, `paid_at`, an audit row).
5. Delivery notes (the credentials handed to the customer) are written through
   `Crypto::encrypt()` - AES-256-GCM, key from `APP_KEY` in `.env`, never in MySQL.

Re-declaring a payment on the same rail rewrites the existing row (the schema keeps
one payment per order+rail) rather than failing. A TrxID already used on another
order is refused; the same string on a different rail is allowed.

## Security

- **Server-side authorization.** `auth` / `staff` / `owner` middleware on the route
  group, checked before the controller runs. Templates hide buttons; the gate is
  what stops the request.
- **CSRF** double-submit token (`_token` field or `X-CSRF-Token` header), compared
  with `hash_equals()`, rotated on failure. 403, not 419 (Apache turns unregistered
  statuses into 500s).
- **Rate limiting** in file buckets under `storage/rate`, sliding window, per
  route type and identity; keeps working when MySQL is down. A blocked attempt is
  still recorded, so hammering cannot extend the lockout.
- **CSP + headers** on every response: `default-src 'self'`, nonce-only inline
  scripts, `frame-ancestors 'self'`, `nosniff`, `Referrer-Policy`, HSTS when TLS is
  detected. No inline event handlers anywhere.
- **Sessions**: `HttpOnly`, `SameSite=Lax`, path-scoped to the app, 48-char id,
  regenerated on login, idle expiry by the configured lifetime.
- **SQL**: prepared statements with bound values only, `EMULATE_PREPARES` off.
- **Passwords**: Argon2id (bcrypt fallback), rehashed transparently on login.
- **Secrets at rest**: `enc:v1$` AES-256-GCM; a tampered ciphertext returns
  `(tampered)` instead of anything readable.
- **Logging** goes to `storage/logs` (day-rotated, `security.log` for gate
  failures). Genuine faults are `ERROR`; expected user-facing failures such as
  validation are `INFO` and never include the submitted values.

## Tests

```bash
composer test            # unit + MySQL suites
composer test:unit       # limiter, crypto, validator, CSRF token, password hash
composer test:mysql      # payment status, coupons, role gates, request gates, SQL safety
```

`tests/bootstrap.php` pins `APP_ENV=testing`, which `config/database.php` resolves
to the separate `<DB_NAME>_test` schema, creates that schema if it is missing and
runs the same Phinx migrations against it. Every test asserts the suffix before it
touches the database, so a run cannot write into the shop data. Fixtures are
prefixed `TEST-` and cleaned up in `tearDown()`.

Current state: 99 tests, 278 assertions, all passing.

`/health` answers booleans only (database, APP_KEY, catalogue seeded) - no row
counts and no fix-it hints unless `APP_DEBUG` is on.

## Customising

- Catalogue: `/admin/services` and `/admin/plans` (1/3/6/12-month tiers, stock,
  badges). `stock = -1` is unlimited, `max_uses = 0` and `per_customer_limit = 0`
  mean unlimited.
- WhatsApp head: `whatsapp.enabled`, `whatsapp.number` (with country code, no `+`),
  `whatsapp.greeting`, `whatsapp.hours`, `whatsapp.default_message`,
  `whatsapp.agent_name` / `agent_role` and `whatsapp.quick_replies` in
  `/admin/settings`. The bubble opens
  `https://wa.me/<number>?text=<prefilled>` and never needs an account.
- Rails: `config/payments.php` plus the bKash/Nagad numbers in settings.
- Look: `resources/css/input.css` holds the `@theme` tokens and keyframes; rebuild
  with `npm run build:css` (or `composer css`). The chat widget uses its own
  `wa-*` greens rather than the emerald status colours, because the white
  WhatsApp glyph needs `wa-600`/`wa-700` to stay legible.
- Logo: `brand.logo` (path relative to `public_html/assets`, currently
  `img/dexxoxxbd.jpeg`) feeds `brand_logo()`, which the `brand-mark` component,
  the favicon and `og:image`/`twitter:image` all read. If the file is not on disk
  every one of those falls back to the drawn bolt, so a renamed upload never
  shows as a broken image. `asset()` stamps the URL with the file's mtime.
- Settings save: `SettingController::update()` maps the posted field names back
  to their dotted keys first, because PHP rewrites every `.` in an incoming
  parameter name to `_` — an input rendered as `brand.tagline` arrives as
  `brand_tagline`. Reading the dotted name straight off the request finds
  nothing, so the form must never do that. A key the payload does not mention is
  left untouched rather than written as empty; that guard exists because the old
  code wrote its own empty default back over every row and one press of "Save all
  settings" blanked 29 of the 32, which is what makes `brand_logo()` return `''`
  and the logo vanish. `tests/Mysql/SettingsSaveTest.php` pins both behaviours.
- The three HTML shells (`layouts/app`, `layouts/admin`, `admin/login`) also load
  `partials/tailwind-cdn.php`, which boots the Tailwind Play CDN and mirrors the
  same `@theme` tokens into `tailwind.config`. The compiled `app.css` stays
  linked because the CDN cannot generate the component layer (`.glass`, `.blob`,
  `.reveal`, `.a-table`, `.text-gradient`) or the `@keyframes`. If you add or
  change a token, edit both files, or the two compilers disagree.
  That partial must stay BELOW the `app.css` `<link>`: it re-registers
  `--tw-gradient-from/via/to` with `syntax: "*"`, and `@property` cascades
  last-wins. v4 declares those three as `syntax: "<color>"` while the CDN writes
  them as `colour + position` pairs, so whichever registration loses makes every
  gradient on the site paint `#0000` - which is how the white WhatsApp glyph
  disappeared. With the CDN blocked or slow, `app.css` alone still renders the
  whole page.
  The CDN logs one console warning per page and Tailwind documents it as
  development-only: to drop it, delete the `<?= $view->partial(...tailwind-cdn...) ?>`
  line from the three shells, re-run `npm run build:css` and serve the built CSS
  alone. Its origin and `'unsafe-eval'` live in `script-src` only for it, so take
  both out of `Response::withSecurityHeaders()` when it goes.
