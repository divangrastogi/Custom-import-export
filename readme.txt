=== CPT Export & Import ===
Contributors:      yourname
Donate link:       https://example.com
Tags:              export, import, cpt, custom post types, migration
Requires at least: 5.8
Tested up to:      6.7
Requires PHP:      7.4
Stable tag:        1.0.0
License:           GPLv2 or later
License URI:       https://www.gnu.org/licenses/gpl-2.0.html

Export and import WordPress CPT data with provider-based extensibility.

== Description ==

Export and import WordPress Custom Post Type data with full support for post fields, meta data, taxonomies, featured images, and file attachments. Built with a provider-based architecture so developers can extend it to handle custom table data or proprietary data formats.

= Key Features =

* Export any public post type to a portable JSON format
* Import JSON files with three strategies: skip existing, update, or duplicate
* Dry-run mode to preview imports before committing
* **Provider Architecture** — register custom data providers via `cei_register_providers` action
* **Transformer System** — transform exported data before import via `cei_register_transformers`
* Media handling — featured images and file attachments are re-downloaded on import
* Full ACF field support — ACF field values in postmeta are included automatically
* WP-CLI commands — `wp cei export`, `wp cei import`, `wp cei log`, `wp cei list-providers`
* REST API — `/cei/v1/export`, `/cei/v1/import`, `/cei/v1/log`, `/cei/v1/providers`
* Extensive hook system — 25+ filters and 18 actions for customisation
* Batch processing — configurable batch size for large datasets
* Event log — tracks all export and import activity

= Extending with Providers =

To export or import custom table data alongside posts, create a class extending `CEI_Data_Provider` and register it:

```php
add_action('cei_register_providers', function ($registry) {
    $registry->register(new My_Custom_Provider());
});
```

See the `CEI_Data_Provider` class for the full API.

== Installation ==

1. Upload the `custom-export-import` folder to `/wp-content/plugins/`
2. Activate the plugin through the 'Plugins' screen
3. Go to **Settings → CPT Export & Import** to enable post types for export
4. Go to **Tools → Export CPT Data** to start exporting
5. Go to **Tools → Import CPT Data** to import previously exported JSON files

== Frequently Asked Questions ==

= Does this work with ACF fields? =

Yes. ACF field values stored in postmeta are included in exports and re-created on import automatically.

= Is media handled? =

Yes. Featured images, attachments, and files referenced in meta fields are re-downloaded from the source URL and attached to the imported post.

= Can I import into a different post type? =

Not directly. To change post types, create a transformer class extending `CEI_Transformer` and register it via the `cei_register_transformers` action.

= Are custom tables supported? =

Yes, via the provider architecture. Create a class extending `CEI_Data_Provider` to handle reading from and writing to custom tables.

== Changelog ==

= 1.0.0 =
* Initial release.
* Export/import any public post type.
* Provider architecture for custom data sources.
* Transformer system for data migration.
* Media handling with remote re-download.
* WP-CLI commands for headless operations.
* REST API endpoints for remote integrations.
* Settings page with configurable post types, strategy, and batch size.
* Event log for tracking all activity.
