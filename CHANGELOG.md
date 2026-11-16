# Changelog

All notable changes to this plugin. Versions follow the plugin header in `mhba-auction-tracker.php`.

## 0.1.0 (unreleased)

### Added
- Plugin skeleton with install/upgrade hook and a stored schema version (`mhba_auction_db_version`), ready for the custom tables in ADR-0001.
- Roles: **Auction manager** (`mhba_auction_manage`, `mhba_auction_operate`, `read`, `upload_files`) and **Auction volunteer** (`mhba_auction_operate`, `read`). Administrators get both auction capabilities. Deactivating keeps the roles; deleting the plugin removes them. The plugin owns these two roles' capabilities: each upgrade resets them to the defaults, so capabilities added by hand (e.g. with a role-editor plugin) are removed.
- PHPUnit harness running in the wp-env tests container, and a release-zip build script.
