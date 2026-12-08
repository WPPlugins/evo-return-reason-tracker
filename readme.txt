=== EVO Return Reason Tracker for WooCommerce ===
Contributors: Strategic1dentity
Tags: ecommerce, orders, returns, refunds, reporting
Requires at least: 6.0
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 0.8.6
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Track structured return, refund, cancellation, and exchange reasons from store admin order workflows.

== Description ==

EVO Return Reason Tracker for WooCommerce helps store teams record and review structured reason data for order-related events.

The plugin is designed around admin workflows. It adds return reason tools to the Orders list, order edit screens, and a consolidated Return Reasons admin area with tracker, reason-management, and reporting tabs.

Features include:

* Return Reasons column on the Orders list.
* Reason badges and inline admin actions.
* Order edit screen event panel.
* Customizable reason library.
* Return tracker overview.
* Basic reports.
* CSV export.
* Soft-delete behavior for reason events.
* Compatibility with WooCommerce High-Performance Order Storage (HPOS).

This plugin is not a full customer-facing returns portal or RMA approval system.

= Data retention =

EVO Return Reason Tracker for WooCommerce preserves plugin data by default when the plugin is removed. Return reason events, reason library settings, plugin version options, and WooCommerce order notes are treated as operational records and are not automatically deleted by the uninstall handler.

== Installation ==

1. Upload the plugin files to the `/wp-content/plugins/evo-return-reason-tracker/` directory, or install the plugin ZIP through the WordPress Plugins screen.
2. Activate the plugin through the Plugins screen.
3. Confirm WooCommerce is installed and active.
4. Go to WooCommerce > Return Reasons.
5. Review the Reasons tab and configure reason choices.
6. Go to WooCommerce > Orders and confirm the Return Reasons column appears.

== Frequently Asked Questions ==

= What does EVO Return Reason Tracker for WooCommerce do? =

It helps admins record, review, filter, and export structured reason data for order-related events.

= Does it work with HPOS? =

Yes. The plugin is compatible with WooCommerce High-Performance Order Storage (HPOS), including HPOS order-list and order-edit workflows.

= Where do I assign a return reason? =

Reasons can be assigned from the Orders list, the order edit screen, and the Return Reasons tracker tab when an event still needs a reason.

= Can I customize the reason list? =

Yes. The Return Reasons admin area includes a Reasons tab for managing active reason choices.

= What happens to plugin data when the plugin is removed? =

EVO Return Reason Tracker for WooCommerce preserves its event data and reason settings by default. This helps avoid accidental loss of operational history tied to order workflows.

= Does this replace an RMA system? =

No. This plugin focuses on admin-side reason tracking and reporting. It does not provide a customer-facing return portal, shipping labels, or return approval automation.

== Screenshots ==

1. Return Reasons column and Add Reason controls in the WooCommerce Orders list.
2. Add a return reason from the Orders list using the structured event form.
3. Select an event type and reason from the configurable reason library.
4. View an assigned cancellation reason directly in the Orders list.
5. Review, add, or void return reason events from the WooCommerce order screen.
6. Configure active reasons, labels, and descriptions in the reason library.
7. Review tracked events and open the associated WooCommerce orders from the Return Tracker.
8. Filter return activity, review reason totals, and export matching events as CSV.

== Changelog ==

= 0.8.6 =
* Renamed the plugin and package to EVO Return Reason Tracker for WooCommerce.
* Aligned the WordPress.org slug, plugin directory, bootstrap filename, and text domain.
* Corrected the WordPress.org contributor username.
* Confirmed compatibility with WooCommerce High-Performance Order Storage (HPOS).

= 0.8.0 =
* Established the initial MVP baseline.
* Added admin order workflow reason tracking.
* Added reason manager, tracker, reports, and CSV export.
* Added consolidated Return Reasons admin navigation.
* Added conservative uninstall behavior that preserves plugin data by default.

== Upgrade Notice ==

= 0.8.6 =
Updates the plugin identity and package identifiers for its WordPress.org release and confirms HPOS compatibility.