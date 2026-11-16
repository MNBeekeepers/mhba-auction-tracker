# Changelog

All notable changes to this plugin. Versions follow the plugin header in `mhba-auction-tracker.php`.

## 0.1.0 (unreleased)

### Added
- Plugin skeleton with install/upgrade hook and a stored schema version (`mhba_auction_db_version`), ready for the custom tables in ADR-0001.
- Roles: **Auction manager** (`mhba_auction_manage`, `mhba_auction_operate`, `read`, `upload_files`) and **Auction volunteer** (`mhba_auction_operate`, `read`). Administrators get both auction capabilities. Deactivating keeps the roles; deleting the plugin removes them. The plugin owns these two roles' capabilities: each upgrade resets them to the defaults, so capabilities added by hand (e.g. with a role-editor plugin) are removed.
- **Events**: a non-public `mhba_auction_event` taxonomy, one term per banquet year, managed under Auction → Events. Auction → Settings picks the **current Event** (the first Event created becomes current automatically); Items and Packages saved without an Event are put in it.
- **Donors**: a non-public `mhba_auction_donor` post type (name, organisation, contact person, email, phone, address, notes), not tied to any Event so Donors carry over between years. The Donor list shows organisation, email and phone, and its search matches name, organisation, contact person and email. Donor names are stored as plain text, so a name like "Brød & Honning" isn't saved as `&amp;`.
- **Auction** admin menu grouping Donors, Add Donor, Events and Settings.
- REST routes `/wp-json/mhba-auction/v1/donors` and `/wp-json/mhba-auction/v1/events`. Reading and writing both require `mhba_auction_manage` (core would otherwise let anyone read published Donors).
- PHPUnit harness running in the wp-env tests container, and a release-zip build script.
