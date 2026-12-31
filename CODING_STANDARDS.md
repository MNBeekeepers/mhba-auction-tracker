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

- **Item rules live in Item intake; every write path calls it.** `MHBA_Auction_Item_Intake::problems()` checks a whole Item (each detail's rule, the Event, no typed number, the Package) and returns every problem keyed by field. REST, the edit screen and any later way in (such as the CSV import) hand it the submitted details, show its problems their own way and do their own writes. They never restate a rule. A new Item rule goes into Item intake, not into a route.
- **Defaults are filled in after the save, not refused.** No Event means the Current Event and no Donor means the Anonymous Donor, both set in `MHBA_Auction_Items::after_save`. That way every route gets them, including code that calls `wp_insert_post`.
- **REST validates in `rest_pre_insert_{post_type}`.** Core's posts controller saves the post *before* its meta and validates meta only then, so a meta error found later leaves a half-saved record. Refuse the whole request there with a 400 `rest_invalid_param`.
- **The edit screen keeps the old value.** An invalid field isn't saved, the rest are, and a redirect flag drives an admin notice naming what wasn't saved.
- **Post-save logic hooks `wp_after_insert_post`.** It fires once terms and meta are saved, on REST and the edit screen alike; `save_post` fires before REST has set them. `save_post_{type}` is right only for reading the submitted form (nonce + `edit_post` check first).
- **Check a stored ID before `get_post()`.** `get_post( 0 )` returns the global `$post` (in REST, the last post saved), not null, so a missing ID stored as meta looks like a real record. Write `$id ? get_post( $id ) : null`, as `MHBA_Auction_Packages::package_id` does.
- **System-assigned values can't be typed.** Register them with `auth_callback => '__return_false'`, refuse them in `rest_pre_insert`, and show them read-only in the details box.

## Auction page blocks

Each Auction page (ADR-0002) is one plugin block on a block-editor page under `/auction/`. Its class extends `MHBA_Auction_Page_Block`, which owns who sees the screen and the no-cache headers, so a new page supplies only its log-in message and its starting markup (`render_screen()`); its files live in `blocks/<AREA>/`. A page for volunteers too sets `CAPABILITY`. Every new page also gets an entry in `MHBA_Auction_Home_Block::areas()`, which is how people reach it from `/auction/`. `blocks/donors/` with `MHBA_Auction_Donors_Block` is the pattern for a list with a form (the open record in the URL, so the back button closes the form).

- **No build step.** The JavaScript is plain browser JS using the copies WordPress already loads: React as `wp.element` (`createElement`, hooks, `createRoot`), `wp.apiFetch`, `wp.i18n`, `wp.url`. No JSX, no npm packages, nothing compiled, so the release zip is still committed files only. Each script has a hand-kept `*.asset.php` listing its `wp-*` dependencies (what `@wordpress/scripts` would generate); add a dependency there when the script starts using another `wp.*` package.
- **One version, the plugin's.** Every block script and style carries `MHBA_AUCTION_VERSION` (read from the plugin header), so browsers fetch the new files after an update. `MHBA_Auction_Page_Block` adds it to `block.json` and to the scripts it registers with `register_script_file()`; put no `version` in a `block.json` or `*.asset.php`. `tests/test-block-files.php` checks every file in `blocks/`.
- **`block.json` holds the metadata** (name `mhba-auction-tracker/<area>`, `editorScript`, `style`, `supports`). The editor script registers only a placeholder `edit` and `save: () => null`: the block is dynamic.
- **The server decides who sees what.** `render_callback` returns a log-in prompt (with `wp_login_url()` back to the page) to logged-out visitors and a short message to users without the area's capability; only users with it get the container and the screen's script, which `render` enqueues (so it isn't listed as `viewScript` in `block.json`, which would load it for everyone). Nothing about the data goes in the page for anyone else. Test this at the render seam: `do_blocks()` on the page after `go_to()`.
- **Data comes from REST only,** through `wp.apiFetch`, which adds the REST nonce (`X-WP-Nonce`) itself; the REST controllers still check the capability on every request. What a screen needs that a route lacks (a Donor's name on an Item, say) becomes a read-only `register_rest_field` on the domain class, tested at the REST seam.
- **Lists show every record outside the Trash.** REST collections return only published posts unless asked, and Items can be drafts (wp-admin's Save Draft, or a REST create without `status`). A list asks for `status: 'publish,draft,pending,private'`, as `view.js` does, so its rows and counts match the catalogue.
- **Lists cost a fixed number of queries.** Ask for up to 100 per request (`per_page`, `_fields`, following `X-WP-TotalPages`), and load linked records for the whole page at once (see `MHBA_Auction_Items::load_donors_and_packages`). A test compares the query count for a short and a longer list.
- **Never page-cached.** A page carrying the block adds `wp_get_nocache_headers()` through `wp_headers` (which runs after the main query) and defines `DONOTCACHEPAGE` for WP Rocket. Production also excludes `/auction/*` in WP Rocket and Cloudflare (#8).
- **Phone-first CSS** in the block's `style.css`, every class prefixed `mhba-auction-<area>__` (`tests/test-block-files.php` checks), colours as custom properties on the block wrapper: one column with 44 px+ tap targets at 360 px and no sideways scroll; side-by-side from 800 px. Support `align: wide/full` so the page can give a laptop layout room. Check 360 px in Chrome's device toolbar (F12, then Ctrl+Shift+M); an agent runs `npm run browse -- <path> --width=360`, which reports sideways scroll.
- **Errors sit beside the control that caused them.** A failed save shows its message next to the button or field the person just used, not at the top of a panel, where a long list pushes it out of view and the button looks dead.
- **Messages use the glossary's words.** Whatever a person reads says Event, Item, Package, Donor; a core error worded as "term", "taxonomy" or "post" that can reach a screen gets reworded where the plugin's REST controller returns it (see `MHBA_Auction_REST_Events_Controller::create_item`).
- **A save sends what the screen is assuming.** Whatever the screen shows and the server would otherwise look up at save time, such as the Event, goes in the request: another manager may have changed it since the page loaded.
- **A form is locked while it saves.** Its fields sit in a `fieldset` disabled until the answer arrives (see `ItemForm`), so "Saved." is never shown over something typed since, and the answer never overwrites it. Focus goes back where it was.
- **Browser tests for the main flows, no unit tests for the block JavaScript in v1** (ADR-0002; the Node dev scripts in `bin/` may have unit tests, in `tests/js/`). Every rule lives in PHP and is tested there. `tests/browser/` clicks through each main flow; a new flow, or a fix to what a script sends or shows while it waits, gets a test there. Each ticket still ends with a hands-on demo at phone width.

## Raw SQL and the object cache

Production runs Redis as a persistent object cache, so a value read through WordPress's API may be another request's stale copy.

- **Counters and claims are one statement.** Read-then-write through `get_*_meta` / `update_*_meta` can hand two requests the same value. Use a single `UPDATE … LAST_INSERT_ID( value + 1 )` and read `LAST_INSERT_ID()` on the same connection, and read it only after an UPDATE that changed exactly one row (see `MHBA_Auction_Items::claim_next_number`).
- **Clear the cache after raw SQL** on a meta table: `wp_cache_delete( $id, 'term_meta' )` / `'post_meta'`.
- **Queries stay cheap** (1 GB host): ask for only what the screen uses (`no_found_rows`, `update_post_meta_cache => false`, `update_post_term_cache => false` when only IDs and titles are needed).

## Text and charset

The production database is latin1. Every record that stores free text has a test that round-trips `&` and non-ASCII characters (e.g. `Brød & Honning`) through its real write path, REST or the edit screen.

Core stores term names HTML-escaped (`&` as `&amp;`). An Event name sent out as text (REST fields, `data-` attributes, `sprintf` into an escaped message) goes through `MHBA_Auction_Events::plain_name()`; JavaScript reading core's term routes decodes with `wp.htmlEntities.decodeEntities`.

## Tests

- **Seams:** REST routes (`WP_Test_REST_TestCase`, dispatching requests), the edit screen (`edit_post()` with a faked `$_POST`), and list hooks (`manage_*` filters, `restrict_manage_posts`, `wp_edit_posts_query`). Tests assert what a manager sees or what the API returns, not private methods.
- **A `refactor:` commit changes no behaviour.** Its proof is the existing tests staying green unchanged. A behaviour that appears along the way (a newly flagged field, a new error) gets its own commit, with its test written first, so the history shows which commit changed what a manager sees.
- **Item intake is a seam.** The Item rules are tested through `MHBA_Auction_Item_Intake::problems()` (`tests/test-item-intake.php`). Route tests cover only what the route adds, such as how it shows problems (REST's 400 with `data.params`, the edit-screen notice).
- **Re-register in `set_up`.** The WordPress test library unregisters meta keys after each test, so tests call the domain class's `register()`.
- **A fix lands with a test that goes red without it.** Check it with `npm run test:mutate -- <file> '<sed expression>' --filter <test>`, which runs the tests green, applies the break, checks they go red, and always restores the file.
- **Fixtures are obviously fake** (example.com, "Example Apiary").
