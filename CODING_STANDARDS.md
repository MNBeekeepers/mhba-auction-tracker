# Coding standards

Rules a reviewer applies to every diff, and an implementer reads before touching the areas below. `npm run lint` (WordPress Coding Standards, `phpcs.xml.dist`) already enforces escaping, sanitising, nonces, `$wpdb->prepare`, prefixes and the text domain; this file holds the judgement calls and the WordPress behaviour no linter knows. Each rule carries its reason, so a case it doesn't fit can be argued.

## Catalogue post types (Donors, Items, Packages)

Donors (`includes/class-mhba-auction-donors*.php`) and Items (`includes/class-mhba-auction-items*.php`) are the pattern: a domain class (post type, meta, rules) and an `_Admin` class (edit screen, list).

- **Non-public, read-gated.** `public => false`, every capability mapped to `MHBA_Auction_Capabilities::MANAGE`, and `rest_controller_class => 'MHBA_Auction_REST_Catalogue_Controller'`. Core lets anyone read published posts over REST; the shared controller makes reading need the same capability as writing.
- **Classic edit screen.** Catalogue records are forms, not page content: `use_block_editor_for_post_type` returns false, core's Custom Fields box (`postcustom`) is removed, and the details live in one meta box built from the domain class's `fields()`.
- **One Event.** A post type in the Events taxonomy chooses its Event from a select in its own details box. Events keep `meta_box_cb => false` and `show_in_quick_edit => false`, because core's tag box, quick edit and bulk edit all allow several Events. The domain class also enforces one Event on save, for code paths no screen controls.
- **Menu.** Add the list under Auction via `MHBA_Auction_Admin` (`show_in_menu => false` on the post type) and to `post_type_urls()`, so the entry stays highlighted while editing.
- **Plain-text titles.** For users without `unfiltered_html` (managers), core's kses filter stores `&` as `&amp;`. Store titles with `sanitize_text_field` in `wp_insert_post_data`, as `save_name_as_plain_text` / `save_description_as_plain_text` do.
- **One rule for who can delete.** When a record can't be trashed or deleted in some state (a Package still holding an Item), the `map_meta_cap` check for `delete_post` and the `pre_trash_post` / `pre_delete_post` guards call one shared predicate. If they disagree, the capability lets the request through, the guard refuses it, and core stops with "Error in deleting the item." (REST answers 500). Test deleting from the Trash view as well as trashing.
- **Photos are featured images.** Add the post type to the theme's `post-thumbnails` list, never narrow it: `add_theme_support( 'post-thumbnails', array( ... ) )` replaces "all post types" with that list (see `MHBA_Auction_Items::support_photos`).

## Saving and validation

- **One rule per field, shared by REST and the edit screen.** The domain class owns it (e.g. `MHBA_Auction_Items::invalid_detail`); the admin class calls it rather than restating it.
- **REST validates in `rest_pre_insert_{post_type}`.** Core's posts controller saves the post *before* its meta and validates meta only then, so a meta error found later leaves a half-saved record. Refuse the whole request there with a 400 `rest_invalid_param`.
- **The edit screen keeps the old value.** An invalid field isn't saved, the rest are, and a redirect flag drives an admin notice naming what wasn't saved.
- **Post-save logic hooks `wp_after_insert_post`.** It fires once terms and meta are saved, on REST and the edit screen alike; `save_post` fires before REST has set them. `save_post_{type}` is right only for reading the submitted form (nonce + `edit_post` check first).
- **Check a stored ID before `get_post()`.** `get_post( 0 )` returns the global `$post` (in REST, the last post saved), not null, so a missing ID stored as meta looks like a real record. Write `$id ? get_post( $id ) : null`, as `MHBA_Auction_Packages::package_id` does.
- **System-assigned values can't be typed.** Register them with `auth_callback => '__return_false'`, refuse them in `rest_pre_insert`, and show them read-only in the details box.

## Raw SQL and the object cache

Production runs Redis as a persistent object cache, so a value read through WordPress's API may be another request's stale copy.

- **Counters and claims are one statement.** Read-then-write through `get_*_meta` / `update_*_meta` can hand two requests the same value. Use a single `UPDATE … LAST_INSERT_ID( value + 1 )` and read `LAST_INSERT_ID()` on the same connection, and read it only after an UPDATE that changed exactly one row (see `MHBA_Auction_Items::claim_next_number`).
- **Clear the cache after raw SQL** on a meta table: `wp_cache_delete( $id, 'term_meta' )` / `'post_meta'`.
- **Queries stay cheap** (1 GB host): ask for only what the screen uses (`no_found_rows`, `update_post_meta_cache => false`, `update_post_term_cache => false` when only IDs and titles are needed).

## Text and charset

The production database is latin1. Every record that stores free text has a test that round-trips `&` and non-ASCII characters (e.g. `Brød & Honning`) through its real write path, REST or the edit screen.

## Tests

- **Seams:** REST routes (`WP_Test_REST_TestCase`, dispatching requests), the edit screen (`edit_post()` with a faked `$_POST`), and list hooks (`manage_*` filters, `restrict_manage_posts`, `wp_edit_posts_query`). Tests assert what a manager sees or what the API returns, not private methods.
- **Re-register in `set_up`.** The WordPress test library unregisters meta keys after each test, so tests call the domain class's `register()`.
- **A fix lands with a test that goes red without it.** Check it with `npm run test:mutate -- <file> '<sed expression>' --filter <test>`, which runs the tests green, applies the break, checks they go red, and always restores the file.
- **Fixtures are obviously fake** (example.com, "Example Apiary").
