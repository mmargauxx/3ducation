# GEMINI.md

Project guidance for Antigravity CLI working in the `3ducation` repository.

## Overview & Tech Stack

`3ducation` is a custom **WooCommerce block theme (Full Site Editing / FSE)** for [3ducation.be](https://3ducation.be), a Belgian 3D-printing shop selling printers, filament, resin, accessories, and hands-on workshops.

- **Theme source only**: products, pages, and editorial content live on the live site, not in this repo.
- **No build step / no bundler**: `theme.json`, HTML block templates, PHP patterns, CSS, and vanilla JS ship directly as-is.
- **Platform**: WordPress 6.5–7.0 (`theme.json` v3), WooCommerce (block-based shop/cart/checkout), PHP 7.4+ (`Requires PHP: 7.4`; local Docker runs PHP 8.2).
- **Frontend**: Self-hosted Space Grotesk (`woff2`), pure CSS (`assets/custom.css`), vanilla ES5-compatible IIFE JavaScript (`assets/*.js`), vendored `inc/Parsedown.php` for category markdown descriptions.
- **Locale**: Dutch (`nl_NL` / `EUR` / `BE`).
- **Local dev runtime**: `@wordpress/env` (`^10.0.0`) on Docker/OrbStack + **Node 22 LTS** (newer Node breaks `wp-env`; on Node 26 the WP container silently fails to recreate).
- **Live environment**: EasyHost Managed WordPress (with aggressive 30-day static caching that ignores `?ver=` query strings). Runs **WCPOS Pro** (`plugins/woocommerce-pos-pro`, core bundled in `vendor/wcpos/woocommerce-pos`); the free `plugins/woocommerce-pos` 1.10.7 folder on live is stale and inactive. Key live plugins integrated by theme/mu-plugins include PW Gift Cards, WPC Product Bundles, PPOM, bpost shipping platform, EU VAT, OnFact, MonsterInsights, Google Analytics for WooCommerce, SureRank, WPLoyalty, and Cal.com embeds.

## Directory Structure

```text
.
├── theme.json              # Design system (v3): colors, gradient, fonts, fluid type/spacing, customTemplates
├── style.css               # Theme header & Version (must stay synced with THREEDUCATION_VERSION)
├── functions.php           # All substantive theme PHP in commented sections (~4.2k lines)
├── inc/
│   └── Parsedown.php       # Vendored Markdown renderer for product category intros
├── assets/
│   ├── .htaccess           # Rewrites /assets/v<ver>/<file> -> /assets/<file> (EasyHost cache busting)
│   ├── custom.css          # Supplementary styles theme.json cannot express
│   ├── cal-embed.js        # Cal.com booking popup loader (data-cal-link driven)
│   ├── cookies.js          # Cookie consent banner, script unblocking, Consent Mode v2, WP Consent API shim
│   ├── notice.js           # Dismissible top site-notice bar behavior
│   ├── popup.js            # Native <dialog> site pop-up + bottom-left reopen pill
│   ├── fonts/              # Self-hosted Space Grotesk (500, 700 woff2)
│   └── images/             # Theme photography, logos, and payment icons (betaal/*.svg)
├── parts/
│   ├── header.html         # Site header template part (logo, nav, Webshop CTA, account, mini-cart)
│   └── footer.html         # References the 3ducation/footer pattern
├── templates/              # FSE HTML block templates (front-page, archive-product, single-product,
│                           # page-cart, page-checkout, product-search-results, 404, single, page,
│                           # search, index, and slug-mapped pillar templates page-*.html)
├── patterns/               # PHP block patterns (37 files; run per request for live data & URLs)
├── mu-plugins/             # Excluded from theme zip; uploaded per file to wp-content/mu-plugins/
│   ├── README.md           # Overview + post-plugin-update verification checklist (keep current!)
│   └── 3ducation-*.php     # 20 must-use plugins (webshop, WCPOS, gift cards, redirects, ops, staging)
├── GO-LIVE.md              # Server-side deployment & configuration checklist (excluded from zip)
├── .wp-env.json            # Local Docker WordPress + WooCommerce environment config
├── .gitattributes          # export-ignore rules keeping dev/docs/mu-plugins out of deploy zips
└── package.json            # wp-env lifecycle scripts only
```

**Excluded from theme deploys** (via `.gitattributes` `export-ignore`): `mu-plugins/`, `GO-LIVE.md`, `CLAUDE.md`, `GEMINI.md`, `README.md`, `.wp-env.json`, `package*.json`, `.git*`, `PLAN.pdf`, `GO-LIVE.pdf`.
**Gitignored local tooling/artifacts**: `node_modules/`, `.wp-env.override.json` (pins WP core, currently 7.0 branch), `_import/`, `.claude/`, `.agents/`, `skills-lock.json`, `*.zip`, `*.pdf`, `overdracht.html`.

## Local Development, Build, Test & Lint Commands

> **Shell note for Antigravity CLI:** Each command executes in a fresh non-interactive shell where `nvm use 22` does **not** persist. Prepend Node 22 to `PATH` when running `wp-env` or `npm` commands.

### Environment lifecycle

```bash
export PATH="$HOME/.nvm/versions/node/v22.23.1/bin:$PATH"
npm install
./node_modules/.bin/wp-env start        # or: npm start
npm stop                                # stop containers
npm run clean                           # reset local DB/content
npm run destroy                         # tear down Docker containers & volumes
```

- Local site: `http://localhost:8888` | Admin: `http://localhost:8888/wp-admin` (`admin` / `password`).
- **Avoid restarting `wp-env`** unless `.wp-env.json` changed; the DB volume survives restarts.
- **WP-CLI**: `./node_modules/.bin/wp-env run cli wp <command>`
- **Disable WooCommerce Coming Soon locally**: `./node_modules/.bin/wp-env run cli wp option update woocommerce_coming_soon no`
- **Testing a mu-plugin locally**: copy the file into the running container; never commit test fixtures.

### Build, Lint & Verification

There is **no build step, no automated test suite, and no configured JS/CSS/PHPCS linter**. Verify every change manually using:

1. **PHP syntax check** (run on every touched PHP file):
   ```bash
   php -l functions.php
   php -l patterns/<file>.php
   php -l mu-plugins/<file>.php
   ```
2. **Flush WordPress theme & pattern caches** after editing `patterns/*.php` (plain `wp cache flush` is **not** enough; templates are read from disk):
   ```bash
   ./node_modules/.bin/wp-env run cli wp eval 'wp_clean_themes_cache(); wp_cache_flush();'
   ```
3. **Visual verification via headless Chrome screenshots** (always bypasses browser CSS cache):
   ```bash
   "/Applications/Google Chrome.app/Contents/MacOS/Google Chrome" \
     --headless --disable-gpu --hide-scrollbars \
     --window-size=1440,900 --virtual-time-budget=4000 \
     --screenshot=/tmp/check.png http://localhost:8888/
   ```
   Check desktop, mobile, and especially the **782–1023px tablet band** on layout changes.

### Local Dev Gotchas

- **Site Editor DB overrides**: saving a template/part in the Site Editor writes a DB copy that shadows the theme file forever. If a file edit doesn't appear, check for a DB override ("Clear customizations").
- **CSS cache**: assets carry a fixed version; hard-refresh in browsers (headless screenshots are always fresh).
- **Editor noise**: `woocommerce/product-filter-*` block-validation console spam in the editor is known noise.
- **Site Editor in Chrome**: the Site Editor canvas can render a blank iframe in some Chrome builds; edit theme files directly or use Safari.

## Architecture

Always put a change at the **lowest layer** that can express it:

1. **`theme.json` (v3)** — Single source of design tokens:
   - Tricolor brand (`magenta`, `magenta-dark`, `cyan`, `amber`), light ramp (`base`, `surface`, `ink`, `ink-soft`, `muted`, `border`, `base-soft`), dark sub-palette (`surface-dark`, `ink-line`, `mist`, `mist-soft`), `cube` multi-stop gradient.
   - Self-hosted Space Grotesk (`display`), system `sans`, and `mono` font families.
   - Fluid typography (`small`→`xx-large`) and spacing (`20`→`80`, `45` = `2rem`). Core default palettes/gradients/fontSizes/spacingSizes are disabled.
   - **No raw design hex values** outside `theme.json`; reference CSS custom properties (`var(--wp--preset--color--...)`) in CSS and preset tokens (`var:preset|color|<slug>`) in block markup so blocks pass validation.
   - `customTemplates` registers the pillar/contact templates + `page-no-title`.
2. **`assets/custom.css`** — Only what `theme.json` cannot express (bento grid, marquee, hover physics, notice bar, pop-up/cookie dialog, forms, read-more, WooCommerce overrides). `!important` against WooCommerce/core CSS is expected. Note: CSS `:has()` cannot be nested.
3. **`templates/*.html` + `parts/*.html`** — Block markup with inline block attributes, no custom CSS. `parts/footer.html` only references `3ducation/footer`.
4. **`patterns/*.php`** — Registered via the top PHP docblock (`Title:`, `Slug: 3ducation/<name>`, `Categories:`). Pattern PHP executes per request, allowing live queries/data:
   - Dynamic patterns: `product-spotlights` (category chips), `product-banner`, `category-intro`, `shop-filters` (attribute IDs looked up dynamically at render—never hardcode), `product-trust`, `footer`.
   - Inserter-only patterns (not referenced by any template): `featured-products`, `product-categories`, `workshops-cta`, `cookiebeleid`.
5. **`functions.php`** — All substantive theme PHP lives in one file intentionally, organized into commented sections. Non-obvious behaviors:
   - The asset enqueue callback is intentionally spelled `threducation_enqueue_assets` (missing an `e`) — **keep this name**.
   - **Admin settings screens** (`wp-admin → Settings`: Site melding, Site pop-up, Uitgelichte producten, Vertrouwensbadges, Boekingslinks, Footer, Cookies): one option each with `*_defaults()` + merge so empty fields fall back cleanly. Notice & pop-up compute a content-hash ID so edited messages re-display after dismissal.
   - **Cookie consent**: tracking scripts originate from plugins (MonsterInsights, Jetpack, WC order attribution). The theme output-buffers front-end HTML and rewrites matched scripts (`threeducation_cookies_blocklist()`) to `type="text/plain" data-3du-consent="…"`. `assets/cookies.js` re-executes them upon consent, updates Google Consent Mode v2, and shims the WP Consent API (`wp_has_consent`, required by GA for WooCommerce). Banner sits bottom-right; the pop-up pill sits bottom-left and waits for the cookie banner.
   - **Product visibility window**: `_visible_from` / `_visible_until` post meta hide dated products (e.g., workshop sessions) across queries, 404 handling, purchasability, and related products.
   - **BTW-nummer (EU VAT)**: single canonical field from the EU VAT plugin: `billing_eu_vat_number` / `_billing_eu_vat_number` (`THREEDUCATION_VAT_META`), shared across checkout, WCPOS, and OnFact. `billing_vat` is legacy read-fallback only. **Never bulk-migrate orders**: every order save triggers the OnFact webhook.
   - **Booking links**: `threeducation_booking_link( $event )` resolves URL / email / `product_cat` → Cal.com default; render buttons via `threeducation_booking_button_attrs()`. Only `cal.com/<user>/<slug>` URLs receive the Cal.com popup embed.
   - **Intake forms** (`contact-form`, `service-intake`, `workshops-intake`): POST directly to `admin-post.php` → `threeducation_handle_intake` (no form plugin); recipient resolved via `threeducation_intake_recipient`.
   - **Pre-order plugin filter**: really spelled `preorder_avaiable_date_text` (upstream typo).
   - **Legacy redirects**: live in `mu-plugins/3ducation-legacy-redirects.php`. **Never re-add them to `functions.php`** — duplicate function declarations cause a fatal error because mu-plugins load before the theme.

### Content & Brand Rules

- **Three pillars** use slug-mapped FSE templates (`page-<slug>.html`): `/oplossingen` (nav label "3D-printen"), `/workshops` (incl. Educatie/scholen), `/service`. Plus `/educatieve-pakketten`, `/over-ons`, `/contact`. **Pillar pages stay templates + patterns**; the corresponding wp-admin Page is an empty shell so the slug resolves.
- **Pillar color coding**:
  - `magenta`: oplossingen / webshop, thuis, and primary buttons everywhere.
  - `cyan`: workshops / educatie / scholen (educatie cards & steps are cyan-only).
  - `amber`: service (category chips & Uitgelicht strip are amber-only).
  - Enumerations (tiers, steps, 404) cycle across all three colors.
- **Brand naming**: write `3DUCATION` in user-facing copy; keep all code identifiers lowercase `3ducation`.

## Key Coding Conventions

- **Naming & i18n**:
  - PHP function prefix: `threeducation_` (except legacy `threducation_enqueue_assets`); constants prefix: `THREEDUCATION_`.
  - Text domain & pattern category: `3ducation` (never rename).
  - All user-facing strings must be Dutch (`nl_NL`) wrapped in `__()` / `esc_html__()` / `esc_attr__()` with domain `'3ducation'`. Cart/checkout strings come from WooCommerce JS i18n. Comments may be Dutch or English.
- **URL helpers**: **never hardcode WooCommerce URLs in patterns** (category base is `product-categorie` under `nl_NL`; WC pages can move). Always use:
  - `threeducation_product_cat_url( $slug, $fallback )`
  - `threeducation_wc_page_url( 'cart'|'checkout'|'myaccount'|'shop' )`
  - Theme-owned page slugs (`/shop`, `/workshops`, `/oplossingen`, `/service`, `/contact`, `/over-ons`) are safe to reference directly.
- **PHP style**: WordPress Coding Standards — tab indentation, spaces inside parentheses, `if ( ! defined( 'ABSPATH' ) ) { exit; }` (or `defined( 'ABSPATH' ) || exit;`), classic `array()` syntax, strict sanitization & escaping (`esc_url`, `esc_html`, `esc_attr`, `sanitize_text_field`).
- **JS style**: Vanilla ES5-compatible IIFEs (`( function () { ... }() );`), tab indentation, spaces inside parentheses, data-attribute hooks (`data-*`) so patterns never emit inline `<script>` tags (which break block validation), guarded `localStorage` access in `try/catch`.
- **Versioning (mandatory on every shipped theme change)**:
  - Bump **both** `THREEDUCATION_VERSION` in `functions.php` **and** `Version:` in `style.css` together.
  - This busts both EasyHost's path-based asset cache (`/assets/v<version>/...`) and WordPress's pattern cache on deploy.
- **Commit messages**: Dutch, ending with the theme version in parentheses for theme releases (or mu-plugin name + version for mu-plugin changes):
  - Theme example: `Maak de footerteksten bewerkbaar voor de klant (v0.18.22)`
  - Mu-plugin example: `Verzendfilter: alle afhaalmethodes één keuze (mu-plugin 3ducation-bestellijst-verzendfilter 1.1.0)`
- **MU-plugins (`mu-plugins/*.php`)**:
  - **Each file's header docblock is the spec** (purpose, hooks, edge cases, external requirements such as the `.htaccess` block for `3ducation-versiepaden.php`). Always read the full header before modifying one.
  - Keep `mu-plugins/README.md` (version table + post-update verification checklist) up to date on every mu-plugin change.

## Deployment

Hosted on EasyHost Managed WordPress. Full server-side checklist is in `GO-LIVE.md`.

```bash
git archive --format=zip --prefix=3ducation/ -o 3ducation-<versie>.zip HEAD
```

- **`--prefix=3ducation/` is mandatory**: omitting it causes WordPress to extract into a folder named after the zip file, creating a duplicate theme and detaching Site Editor customizations.
- **Asset cache busting**: `threeducation_asset_url()` serves assets as `/assets/v<version>/<file>` (rewritten by `assets/.htaccess`) because EasyHost caches static files for 30 days per `Accept-Encoding` and ignores `?ver=`. Without a version bump, live serves stale CSS/JS. Verify live assets with:
  ```bash
  curl -I -H 'Accept-Encoding: gzip, br' --compressed https://3ducation.be/...
  ```
- **MU-plugins**: uploaded individually via FTP to `wp-content/mu-plugins/` (never bundled in the theme zip).
- **Database**: never copy the local DB to staging/live. When cloning live to staging (`test.3ducation.be`), immediately re-upload `mu-plugins/3ducation-staging-veilig.php` before logging in so mails/webhooks/OnFact/Mollie stay blocked.
