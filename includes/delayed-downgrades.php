<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Only run this downgrade code if using PMPro v3.0+.
 *
 * @since 1.0
 */
function pmprorate_init_downgrades() {
	// Make sure that we are using PMPro v3.0+.
	if ( ! class_exists( 'PMPro_Subscription' ) ) {
		return;
	}

	// Hook functions to set up downgrades.
	add_action( 'pmpro_added_order', 'pmprorate_added_order_mark_order_as_downgrade' ); // Running after order is created so that we can update metadata.
	add_filter( 'pmpro_checkout_before_change_membership_level', 'pmprorate_checkout_before_change_membership_level_remember_downgrade', 20, 2 ); // Priority 20 to run after offsite payment gateway redirects.

	// Hook functions to process downgrades.
	add_action( 'pmpro_subscription_payment_completed', 'pmprorate_subscription_payment_completed_process_downgrade' ); // Process a scheduled downgrade when the subscription's next recurring payment is successfully collected.
	add_action( 'pmpro_membership_pre_membership_expiry', 'pmprorate_membership_pre_membership_expiry', 10, 2 );

	// Hook function to remove downgrade if the corresponding level is lost.
	add_action( 'pmpro_after_all_membership_level_changes', 'pmprorate_after_all_membership_level_changes_check_downgrades' );

	// Hook functions to show notices about downgrades.
	add_action( 'pmpro_invoice_bullets_bottom', 'pmprorate_invoice_bullets_buttom_downgrades', 10, 1 );
	add_filter( 'pmpro_membership_expiration_text', 'pmprorate_membership_expiration_text_downgrades', 10, 3 );
	add_filter( 'pmpro_member_edit_panels', 'pmprorate_member_edit_panels_downgrades', 10, 1 );

}
add_action( 'init', 'pmprorate_init_downgrades' );

/**
 * After an order is created, check the global $pmprorate_is_downgrade variable.
 * If it is set, then mark the order as a downgrade to be scheduled later.
 *
 * @since 1.0
 *
 * @param MemberOrder $order The order object.
 */
function pmprorate_added_order_mark_order_as_downgrade( $order ) {
	global $pmprorate_is_downgrade;

	// If we don't have an order, bail.
	if ( empty( $order ) || empty( $order->id ) ) {
		return;
	}

	// Get the level for this order.
	$level = $order->getMembershipLevelAtCheckout();

	// Update order meta.
	if ( ! empty( $pmprorate_is_downgrade ) ) { // This will only ever be set before PMPro v3.4.
		update_pmpro_membership_order_meta( $order->id, 'pmprorate_is_downgrade', $pmprorate_is_downgrade );
	} elseif( ! empty( $level->pmprorate_is_downgrade ) ) { // This will only ever be set after PMPro v3.4.
		update_pmpro_membership_order_meta( $order->id, 'pmprorate_is_downgrade', $level->pmprorate_is_downgrade );
	}
}

/**
 * Bail from the checkout process when a user is downgrading. The downgrade will be completed asynchronously.
 *
 * @since 1.0
 *
 * @param int $user_id The ID of the user.
 * @param MemberOrder $order The order object.
 */
