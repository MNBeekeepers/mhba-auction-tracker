# All auction work happens on the website, not in wp-admin

Everyone who works the auction (Auction managers, Auction volunteers and, in phase 2, bidders) does it on logged-in Auction pages on mnbeekeepers.com, not in the WordPress dashboard. Only site administrators use wp-admin. The pages are responsive: they work on a phone, tablet or laptop. Event-night screens (Sales, Walk-ins, checkout) are designed phone-first, and the catalogue and printing laptop-first.

R1's catalogue was first built as wp-admin edit screens. Testing it showed that wp-admin is clunky for committee members and volunteers who aren't technical, and they wouldn't use it. A throwaway mock (branch `prototype/front-end-catalogue`) compared three website layouts for the catalogue on a phone. Q chose a searchable list where tapping an Item opens a form, shown side by side on a laptop.

## Shape

- **Gutenberg block pages under `/auction/`**: a parent `/auction/` page, with one child page per area (e.g. `/auction/catalogue/`, `/auction/sales/`, `/auction/checkout/`). Each page holds one plugin block that runs the screen. Q builds and lays out the pages in the block editor. This works under the current Beaver Builder theme and after the planned move off it.
- **Screens are JavaScript inside the block**, reading and writing through the plugin's REST API. A screen switches views (list → form) without a page reload. Each area keeps its own URL, so the back button and bookmarks work.
- **Business rules stay in PHP** (domain classes plus REST controllers), as now. The block is only a client, so every rule is enforced and tested once, at the REST seam, whichever way a change arrives (website, wp-admin, CSV import, MCP).
- **The way in**: the plugin adds an "Auction" link to the site menu, shown only to users with an auction role, similar to the members-area links. After login those users land on `/auction/`. They don't get the admin bar, and `/wp-admin` sends them back to `/auction/` once their screens exist on the website. Logged-out visitors to `/auction/` are asked to log in.
- **wp-admin screens stay as the administrator's fallback**, frozen (bug fixes only), until the website covers everything.

## Considered Options

- **Keep the catalogue in wp-admin and put only event-night screens on the website**: less rework, but the people cataloguing donations from December to February would be stuck in the screens they find unusable.
- **Several Beaver Builder pages with shortcodes**: ties the UI to the builder the site is moving away from.
- **One page with one block holding every screen**: a single cache rule and slightly faster switching, but no real URL per area and a broken back button.
- **A standalone app outside the theme**: loses the site's header, menu and login, which members already know.

## Consequences

- R1 is re-scoped to "Catalogue on the website" and its target moves from mid-December 2026 to early January 2027. R2 gives up scope before R3 slips.
- Auction roles must sit alongside a member's s2Member level instead of replacing it (#26), so this comes first.
- Writes are REST requests from logged-in users: each one checks a capability (`mhba_auction_manage` and friends) and carries the REST nonce (`X-WP-Nonce`), which proves the request came from our page. Auction managers get `upload_files`, so Item photos can be taken with a phone camera and land in the media library.
- Everything under `/auction/` must bypass both page caches: the plugin sends no-cache headers on those pages, and WP Rocket's "never cache" list and a Cloudflare bypass rule each get one entry for `/auction/*`. Screens fetch on demand. Any live refresh polls slowly (the interval is set by the ticket that needs it), given the 1 GB host.
- The latin1 round-trip tests extend to text entered through the website screens.
- Rules are tested at the REST and domain seam. The block's JavaScript gets no unit tests in v1; each ticket ends with a hands-on demo on a phone-width browser.
- The main flows are browser tests (`tests/browser/`, added 2026-12-31, #63): three of the four bugs R1's code review found were in what the scripts send and show while they wait, which no REST test can see. They stay few, one per flow, because each is slow next to a REST test.
