# Catalogue as custom post types, event-night records as custom tables

Donors, Items and Packages are custom post types, and Event is a taxonomy term. They are slow-changing catalogue records that benefit from the admin editor, the media library for photos, and REST for free. Paddles, Sales, Payments, Raffle results and Donor contacts live in custom tables (prefixed `mhba_auction_`). They are transactional rows that get summed at checkout and in reports. Storing them as post meta would turn every Balance into a stack of `postmeta` joins on a 1 GB host, and nothing ties a Payment's multiple Paddles together inside one record.

## Considered Options

- **Everything as custom post types**: the most WordPress-native option and no schema migrations, but totals and the many-to-many Payment ↔ Paddle relationship become slow and fragile on post meta.
- **Everything in custom tables**: fast, but it gives up the editor screens and photo handling the committee needs for cataloguing.

## Consequences

The plugin owns schema creation and upgrades (`dbDelta` on activation and version bump). The custom tables must be created with an explicit charset/collation, and the non-ASCII round-trip tests on the latin1 production database cover them as well as the posts.
