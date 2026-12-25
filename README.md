# FlareWeber

Open-source, self-hostable website builder and ecommerce platform based on
[Microweber](https://microweber.com) that publishes each site into the owner's
own Cloudflare account: one Worker (static assets + API), one D1 database and
one R2 bucket, created only when the site needs them. No Cloudflare Pages, no
wrangler and no DNS knowledge required from the user.

```
Microweber (authoring) -> Site Compiler -> Cloudflare Worker + D1 + R2 (production)
```

The intended experience is: install, connect Cloudflare, create a site,
connect a domain, connect Stripe, build, publish. Cloud infrastructure stays
an implementation detail.

## Features

- Page builder: click a word to change it, a photo to swap it; 77 ready-made sections, undo, autosave, full preview, works on a phone
- 16 starter sites and 14 page templates, each with real text and photos, in 28 color palettes and 22 font pairs
- Bundled assets that need no credit: 158 photos, 2,551 icons, 27 font families, plus a search through the WordPress photo directory (CC0). Sources and licenses are in `module/flareweber/builder/LICENSES.txt`
- Pages, posts, categories, menus and a media library
- Shop: products with photos, options and variants, stock, sale prices, shipping zones and rates, Stripe Tax, promotion codes
- Orders: fulfilment with tracking, full and partial refunds with restocking, customers, CSV exports
- Storefront on the published site: cart, checkout, order page, customer accounts with password reset, site search, forms
- Email through Resend or Cloudflare Email Sending: order confirmations, shipping notices, sale and form notifications
- Domains with an optional `www` address, 301 redirects (added automatically when a published address changes), sitemap, canonical links and structured data
- Previews, live publish log, cancel, history and rollback
- Several sites per install, whole-site export and import, and separate workspaces in the desktop app

All sites in one install publish the same pages, posts and products. Use a
desktop workspace (or a second install) for a site with its own content.

## Layout

```
app/                      Microweber 2.0.23 (created by composer on first boot, gitignored)
module/flareweber/        FlareWeber Microweber module (connect, compile, deploy, admin SPA, JSON API)
worker/                   Per-site Cloudflare Worker template (Hono + D1 + R2 + static assets)
desktop/                  Electron desktop app (bundles PHP + Microweber + module, SQLite)
docker/                   PHP 8.4 Apache image + first-boot entrypoint
docker-compose.yml        Web + MariaDB
```

## Quickstart (Docker)

```bash
cp .env.example .env          # optional: Cloudflare OAuth + Stripe Connect platform keys
docker compose up -d --build  # first boot installs Microweber v2.0.23 into app/ and links the module
```

Open http://localhost:8080, finish the Microweber installer, then open
http://localhost:8080/flareweber/admin. The template chosen in the installer
does not matter: FlareWeber asks for a starter site and sets up its own theme.
Building works without any account; Cloudflare is needed to publish.

`FLAREWEBER_PORT` changes the port; change `APP_URL` with it. A start with a
newer image upgrades Microweber in `app/` and keeps its key, config, media and
custom modules. Docker does not back up the database first, so do that before
an upgrade.

## Desktop app (Windows / Linux / macOS)

The desktop app is an Electron shell that bundles a self-contained PHP
runtime (intl, sodium, pdo_sqlite and friends) and the full Microweber app
with the FlareWeber module. On first launch it copies the app into the user
data directory, installs Microweber on SQLite while showing progress, serves
it on loopback port 8471 (persisted in `port.json`, `FLAREWEBER_PORT`
overrides), logs the admin in automatically through a per-launch token and
opens the FlareWeber admin. The generated admin credentials are also kept in
`admin-credentials.json` (App menu: Show Admin Credentials).

An app update upgrades Microweber on the next launch, after copying the
database to `data/backups`. The app looks for a newer release at most once a
day and only shows a notice. The Workspace menu creates separate installs, each
with its own content, sites and connections.

Building needs Node 22.12 or newer. macOS builds need macOS 13 or newer to run.

```bash
cd desktop
npm install
npm run prepare:app           # composer create-project microweber v2.0.23 + module + prebuilt Worker bundle
npm run fetch:runtime         # downloads the PHP runtime (Windows: php.net zip + generated php.ini; Linux/macOS: static-php-cli in CI)
npm start                     # run unpacked for development
npm test                      # unit tests (first run, upgrades, workspaces, updates, navigation policy)
npm run build:linux           # AppImage + deb
npm run build:win             # NSIS installer (run on Windows)
npm run build:mac             # dmg (run on macOS)
```

`.github/workflows/desktop.yml` builds all three installers and refuses to
package when the PHP runtime, Microweber app or Worker bundle is missing. A
`v*` tag sets the app version and attaches the installers to a GitHub release.

## Connecting Cloudflare and Stripe

Both services can be connected with OAuth or with a key the user pastes. The
pasted path always works; the OAuth buttons appear only when the platform
credentials are configured in the environment.

| Service | OAuth | Pasted key |
| --- | --- | --- |
| Cloudflare | `CLOUDFLARE_OAUTH_CLIENT_ID` (+ optional secret, PKCE otherwise). Desktop registers the `flareweber://cloudflare/callback` scheme; web uses `${APP_URL}/flareweber/cloudflare/callback`. | API token with Workers Scripts, D1, R2, Account Settings Read, Zone Read, DNS Edit, Workers Routes and SSL Edit, plus Email Sending Edit if Cloudflare sends the site's email. The admin shows this list and verifies the token before saving it. |
| Stripe | `STRIPE_CLIENT_ID` + `STRIPE_SECRET_KEY` (Stripe Connect). Redirect URI is `http://127.0.0.1:8471/flareweber/sites/{site}/stripe/callback` on desktop. | A secret or restricted key from the owner's own Stripe dashboard, verified against the Stripe account before saving. |

A restricted Stripe key is the better choice. It needs write access to
Checkout Sessions, Webhook Endpoints, Refunds, Coupons and Promotion Codes, and
read access to Shipping Rates and Tax registrations. Automatic tax only
collects something once the Stripe account has an active tax registration; the
admin warns when there is none.

Tokens and keys are stored encrypted at rest and never leave the authoring
app except as Worker secrets. Disconnecting revokes and clears the tokens but
never touches site data.

## Admin SPA

`GET /flareweber/admin` is a mobile-first admin (works at 360px and on
desktop) with Home, Pages, Shop, Media and More tabs:

- Home: deploy state, changes since the last publish, quick stats, site switcher
- Pages: pages, posts, categories and menus; a page opens in the builder, SEO fields are in its settings
- Builder: `#/builder/{page}` with sections, layouts, design (colors, fonts, shapes, header, footer), and a check before publishing
- Starter sites: `#/templates` applies another one; pages you changed are hidden, not deleted
- Shop: products and variants, orders, customers, discounts
- Media: grid, upload (large photos are scaled down), delete, shows what is in use
- Publish: review changes, run with a live step list and log, cancel, deploy history and rollback
- Domain: zone check, Cloudflare nameservers to set, connect with `www`, disconnect, HTTPS status
- More: form inbox, Cloudflare and Stripe connections, store settings, email, redirects, design, site settings, export and import, delete site, Microweber admin

The SPA talks to the JSON API under `/flareweber/*` and `/flareweber/api/*`
(see `module/flareweber/routes/web.php` and `routes/admin.php`).

## Page builder

Pages are stored as JSON (`{v, sections: [{id, type, props, style}]}`) in the
content data of the Microweber page, the design as one option for the site.
`src/Builder` renders them for the published site, `builder/engine.js` does the
same in the editor; a test compares the two. The site uses FlareWeber's own
small theme, written into `userfiles/templates/flareweber`.

Everything on offer is a file in `module/flareweber/builder`: a section is an
HTML template with its fields in a comment (`sections/`), a page template or
starter site is JSON (`pages/`, `templates/`). `src/Builder/Library.php`
describes the format. Microweber's own themes can still be used from the site
settings, without the builder.

## Publish flow

`POST /flareweber/sites/{id}/publish` answers 202 and runs the deployment in
a detached `php artisan flareweber:run-deployment` process; the SPA polls
`GET .../deployments/{id}` for step status and the log. Steps:

1. Validate: Cloudflare connected, pages present, no missing assets or broken navigation links, products priced. A shop without Stripe is published with a warning: visitors can look, not buy
2. Provision: Worker, D1 (forms or shop) and R2 (media) created only when missing; workers.dev subdomain enabled
3. Media: incremental sync of `userfiles/media` to R2 (sha256 manifest, prunes deletions)
4. Compile: pages rendered through a loopback request as an anonymous visitor, cleaned with a DOM parser, links and assets rewritten root-relative, plus `404.html`, `thank-you/`, `account/`, `search/`, a search index, `sitemap.xml`, `robots.txt`. Microweber's admin scripts are replaced with the few parts public pages use (mobile menu, carousels, photo viewer)
5. Upload: Worker bundle + assets through the Cloudflare REST API with `keep_bindings`, then secrets
6. Seed: D1 schema, migrations and an upsert-only product seed. Orders and carts are never deleted, and stock sold since the last publish stays sold
7. Health: home page marker, `/api/health`, then the custom domain over HTTPS
8. Domain: custom hostname attached when configured

A failed production publish rolls back to the previous successful Worker
version. Preview deploys use a separate `--preview` Worker and never touch
the production database.

## Worker runtime (worker/)

- `GET /*` static compiled pages via the Assets binding (`404.html` handling)
- `/media/*` streams the site's R2 bucket (Range, ETag, content types)
- `/api/products`, `/api/cart`, `/api/checkout` (Stripe Checkout Sessions), `/api/orders` (session id or signed token), `/api/customers` (register, login, orders, password reset), `/api/forms` (honeypot, rate limit), `/api/webhooks/stripe` (signature verified, idempotent, guarded inventory decrement), `/api/health`
- `schema.sql` plus `migrations/*.sql` define the D1 runtime schema

```bash
cd worker
npm install
npm run dev          # wrangler dev with local D1/R2
npm run typecheck
npm test
npm run build        # dist/worker.mjs (shipped inside Docker and the desktop app)
```

## Export and import

```bash
php artisan flareweber:export --out=site.zip     # sites, deployments, content, theme settings, media
php artisan flareweber:import site.zip           # recreates content; connections come back disconnected
```

Bundles contain no secrets and no account-bound resource ids.
Publishing an imported site creates a new Worker and database; the old site, its orders and its domain stay as they are until you move the domain. The theme, currency and site title are only taken over by an install without sites.

## Tests

```bash
cd worker && npm test         # the real Worker in Miniflare with a fake Stripe and Resend
cd desktop && npm test
php vendor/bin/phpunit -c module/flareweber/phpunit.xml   # from inside the Microweber app; elsewhere set FLAREWEBER_APP_PATH to it
```

`.github/workflows/tests.yml` runs all three on every push. To try the publish
flow without an account, point `CLOUDFLARE_API_BASE` and `STRIPE_API_BASE` at a
local fake.

Database migrations must be named classes that match their file name:
Microweber's installer silently skips anonymous ones.

## Security notes

- Admin routes require a Microweber admin session; OAuth callbacks are guarded by state and PKCE, the desktop handoff by a random token
- Cloudflare and Stripe credentials use encrypted casts and are hidden from every API response
- Worker secrets (`CART_SECRET`, `STRIPE_SECRET_KEY`, `STRIPE_WEBHOOK_SECRET`) only exist as Worker secrets; compiled assets never contain credentials
- Only `userfiles/media` is synced to R2; template and module sources are bundled as static assets, never PHP
- The Worker fails closed when its cart secret is missing and validates every input

## Known gaps

- Not yet exercised against a real Cloudflare or Stripe account (the API contracts were verified against the docs and a local fake API)
- Product pages are compiled statically, so a new product appears on the live site after the next publish
- Form fields for file uploads are disabled on the published site
- Product listings and blogs are split into pages when they are long; there is no live filtering
- The builder cannot restyle pages made with another Microweber theme; those keep their own look and editor
- The in-process render fallback (used only when the loopback request fails) inherits Microweber's per-process page constants
