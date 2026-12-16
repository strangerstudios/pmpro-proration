=== Paid Memberships Pro: Proration Add On ===
Contributors: strangerstudios
Tags: pmpro, paid memberships pro, members, memberships, prorated, prorate, proration, upgrade, downgrade
Requires at least: 3.0
Tested up to: 7.2
Stable tag: 1.0.8

Simple proration for membership upgrades and downgrades to maintain a member's payment date and adjust initial payment at membership checkout.

== Description ==
When a member chooses to upgrade, they are charged a pro-rated amount for the new membership level immediately and the member's current payment date is maintained.

When a member chooses to downgrade, the initial payment is $0 and the downgrade is delayed until the next payment date. The member's current payment date is maintained.

Downgrades are defined as having an average subscription cost per day less than the current level, but can be altered via filters.

For sites that are not yet upgraded to PMPro v3.0, a limitation of this code is that if a member upgrades twice within one pay period, only the last payment will be considered with the prorating. This could be handled by summing the total of all orders within the pay period, but this could cause conflicts on sites that have multiple unrelated orders (pmpro-addon-packages or similar customizations) and payments on edge dates might be accidentally included or not included in the sum.
For sites that are using PMPro v3.0+, prorated amounts are calculated based on the user's active subscriptions.

== Installation ==

1. Upload the `pmpro-proration` folder to the `/wp-content/plugins/` directory.
1. Activate the plugin through the 'Plugins' menu in WordPress.

== Changelog ==
= 1.0.8 - 2026-12-16 =
* BUG FIX: Fixed an issue where members switching from a subscription to a lower-priced one-time level were never charged for it. These members now switch to the new level immediately and pay its price minus credit for unused time. #49 (@dparker1005)

= 1.0.7 - 2026-12-08 =
* BUG FIX: Fixed the old level ID passed to the `pmpro_have_same_payment_period` filter being empty on PMPro v3.0 and later. #46 (@dparker1005)
* BUG FIX: Members whose most recent payment was refunded no longer receive proration credit for it when changing levels. #47 (@dparker1005)
* BUG FIX: Fixed members being able to keep a downgraded level for free by cancelling after scheduling a delayed downgrade. Also fixed more than one pending downgrade being processed for the same level. #48 (@dparker1005)

= 1.0.6 - 2026-11-18 =
* BUG FIX: Proration is now skipped when the member's current subscription has no next payment date or it is in the past, which could charge $0 and start the new subscription on a past date. #42 (@dparker1005)

= 1.0.5 - 2026-09-29 =
* SECURITY: Improved sanitization and escaping throughout the plugin to resolve Plugin Check security findings. #41 (@dparker1005)

= 1.0.4 - 2026-05-28 =
* BUG FIX: Fixed an issue where proration could credit a user for a recurring payment they had not actually paid when their subscription was past due on PMPro v3.6 or later. The Add On now skips proration entirely for past-due subscriptions and lets the checkout proceed at full price. #40 (@dparker1005)
* BUG FIX: Fixed an issue where a delayed downgrade could be processed prematurely when a recurring payment failed on PMPro v3.6 or later. Delayed downgrades now process when the subscription's next recurring payment is successfully collected (`pmpro_subscription_payment_completed`) instead of when an order is created (`pmpro_added_order`). #40 (@dparker1005)

= 1.0.3 - 2026-05-04 =
* ENHANCEMENT: Updated all 5 delayed-downgrade email templates to use the new Liquid `{{ variable }}` syntax when running PMPro 3.7 or later, while still falling back to the legacy `!!variable!!` syntax on older versions of PMPro. Default email bodies now use the same `wp_kses_post( __( ... ) )` pattern as PMPro core. #36 (@dparker1005)
* BUG FIX: Fixed an issue where the delayed downgrade level could be incorrectly recorded as the level being downgraded from (instead of the level being downgraded to) on Stripe onsite checkouts when the Affiliates Add On was active. #37 (@dwanjuki)

