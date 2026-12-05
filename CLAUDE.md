# MHBA Auction Tracker — Claude Code project

A WordPress plugin for tracking the silent/live auction at MHBA's annual banquet (Minnesota Hobby Beekeepers Association, mnbeekeepers.com). Repo: `quilaho/mhba-auction-tracker` (private; moved from the MNBeekeepers org, whose old URLs redirect). Developed in WSL2 (Debian) at `~/mhba-auction-tracker`.

Q (Quintin Holmberg) is MHBA's Vice President and runs the website. He is a data/analytics consultant, not a career WordPress developer — prefer the simplest safe approach, and explain WordPress-specific choices briefly when making them.

## Target site
- WordPress core 7.0, PHP 8.4, MariaDB 10.5 (charset **latin1** — watch for mojibake; test non-ASCII names). Redis object cache, WP Rocket + Cloudflare page caching (bidding/live views must not be page-cached).
- Theme: Beaver Builder child theme (`bb-theme-child`). Membership: s2Member Pro.
- Hosted on a small Cloudways box (1 GB RAM): keep queries cheap, no long-running PHP, no polling faster than needed.
- Sibling repo `quilaho/mhba` (Windows: `C:\Users\quint\Claude\Projects\MHBA`) holds MHBA's other plugins and the site reference docs (`docs/wordpress-site.md`). If member data is needed, use its REST route `/wp-json/mhba/v1/members` rather than copying code or data.

## Local development
- Local WordPress runs in Docker via **wp-env** (`.wp-env.json`, pinned to WP 7.0 / PHP 8.4). PHP and Composer are **not** installed in WSL — run PHP tooling inside the containers:
  - `npm run env:start` / `npm run env:stop` — site at http://localhost:8888 (admin/password), tests site at :8889
  - `npm run wp -- <wp-cli args>` — WP-CLI in the dev container. Add `--user=admin` when saving posts with terms: with no user, core drops `tax_input`, so the Item lands in the Current Event
  - `npm run seed` — fake demo data for a ticket's demo (Current Event, Donors, Items, `/auction/` pages); safe to rerun. Extend `bin/seed-demo.php` when a ticket needs more
  - `npm run test` — the PHPUnit suite (`tests/test-*.php`, WordPress's own test library) in the tests container. Starts wp-env if needed and prints only PHPUnit's output, so read it whole. Pass PHPUnit args after `--`, e.g. `npm run test -- --filter current_event`; a filter that matches nothing fails
  - `npm run test:mutate -- <file> '<sed expr>' --filter <test>` — prove a test can go red (see `bin/mutate.sh`)
  - `npm run lint` — WordPress Coding Standards (`phpcs.xml.dist`); `npm run lint:fix` fixes what it can. CI (`.github/workflows/ci.yml`) runs lint and tests on every PR
  - `npm run composer -- install` — install the PHPUnit and PHPCS dev dependencies into `vendor/` (once, or after `composer.json` changes)
  - `npm run build:zip` — release zip in `build/`, built from committed files only (see `.gitattributes`)
  - `npm run browse -- <path> [--width=360] [--user=<login>] [--steps=<demo.cjs>]` — open a local page in headless Chrome, logged in, and list console errors, failed requests and sideways scroll; `--steps` clicks through a demo (see `bin/browse.cjs`). Use it to check a screen and before handing Q a demo
- If Windows Chrome can't load localhost:8888 but `curl` from WSL can, WSL's localhost forwarding has dropped (an open tab then looks like dead buttons): Q runs `wsl --shutdown` in PowerShell, then `npm run env:start`.
- WordPress core source (to check core behaviour): `~/.wp-env/wp-env-mhba-auction-tracker-*/WordPress/`, readable with Grep/Read from WSL.
- The repo root is the plugin directory (`mhba-auction-tracker/`); main file `mhba-auction-tracker.php`.

## Conventions
- WordPress-native first: custom post types / taxonomies / post meta, REST API, capabilities, nonces, `$wpdb->prepare`. Custom tables only if an ADR justifies it.
- Block editor: native features (block supports, styles, `block.json`, patterns) over inline CSS hacks.
- Prefix everything `mhba_auction_` / `MHBA_Auction` / text domain `mhba-auction-tracker`.
- Escape on output, sanitize on input, check capabilities on every write path.
- Never number-prefix new folders or files.
- **CODING_STANDARDS.md**: read before adding a catalogue post type, a REST or edit-screen save path, raw SQL, or tests for them. It holds the WordPress pitfalls and the review rules.

## Data sensitivity
Bidder data (names, emails, phones, paddle numbers, amounts owed/paid) is member PII. Never commit real bidder or member data — fixtures use obviously fake data. `.gitignore` excludes CSV/XLSX exports, zips, logs and `.env`. Before pushing, check staged files for real emails.

## Deploy
Zip → wp-admin → Plugins → Add New → Upload Plugin → replace → activate, on production. Versioned zip names (`mhba-auction-tracker-x.y.z.zip`); bump the plugin header version and `CHANGELOG.md` together. Take a Cloudways backup before anything non-trivial, and purge both cache layers (WP Rocket + Cloudflare) after deploying. No staging unless a change is genuinely risky.

## Workflow: Matt Pocock's skills

We build with Matt Pocock's skills (the `mattpocock-skills` plugin), following its flow:

1. **Spec**: `docs/PRD.md`, sharpened with `/grill-with-docs` (which also maintains `GLOSSARY.md` and `docs/adr/`). One PRD for the whole product, organised by release; the release issue (e.g. #1 for R1) is the parent.
2. **Tickets**: `/to-tickets` breaks a release into **tracer-bullet** tickets — each a thin end-to-end slice, demoable on its own, sized to fit one fresh context window — published as sub-issues with native blocked-by links.
3. **Build**: `/implement #N` in a fresh session on a `feat/<N>-<slug>` branch. It drives `/tdd` (red-green-refactor, one behaviour at a time, small commits) at the agreed seam, then `/mattpocock-skills:code-review` against `main` with the ticket as the spec. Always Matt's skill (Standards + Spec reviews), never the built-in `/code-review`.
4. **Ship**: PR with its body written by `/mattpocock-skills:pr` (Matt's skill, never another `pr` skill), merge, pick the next ticket on the **frontier** (all blockers closed).
5. **Improve**: `/retro` after a session that went badly. `/ask-matt` when unsure which skill fits.

Q is new to this workflow, so coach as we go:
- Name where we are in the flow and the next step. Many of these skills are user-invoked only, so give Q the exact command to type.
- Call out drift the moment it appears: a ticket outgrowing one context window, tests written after the code, layer-by-layer tickets, a session juggling several tickets. Propose the in-flow fix (split the ticket, return to red, start a fresh session).
- Explain briefly *why* a step exists the first time it comes up.

## Agent skills

### Issue tracker

Issues and specs live in GitHub Issues on `quilaho/mhba-auction-tracker` (via `gh`). See `docs/agents/issue-tracker.md`.

When a session starts work on a GitHub issue, rename the session to `#<n> <issue title>`, without the release prefix (e.g. `#18 Every Item gets a Package of one`), before anything else.

### Triage labels

Default vocabulary: `needs-triage`, `needs-info`, `ready-for-agent`, `ready-for-human`, `wontfix`. See `docs/agents/triage-labels.md`.

### Domain docs

Single-context: `GLOSSARY.md` + `docs/adr/` at the repo root, created lazily. See `docs/agents/domain.md`.