function pmprorate_checkout_before_change_membership_level_remember_downgrade( $user_id, $order ) {
	global $wpdb, $pmpro_level, $pmprorate_is_downgrade;

	// If we don't have an order, then this checkout is free. Create a free order.
	if ( empty( $order ) ) {
		// Get the user's email address.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Prepared one-off lookup.
		$bemail = $wpdb->get_var( $wpdb->prepare( "SELECT user_email FROM $wpdb->users WHERE ID = %d LIMIT 1", $user_id ) );

		// Create a free order. Taken from core checkout preheader code.
		$order                 = new MemberOrder();
		$order->InitialPayment = 0;
		$order->Email          = $bemail;
		$order->gateway        = 'free';
		$order->status         = 'success';
		$order = apply_filters( "pmpro_checkout_order_free", $order );
		$order->user_id       = $user_id;
		$order->membership_id = $pmpro_level->id;
	}

	// Get the level for the order.
	$level = $order->getMembershipLevelAtCheckout();

	// If this order was not marked as a downgrade, bail.
	// $pmprorate_is_downgrade checks if the checkout started processing on this page load.
	// Checking order meta checks if the checkout started processing on a previous page load, such as with offsite payment gateways.
	if ( empty( get_pmpro_membership_order_meta( $order->id, 'pmprorate_is_downgrade', true ) ) && empty( $pmprorate_is_downgrade ) && empty( $level->pmprorate_is_downgrade ) ) {
		return;
	}

	// If we already have a downgrade scheduled for this order, bail.
	$downgrade_query_args = array(
		'downgrade_order_id' => $order->id,
	);
	if ( ! empty( PMProrate_Downgrade::get_downgrades( $downgrade_query_args ) ) ) {
		return;
	}

	// We need to sechedule the downgrade.
	// Get the level that the user is downgrading from.
	$downgrading_from_id = pmproprorate_get_level_id_being_switched_from( $user_id, $order->membership_id );
	if ( empty( $downgrading_from_id ) ) {
		// If we can't determine the level that the user is downgrading from, bail and let PMPro handle the checkout normally.
		return;
	}

	// Get the user's subscriptions for the old level.
	$old_subscriptions = PMPro_Subscription::get_subscriptions_for_user( $user_id, $downgrading_from_id );
	if ( ! empty( $old_subscriptions ) ) {
		// If the level being purchased will not have a subscription, set the expiration date for the
		// user's current membership to the next payment date of their current subscription.
		// This is so that we know when to downgrade the membership without an active subscription.
		if ( empty( (float)$pmpro_level->billing_amount) ) {
			// Get the next payment date for the user's current subscription.
			$next_payment_date = $old_subscriptions[0]->get_next_payment_date( 'Y-m-d H:i:s' );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- PMPro custom table, prepared query.
			$wpdb->query( $wpdb->prepare( "UPDATE $wpdb->pmpro_memberships_users SET enddate = %s WHERE user_id = %d AND membership_id = %d AND status = 'active'", $next_payment_date, $user_id, $downgrading_from_id ) );
		}

		// Cancel the user's subscriptions for the old level.
		foreach ( $old_subscriptions as $subscription_to_cancel ) {
			$subscription_to_cancel->cancel_at_gateway();
		}
	}

	// Clone $pmpro_level so we can restore it after $order->saveOrder().
	// saveOrder() fires the `pmpro_added_order` action, and some hooks on
	// that action (e.g. the Affiliates Add On) can overwrite the global
	// $pmpro_level. We need the original checkout level intact below when
	// we create the PMProrate_Downgrade so the downgrade records the level
	// the user is downgrading *to*, not the level they are downgrading from.
	// We clone (rather than just copy the reference) so a hook that mutates
	// $pmpro_level's properties doesn't also mutate our backup.
	$pmpro_level_backup = is_object( $pmpro_level ) ? clone $pmpro_level : $pmpro_level;

	// Update the order's membership level ID to the level that the user is downgrading from.
	$order->membership_id = $downgrading_from_id;
	$order->user_id = $user_id;
	$order->status  = 'success';
	$order->saveOrder();

	// Restore the original checkout level so PMProrate_Downgrade::create() below
	// uses the level the user is downgrading to.
	$pmpro_level = $pmpro_level_backup;

	// Save the data collected at checkout to the order.
	pmpro_save_checkout_data_to_order( $order );

	// Update the subscription's membership level ID to the level that the user is downgrading from.
	$subscription = $order->get_subscription();
	if ( ! empty( $subscription ) ) {
		$subscription->set( 'membership_level_id', $downgrading_from_id );
		$subscription->save();
	}

	// Create the downgrade.
	$downgrade = PMProrate_Downgrade::create( $user_id, $downgrading_from_id, $pmpro_level->id, $order->id );
	if ( empty( $downgrade ) ) {
		// Creating the downgrade failed. Bail and let PMPro handle the checkout normally.
		return;
	}

	// Prepare emails stating that their membership will be downgraded.
	$user = get_userdata( $user_id );

	//Check PMPro is v3.4+ and use the new email template if so.
		if ( class_exists( 'PMPro_Email_Template' ) ) {
			// Send the new email template to the user.
			$email_user = new PMPro_Email_Template_PMProRate_Delayed_Downgrade_Scheduled( $user, $downgrade );
			$email_user->send();
			// Send the new email template to the admin.
			$email_admin = new PMPro_Email_Template_PMProRate_Delayed_Downgrade_Scheduled_Admin( $user, $downgrade );
			$email_admin->send();
		} else {
			// Send email to user.
			$data['header_name'] = $user->display_name;
			$email = new PMProEmail();
			$email->template = 'delayed_downgrade_scheduled';
			$email->email = $user->user_email;
			$email->data = $data;
			$email->sendEmail();

			// Send email to the site admin.
			unset( $data['header_name'] );
			$email_admin = new PMProEmail();
			$email_admin->template = 'delayed_downgrade_scheduled_admin';
			$email_admin->email = get_bloginfo( 'admin_email' );
			$email_admin->data = $data;
			$email_admin->sendEmail();
		}

		// Redirect to the invoice page instead of changing the user's level and completing the checkout process.
		// phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- pmpro_url() is filterable and may point offsite (e.g. Network Subsite).
		wp_redirect( add_query_arg( 'invoice', $order->code, pmpro_url( 'invoice' ) ) );
		exit;
}

