# Changelog

All notable changes to this plugin. Versions follow the plugin header in `mhba-auction-tracker.php`.

## 0.1.0 (unreleased)

### Added
- **Events**: a non-public `mhba_auction_event` taxonomy, one term per banquet year, managed under **Auction → Events**. The first Event created becomes the **Current Event**; later Events don't change it. Events aren't queryable on the front end.
- **Auction → Settings**: a manager chooses the **Current Event** from the existing Events (WordPress Settings API, so `options.php` checks the nonce; saving needs `mhba_auction_manage`). Anything that isn't an existing Event is rejected and the Current Event is kept. The Events list has a **Current** column marking it. Deleting the Current Event clears the setting rather than picking another Event.
- Capability `mhba_auction_manage`, required to read, create, edit or delete Events (admin screen and REST `/wp-json/wp/v2/mhba_auction_event`; logged-out visitors get a 401). Administrators have it.
- **Auction manager** and **Auction volunteer** roles, created (or reset to current capabilities) when the plugin is activated or, after an in-place upgrade, on the next admin page load; kept on deactivation and removed when the plugin is deleted. Managers have `mhba_auction_manage` and `mhba_auction_run_event`; volunteers have only `mhba_auction_run_event` (event-night work, used from R2) and can't see the catalogue. Administrators have both capabilities.
- PHPUnit harness running in the wp-env tests container (`npm run test`), and a release-zip build script (`npm run build:zip`).
