# Changelog

All notable changes to this plugin. Versions follow the plugin header in `mhba-auction-tracker.php`.

## 0.1.0 (unreleased)

### Added
- **Events**: a non-public `mhba_auction_event` taxonomy, one term per banquet year, managed under **Auction → Events**. The first Event created becomes the **Current Event**; later Events don't change it. Events aren't queryable on the front end.
- **Auction → Settings**: a manager chooses the **Current Event** from the existing Events (WordPress Settings API, so `options.php` checks the nonce; saving needs `mhba_auction_manage`). Anything that isn't an existing Event is rejected and the Current Event is kept. The Events list has a **Current** column marking it. Deleting the Current Event clears the setting rather than picking another Event.
- **Donors**: a non-public `mhba_auction_donor` post type under **Auction → Donors** (between Events and Settings). A Donor has a name plus organisation, contact person, email, phone, address and notes, edited in a **Contact details** box on the classic edit screen. Donors aren't tied to an Event, so they carry over between years. The Donor list shows organisation, contact person, email and phone, and its search (also REST `?search=`) matches name, organisation, contact person and email. Details are stripped of markup; names keep `&` and non-ASCII characters exactly (e.g. "Brød & Honning"). An invalid email is refused (REST 400; on the edit screen it isn't saved and a notice says so). Reading, creating, editing or deleting Donors, in wp-admin or over REST `/wp-json/wp/v2/mhba_auction_donor`, needs `mhba_auction_manage`; Donors aren't queryable on the front end or in site search.
- Capability `mhba_auction_manage`, required to read, create, edit or delete Events (admin screen and REST `/wp-json/wp/v2/mhba_auction_event`; logged-out visitors get a 401). Administrators have it.
- **Auction manager** and **Auction volunteer** roles, created (or reset to current capabilities) when the plugin is activated or, after an in-place upgrade, on the next admin page load; kept on deactivation and removed when the plugin is deleted. Managers have `mhba_auction_manage` and `mhba_auction_run_event`; volunteers have only `mhba_auction_run_event` (event-night work, used from R2) and can't see the catalogue. Administrators have both capabilities.
- PHPUnit harness running in the wp-env tests container (`npm run test`), and a release-zip build script (`npm run build:zip`).
