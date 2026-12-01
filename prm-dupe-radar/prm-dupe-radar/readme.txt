=== PRM Dupe Radar ===
Contributors: prabinm
Tags: duplicates, custom post types, admin, content audit
Requires at least: 6.0
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Find duplicate posts across all public custom post types with a detailed admin report.

== Description ==

PRM Dupe Radar scans your WordPress site for duplicate content and presents the results in a grouped admin interface.

Each duplicate set shows:

* Post ID
* Title and slug
* Post type
* Status
* Categories
* All assigned taxonomies
* Published date
* Author name
* Edit, View, and Delete actions

Match duplicates by title, slug, or title + slug. Filter by post type or scan all public CPTs at once.

== Installation ==

1. Upload the `prm-dupe-radar` folder to `/wp-content/plugins/`.
2. Activate the plugin through the Plugins screen.
3. Open **PRM Dupe Radar** in the admin menu and click **Run Radar Scan**.

== Frequently Asked Questions ==

= What counts as a duplicate? =

By default, posts with the same title (case-insensitive) are grouped together. You can also match by slug or by both title and slug.

= Which post types are scanned? =

All public post types except attachments, revisions, and other internal WordPress types.

= Can I delete duplicates from the report? =

Yes. Each result row includes a Delete button. You can move the post to trash or permanently delete it using the confirmation popup.

== Changelog ==

= 1.1 =
* Fixed icon and text alignment of the How It Works, Need Help? and Run Radar Scan buttons.
* Aligned the Run Radar Scan button with the filter fields.
* Tested up to WordPress 7.1.5.
* Improved input sanitization in the delete request handler (Plugin Check warning).

= 1.0.2 =
* Fixed sidebar menu icon to use the PRM Dupe Radar logo.
* Fixed duplicate group and affected post counts showing previous scan values before running a new scan.
* Fixed last scanned date and time to respect the WordPress site timezone setting.

= 1.0.1 =
* Added Delete action for duplicate posts with a confirmation popup.
* Added permanent delete checkbox (skip trash) in the delete confirmation modal.
* Redesigned admin interface with summary cards, similarity badges, and improved layout.
* Added last scanned date, time, and scan duration tracking.
* Added How It Works and Need Help modals in the admin header.

= 1.0.0 =
* Initial release.
