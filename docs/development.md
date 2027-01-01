# Developing the MHBA Auction Tracker

What the plugin is, where it runs, how to work on it locally and how it ships. [CLAUDE.md](../CLAUDE.md) imports this file, so every session loads it.

## About
A WordPress plugin for tracking the silent/live auction at MHBA's annual banquet (Minnesota Hobby Beekeepers Association, mnbeekeepers.com). Repo: `MNBeekeepers/mhba-auction-tracker` (public; old `quilaho/` URLs redirect). Developed in WSL2 (Debian) at `~/mhba-auction-tracker`.

Q is MHBA's Vice President and runs the website. He is a data/analytics consultant, not a career WordPress developer — prefer the simplest safe approach, and explain WordPress-specific choices briefly when making them.

## Target site
- WordPress core 7.0, PHP 8.4, MariaDB 10.5 (charset **latin1** — watch for mojibake; test non-ASCII names). Redis object cache, WP Rocket + Cloudflare page caching (bidding/live views must not be page-cached).
- Theme: Beaver Builder child theme (`bb-theme-child`). Membership: s2Member Pro.
- Hosted on a small Cloudways box (1 GB RAM): keep queries cheap, no long-running PHP, no polling faster than needed.
- Sibling repo `quilaho/mhba` (Windows: `C:\Users\quint\Claude\Projects\MHBA`) holds MHBA's other plugins and the site reference docs (`docs/wordpress-site.md`). If member data is needed, use its REST route `/wp-json/mhba/v1/members` rather than copying code or data.

## Local development
- Local WordPress runs in Docker via **wp-env** (`.wp-env.json`, pinned to WP 7.0 / PHP 8.4). PHP and Composer are **not** installed in WSL — run PHP tooling inside the containers:
  - `npm run env:start` / `npm run env:stop` — in the main checkout, site at http://localhost:8888 (admin/password), tests site at :8889. A Worktree has its own ports: see **In a new Worktree**
  - `npm run env:ports` — print this folder's site URL. In a Worktree, the first run picks a free pair of ports from 8890 upward and writes it to the git-ignored `.wp-env.override.json` (`env:start`, `test` and `check` run it for you)
  - `npm run wp -- <wp-cli args>` — WP-CLI in the dev container. Add `--user=admin` when saving posts with terms
  - `npm run seed` — fake demo data for a ticket's demo (Current Event, Donors, Items, `/auction/` pages), a site menu with the Auction link, and the users `demo-manager`, `demo-volunteer` and `demo-member` (password `password`); safe to rerun. Extend `bin/seed-demo.php` when a ticket needs more
  - `npm run test` — the PHPUnit suite (`tests/test-*.php`, WordPress's own test library) in the tests container. Starts wp-env if needed and prints only PHPUnit's output, so read it whole. Pass PHPUnit args after `--`, e.g. `npm run test -- --filter current_event`; a filter that matches nothing fails
  - `npm run test:browser` — the catalogue's main flows clicked through in headless Chrome (`tests/browser/`), on the tests site. Run one with `-- --test-name-pattern=<words>`. Needs Playwright's Chromium once: `npx playwright-core install chromium`. Never run it beside `npm run test`: they share the tests site's database
  - `npm run env:reset` — put the local site back to fresh demo data; anything added there by hand is lost
  - `npm run test:mutate -- <file> '<sed expr>' --filter <test>` — prove a test can go red (see `bin/mutate.sh`)
  - `npm run lint` — WordPress Coding Standards (`phpcs.xml.dist`); `npm run lint:fix` fixes what it can
  - `npm run test:js` — Node tests for the dev scripts (`tests/js/*.test.cjs`)
  - `npm run check` — the repo's check, [`scripts/check`](../scripts/check): shellcheck, lint, then every test above
  - `npm run composer -- install` — install the PHPUnit and PHPCS dev dependencies into `vendor/` (once, or after `composer.json` changes)
  - `npm run build:zip` — release zip in `build/`, built from committed files only (see `.gitattributes`)
  - `npm run browse -- <path> [--width=360] [--user=<login>] [--steps=<demo.cjs>]` — open a local page in headless Chrome, logged in, and list console errors, failed requests and sideways scroll; `--steps` clicks through a demo (see `bin/browse.cjs`). Use it to check a screen and before handing Q a demo
- **Core drops `tax_input` without a user who can assign terms**, so an Item saved with an Event silently lands in the Current Event. Saving with terms needs a logged-in manager: `--user=admin` in WP-CLI, `wp_set_current_user()` in a test's `set_up`.
- **In a new Worktree:** `npm ci`, `npm run env:start` (about 5 minutes the first time), then `npm run composer -- install`. `env:start` gives the Worktree its own ports the first time, so it runs beside the main checkout and other Worktrees; `npm run env:ports` prints its site URL, e.g. http://localhost:8890. `npm run browse` and `npm run seed` use the folder's own site. The plugin is mounted at `wp-content/plugins/mhba-auction-tracker` whatever the folder is called.
- **"Environment not initialized" while the site still loads:** two wp-env commands ran at once in one folder and garbled its settings file. `npm run env:start` repairs it and keeps the data. Every `npm run` command here that reaches a container is a wp-env command.
- Git hooks live in `.githooks/`; `npm install` turns them on (`git config core.hooksPath .githooks`). They need gitleaks, actionlint and shellcheck: `bash bin/install-gitleaks.sh`, `bash bin/install-actionlint.sh` and `bash bin/install-shellcheck.sh`.
- If Windows Chrome can't load the local site but `curl` from WSL can, WSL's localhost forwarding has dropped (an open tab then looks like dead buttons): Q runs `wsl --shutdown` in PowerShell, then `npm run env:start`.
- WordPress core source (to check core behaviour): `~/.wp-env/wp-env-mhba-auction-tracker-*/WordPress/`, readable with Grep/Read from WSL.
- The repo root is the plugin directory (`mhba-auction-tracker/`); main file `mhba-auction-tracker.php`.

## Conventions
- **Auction work happens on the website** ([ADR-0002](adr/0002-auction-work-on-the-website.md)): screens are blocks on `/auction/` pages, talking to REST; wp-admin is for administrators. Demo a ticket on those pages. A ticket written before 2026-11-25 may still say wp-admin: build its screen on the website.
- WordPress-native first: custom post types / taxonomies / post meta, REST API, capabilities, nonces, `$wpdb->prepare`. Custom tables only if an ADR justifies it.
- Block editor: native features (block supports, styles, `block.json`, patterns) over inline CSS hacks.
- Prefix everything `mhba_auction_` / `MHBA_Auction` / text domain `mhba-auction-tracker`.
- Escape on output, sanitize on input, check capabilities on every write path.
- Never number-prefix new folders or files.
- **[CODING_STANDARDS.md](../CODING_STANDARDS.md)**: read before adding a catalogue post type, a REST or edit-screen save path, raw SQL, or tests for them. It holds the WordPress pitfalls and the review rules.

## Data sensitivity
Bidder data (names, emails, phones, paddle numbers, amounts owed/paid) is member PII. Never commit real bidder or member data — fixtures use obviously fake data. `.gitignore` excludes CSV/XLSX exports, zips, logs and `.env`. Before pushing, check staged files for real emails.

## Deploy
`npm run build:zip`, then wp-admin → Plugins → Add New → Upload Plugin → replace → activate, on production. Take a Cloudways backup before anything non-trivial, and purge both cache layers (WP Rocket + Cloudflare) after deploying. No staging unless a change is genuinely risky.