/**
 * Add downgrade information to the invoice page.
 *
 * @since 1.0
 *
 * @param MemberOrder $order The order object being shown.
 */
function pmprorate_invoice_bullets_buttom_downgrades( $order ) {
	// Check if this order is associated with a pending downgrade.
	$downgrade_query_args = array(
		'downgrade_order_id' => $order->id,
		'status' => 'pending',
	);
	$downgrades = PMProrate_Downgrade::get_downgrades( $downgrade_query_args );

	// If we don't have any downgrades, bail.
	if ( empty( $downgrades ) ) {
		return;
	}

	// Get the downgrade text.
	$downgrade_text = $downgrades[0]->get_downgrade_text();
	if ( empty( $downgrade_text ) ) {
		return;
	}

	// Show the downgrade text.
	echo '<li>' . esc_html( $downgrade_text ) . '</li>';
}

/**
 * Add downgrade information to the account page.
 *
 * @since 1.0
 *
 * @param string $expiration_text The expiration text.
 * @param object $level The level object.
 * @param WP_User $user The user object.
 *
 * @return string
 */
function pmprorate_membership_expiration_text_downgrades( $expiration_text, $level, $user ) {
	// Get the user's pending downgrades for this level.
	$downgrade_query_args = array(
		'user_id' => $user->ID,
		'original_level_id' => $level->id,
		'status' => 'pending',
	);
	$downgrades = PMProrate_Downgrade::get_downgrades( $downgrade_query_args );

	// Show a downgrade notice for each pending downgrade.
	foreach ( $downgrades as $downgrade ) {
		// If the downgrade's subscription was cancelled, the downgrade will not be processed, so don't show it.
		$downgrade_order        = MemberOrder::get_order( $downgrade->downgrade_order_id );
		$downgrade_subscription = empty( $downgrade_order ) ? null : $downgrade_order->get_subscription();
		if ( ! empty( $downgrade_subscription ) && 'active' !== $downgrade_subscription->get_status() ) {
			continue;
		}

		// Get the downgrade text.
		$downgrade_text = $downgrade->get_downgrade_text();
		if ( ! empty( $downgrade_text ) ) {
			// Show the downgrade text.
			$expiration_text = $downgrade_text;
			break;
		}
	}

	return $expiration_text;
}

/**
 * Add a panel to the Edit Member dashboard page.
 *
 * @since 1.0
 *
 * @param array $panels Array of panels.
 * @return array
 */
function pmprorate_member_edit_panels_downgrades( $panels ) {
	// If the class doesn't exist and the abstract class does, require the class.
	if ( ! class_exists( 'PMProup_Member_Edit_Panel' ) && class_exists( 'PMPro_Member_Edit_Panel' ) ) {
		require_once( PMPRORATE_DIR . '/classes/pmprorate-class-member-edit-panel-downgrades.php' );
	}

	// If the class exists, add a panel.
	if ( class_exists( 'PMProrate_Member_Edit_Panel_Downgrades' ) ) {
		$panels[] = new PMProrate_Member_Edit_Panel_Downgrades();
	}

	return $panels;
}

/**
 * When a subscription's recurring payment is successfully collected, check if the
 * subscription has a pending downgrade and, if so, process it.
 *
 * Hooked to `pmpro_subscription_payment_completed`, which only fires for a successfully
 * collected recurring payment -- never for the initial checkout order and never for the
 * `pending` order PMPro saves on a failed payment. A failed/"past due" renewal therefore
 * cannot trigger the downgrade; it stays pending until a payment clears or the membership
 * expires.
 *
 * @since 1.0
 *
 * @param MemberOrder $order The order for the recurring payment that was just processed.
 */
 function pmprorate_subscription_payment_completed_process_downgrade( $order ) {
	// Get the subscription for this order.
	$subscription = $order->get_subscription();
	if ( empty( $subscription ) ) {
		// If this order is not for a subscription, bail.
		return;
	}

	// Get all pending downgrades for this user and the order's membership level.
	$downgrade_query_args = array(
		'user_id' => $order->user_id,
		'original_level_id' => $order->membership_id,
		'status' => 'pending',
	);
	$downgrades = PMProrate_Downgrade::get_downgrades( $downgrade_query_args );

	// If we don't have any downgrades, bail.
	if ( empty( $downgrades ) ) {
		return;
	}

	// For each downgrade, check if $order is part of the same subscription as the downgrade's order.
	$downgrade_processed = false;
	foreach ( $downgrades as $downgrade ) {
		// If we have already processed a downgrade for this order, then we should not process another.
		if ( $downgrade_processed ) {
			$downgrade->update_status( 'error' );
			continue;
		}

		// Get the order for this downgrade.
		$downgrade_order = MemberOrder::get_order( $downgrade->downgrade_order_id );
		if ( empty( $downgrade_order ) ) {
			// If we can't get the order for this downgrade, bail.
			$downgrade->update_status( 'error' );
			continue;
		}

		// Get the subscription for this order.
		$downgrade_subscription = $downgrade_order->get_subscription();
		if ( empty( $downgrade_subscription ) ) {
			// If this order is not for a subscription, bail.
			$downgrade->update_status( 'error' );
			continue;
		}

		// If the subscription for this downgrade is not the same as the subscription for the order, bail.
		if ( $subscription->get_id() !== $downgrade_subscription->get_id() ) {
			$downgrade->update_status( 'error' );
			continue;
		}

		// If we get here, then we have a downgrade for this order. Process it.
		$downgrade_processed = $downgrade->process( $order );
	}
}

