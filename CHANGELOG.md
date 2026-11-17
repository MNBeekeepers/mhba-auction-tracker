# Changelog

All notable changes to this plugin. Versions follow the plugin header in `mhba-auction-tracker.php`.

## 0.1.0 (unreleased)

### Added
- Plugin skeleton with install/upgrade hook and a stored schema version (`mhba_auction_db_version`), ready for the custom tables in ADR-0001.
- Roles: **Auction manager** (`mhba_auction_manage`, `mhba_auction_operate`, `read`, `upload_files`) and **Auction volunteer** (`mhba_auction_operate`, `read`). Administrators get both auction capabilities. Deactivating keeps the roles; deleting the plugin removes them. The plugin owns these two roles' capabilities: each upgrade resets them to the defaults, so capabilities added by hand (e.g. with a role-editor plugin) are removed.
- **Events**: a non-public `mhba_auction_event` taxonomy, one term per banquet year, managed under Auction → Events. Auction → Settings picks the **current Event** (the first Event created becomes current automatically); Items and Packages saved without an Event are put in it.
- **Donors**: a non-public `mhba_auction_donor` post type (name, organisation, contact person, email, phone, address, notes), not tied to any Event so Donors carry over between years. The Donor list shows organisation, email and phone, and its search matches name, organisation, contact person and email. Donor names are stored as plain text, so a name like "Brød & Honning" isn't saved as `&amp;`.
- **Items**: a non-public `mhba_auction_item` post type in exactly one Event (defaults to the current Event; it can't be changed once the Item is numbered). Fields: title, description, Donor (required; pick one or type a new Donor's name), quantity (whole number, 1 or more), estimated value for the whole quantity (stored in cents), Pledged/Received, physical location, photo (featured image) and notes. Quantity below 1, a negative value or an unknown status is refused however it's saved (edit screen, REST or code). An Item can only be published once it has an Item number and a Donor; otherwise it is kept as a draft.
- **Item numbers** and **Package numbers** (`P1`, `P2`, …): assigned on an Item's first save, sequential per Event from 1, never reused. A database lock stops two simultaneous saves from getting the same number. Numbers and the Event a record was numbered in can't be edited or deleted by any route (edit screen, REST, Quick Edit or code). If numbering fails over REST, the Item is kept as a draft and the response is an error naming it.
- **Packages**: a non-public `mhba_auction_package` post type. Each new Item gets its own Package of one (title from the Item, kept in step while it matches). Packages can't be created, trashed or deleted by hand, and a Package holding an Item (even a trashed one) can't be deleted at all; it is deleted automatically when its last Item is deleted permanently.
- Item list columns: Item #, title, Donor, quantity, estimated value, Pledged/Received, Package # and Event; filters by Event and Pledged/Received; sortable by Item #. Package list shows and sorts by P #.
- REST routes `/wp-json/mhba-auction/v1/items` (with read-only `item_number`, `package_id`, `package_number`) and `/packages`, both requiring `mhba_auction_manage`. Creating an Item over REST requires a Donor and exactly one Event.
- **Auction** admin menu: Items, Add Item, Donors, Add Donor, Packages, Events and Settings. Clicking "Auction" now opens Items.
- The Event box on the edit screen is a single-choice dropdown instead of a tag box, and Events are no longer offered in Quick Edit. An Event that holds any Item or Package can't be deleted (from the Events screen or REST). Autosaves never assign numbers; only a real save does.
- REST routes `/wp-json/mhba-auction/v1/donors` and `/wp-json/mhba-auction/v1/events`. Reading and writing both require `mhba_auction_manage` (core would otherwise let anyone read published Donors).
- PHPUnit harness running in the wp-env tests container, and a release-zip build script.
