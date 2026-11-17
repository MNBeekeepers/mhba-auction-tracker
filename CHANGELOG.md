# Changelog

All notable changes to this plugin. Versions follow the plugin header in `mhba-auction-tracker.php`.

## 0.1.0 (unreleased)

### Added
- **Events**: a non-public `mhba_auction_event` taxonomy, one term per banquet year, managed under **Auction → Events**. The first Event created becomes the **Current Event**; later Events don't change it. Events aren't queryable on the front end.
- Capability `mhba_auction_manage`, required to read, create, edit or delete Events (admin screen and REST `/wp-json/wp/v2/mhba_auction_event`; logged-out visitors get a 401). Administrators have it; the dedicated roles come later.
- PHPUnit harness running in the wp-env tests container (`npm run test`), and a release-zip build script (`npm run build:zip`).