/**
 * When a membership is about to expire, check if it is part of a downgrade.
 * If so, process the downgrade.
 *
 * @since 1.0
 *
 * @param int $user_id The ID of the user having a level expired.
 * @param int $level_id The ID of the level being expired.
 */
function pmprorate_membership_pre_membership_expiry( $user_id, $level_id ) {

	// Check if the user has a pending downgrade for this level.
	$downgrade_query_args = array(
		'user_id' => $user_id,
		'original_level_id' => $level_id,
		'status' => 'pending',
	);
	$downgrades = PMProrate_Downgrade::get_downgrades( $downgrade_query_args );
	if ( empty( $downgrades ) ) {
		// If the user does not have a pending downgrade for this level, bail.
		return;
	}

	// For each downgrade, try to process it. We should only have one downgrade, so once we process one, mark the rest as errors.
	$downgrade_processed = false;
	foreach ( $downgrades as $downgrade ) {
		// If we have already processed a downgrade for this level, then we should not process another.
		if ( $downgrade_processed ) {
			$downgrade->update_status( 'error' );
			continue;
		}

		// If the downgrade's subscription was cancelled (ex. the member cancelled from the Cancel page), don't give them the new level.
		// Leave the downgrade pending so that it is marked as lost_original_level when the old level expires.
		$downgrade_order        = MemberOrder::get_order( $downgrade->downgrade_order_id );
		$downgrade_subscription = empty( $downgrade_order ) ? null : $downgrade_order->get_subscription();
		if ( ! empty( $downgrade_subscription ) && 'active' !== $downgrade_subscription->get_status() ) {
			continue;
		}

		// Process the downgrade.
		$downgrade_processed = $downgrade->process();
	}

	// Now that their level is downgraded, it should not be expired, but we still want to skip the expiration email.
	if ( $downgrade_processed ) {
		add_action( 'pmpro_send_expiration_email', 'pmprorate_send_expiration_email' );
	}
}

/**
 * Skip the next expiration email.
 *
 * @since 1.0
 *
 * @param bool $skip Whether to skip the expiration email.
 * @return bool Whether to skip the expiration email.
 */
 function pmprorate_send_expiration_email( $skip ) {
	// Unhook this function so that it doesn't run for future expirations.
	remove_action( 'pmpro_send_expiration_email', 'pmprorate_send_expiration_email' );

	// Skip the expiration email.
	return false;
 }

/**
 * When a user loses a level, check if they have a pending downgrade for that level.
 * If so, remove the downgrade.
 *
 * @since 1.0
 *
 * @param array $old_user_levels The old levels the users had.
 */
function pmprorate_after_all_membership_level_changes_check_downgrades( $old_user_levels ) {
	// Loop through all users who have had changed levels.
	foreach ( $old_user_levels as $user_id => $old_levels ) {
		// Get the IDs of the user's old levels.
		$old_level_ids = wp_list_pluck( $old_levels, 'id' );

		// Get the new level for this user.
		$new_levels    = pmpro_getMembershipLevelsForUser( $user_id );
		$new_level_ids = wp_list_pluck( $new_levels, 'id' );

		// Get the levels that the user lost.
		$lost_level_ids = array_diff( $old_level_ids, $new_level_ids );

		// Check if the lost level IDs have any pending downgrades.
		foreach ( $lost_level_ids as $lost_level_id ) {
			$downgrade_query_args = array(
				'user_id' => $user_id,
				'original_level_id' => $lost_level_id,
				'status' => 'pending',
			);
			$downgrades = PMProrate_Downgrade::get_downgrades( $downgrade_query_args );

			// Mark any pending downgrades as lost_original_level.
			foreach ( $downgrades as $downgrade ) {
				$downgrade->update_status( 'lost_original_level' );
			}
		}
	}
}