= 1.0.2 - 2025-12-16 =
* ENHANCEMENT: Now showing the correct email template variables when editing "delayed downgrade" email templates. #32 (@MaximilianoRicoTabo)
* BUG FIX: Fixed broken order links on the "Delayed Downgrades" member edit panels when using PMPro v3.6+. #34 (@dparker1005)

= 1.0.1 - 2025-02-05 =
* BUG FIX/ENHANCEMENT: Now setting profile start dates directly on level objects for sites running PMPro v3.4+ to avoid conflicts with custom code. #29 (@dparker1005)
* BUG FIX: Fixed the `!!edit_member_downgrade_url!!` email template variable generating an incorrect URL. #27 (@dwanjuki) 
* BUG FIX: Fixed incorrect text domains for localized strings. #31 (@andrewlimaza)

= 1.0 - 2024-03-21 =
* FEATURE: Now fully supporting delayed downgrades for PMPro v3.0+. #24 (@dparker1005)
* ENHANCEMENT: Improved proration accurancy by using the subscriptions table in PMPro v3.0+ to calculate the prorated amount. #24 (@dparker1005)
* ENHANCEMENT: Added localization support. (@dparker1005)
* BUG FIX/ENHANCEMENT: Now showing prorated level cost after applying a discount code. #4 (@TravisHardman)
* BUG FIX/ENHANCEMENT: Improving the accuracy of the `pmprorate_isDowngrade()` and `pmprorate_have_same_payment_period()` functions. #21 (@dparker1005)
* BUG FIX/ENHANCEMENT: When using PMPro v3.0+, prorations now only happen between levels in the same "one level per user" level group. #24 (@dparker1005)
* BUG FIX: Fixed issue where users would not keep their old membership level when downgrading. #14 (@dparker1005)
* BUG FIX: Fixed issue where users could be charged more than the original level cost if checking out for a level with a different billing period and previous recurring orders are missing. #11 (@dparker1005)
* BUG FIX: Fixed issue where users could receive a free initial payment if upgrading to a level with the same billing period and previous recurring orders are missing. #11 (@dparker1005)
* BUG FIX: Fixed issue where subscriptions purchased during a downgrade would charge 1 payment period from the downgrade. Instead, the first recurring payment is now charged on the "next payment date" for the old subscription. (@ideadude)
* REFACTOR: Moved code into separate files for clarity. #23 (@dparker1005)
* DEPRECATED: Deprecated old functions that are not called. #22 (@dparker1005)

= .3.1 =
* BUG FIX: Added a check to the filter of pmpro_checkout_level to bail if no level.

= .3 =
* IMPORTANT NOTE: The logic and math for prorating has been updated. See the changelog below and our blog post here (https://www.paidmembershipspro.com/proration-add-on-update-v-3/) for more information.
* BUG FIX/ENHANCEMENT: Now using the subtotal (pretax amount) when calculating credits for prorating.
* BUG FIX/ENHANCEMENT: Added pmprorate_trim_timestamp function and using it so proration calculations are more consistent day to day.
* BUG FIX/ENHANCEMENT: Remove unneeded quotes for startdate in pmpro_checkout_start_date filter
* BUG FIX/ENHANCEMENT: Added pmprorate_have_same_payment_period function and using it when deciding which proration option to use.
* BUG FIX/ENHANCEMENT: The logic for how the profile start date is adjusted has been changed when checking out for a level with a different pay period. In these cases, the start date is not adjusted. By default, the new subscription starts after one pay period (based on the new level the user is checking out for).
* ENHANCEMENT: WordPress code style
* ENHANCEMENT: Wrap database queries in $wpdb->prepare()
* ENHANCEMENT: Use date_i18n() consistently
* ENHANCEMENT: Use wpdb->update() in place of raw SQL
* ENHANCEMENT: Make translation ready

= .2 =
* Downgrade function updated to assume level order based on initial payments. Be sure to edit this to your needs.
* Fixed issue where the existing subscription date was not being used.

= .1 =
* First version.