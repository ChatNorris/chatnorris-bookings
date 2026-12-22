<?php
/**
 * Plugin Name:       ChatNorris Bookings
 * Plugin URI:        https://docs.chatnorris.ai/en/guias/woocommerce-bookings
 * Description:       Lets your ChatNorris agent create WooCommerce Bookings reservations that are pending payment, with their order and payment link. The slot is held for your store's "Hold stock (minutes)" time and is confirmed only when the payment arrives.
 * Version:           1.0.1
 * Author:            ChatNorris
 * Author URI:        https://chatnorris.ai
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Requires Plugins:  woocommerce
 * WC requires at least: 6.0
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       chatnorris-bookings
 * Domain Path:       /languages
 *
 * Endpoints (namespace `wc-chatnorris/v1`, authenticated with the same
 * WooCommerce API key ChatNorris uses; WooCommerce authenticates every `wc-*` route):
 * - GET  /status    version, hold time, time zone and currency.
 * - POST /ping      no side effects: confirms the key can write.
 * - POST /bookings  creates the pending order and the `unpaid` booking (idempotent).
 *
 * Why it exists: the public WooCommerce Bookings REST API flags its own booking
 * POST as incomplete ("INCOMPLETE DO NOT USE!").
 */

defined( 'ABSPATH' ) || exit;

define( 'CHATNORRIS_BOOKINGS_VERSION', '1.0.1' );
define( 'CHATNORRIS_BOOKINGS_NS', 'wc-chatnorris/v1' );
define( 'CHATNORRIS_BOOKINGS_CREATED_VIA', 'chatnorris' );
define( 'CHATNORRIS_BOOKINGS_DEFAULT_HOLD', 60 );
define( 'CHATNORRIS_BOOKINGS_EXPIRE_HOOK', 'chatnorris_bookings_expire_order' );

/**
 * WooCommerce only cancels unpaid orders created by its own checkout. This adds
 * the ones created by ChatNorris, so the store's hold time applies to both (on
 * top of the plugin's own expiry, below).
 */
add_filter(
	'woocommerce_cancel_unpaid_order',
	static function ( $cancel, $order ) {
		if ( $order instanceof WC_Order && CHATNORRIS_BOOKINGS_CREATED_VIA === $order->get_created_via() ) {
			return true;
		}
		return $cancel;
	},
	10,
	2
);

add_filter( 'woocommerce_order_data_store_cpt_get_orders_query', 'chatnorris_bookings_legacy_query', 10, 2 );

/** The plugin works with both WooCommerce order storages. */
add_action(
	'before_woocommerce_init',
	static function () {
		$features = 'Automattic\WooCommerce\Utilities\FeaturesUtil';
		if ( class_exists( $features ) ) {
			$features::declare_compatibility( 'custom_order_tables', __FILE__, true );
		}
	}
);

add_action( 'init', 'chatnorris_bookings_load_translations' );

/**
 * Bundled translations. Any Spanish locale (es_CL, es_MX…) uses es_ES and any
 * Portuguese one, pt_BR. A translation installed from WordPress.org wins.
 */
function chatnorris_bookings_load_translations() {
	$locale  = determine_locale();
	$bundled = array(
		'es' => 'es_ES',
		'pt' => 'pt_BR',
	);
	$prefix  = substr( $locale, 0, 2 );
	if ( ! isset( $bundled[ $prefix ] ) || file_exists( WP_LANG_DIR . '/plugins/chatnorris-bookings-' . $locale . '.mo' ) ) {
		return;
	}
	load_textdomain( 'chatnorris-bookings', __DIR__ . '/languages/chatnorris-bookings-' . $bundled[ $prefix ] . '.mo', $locale );
}

add_action( 'rest_api_init', 'chatnorris_bookings_register_routes' );
add_action( CHATNORRIS_BOOKINGS_EXPIRE_HOOK, 'chatnorris_bookings_expire_order', 10, 1 );

function chatnorris_bookings_register_routes() {
	register_rest_route(
		CHATNORRIS_BOOKINGS_NS,
		'/status',
		array(
			'methods'             => 'GET',
			'callback'            => 'chatnorris_bookings_status',
			'permission_callback' => 'chatnorris_bookings_can_manage',
		)
	);
	register_rest_route(
		CHATNORRIS_BOOKINGS_NS,
		'/ping',
		array(
			'methods'             => 'POST',
			'callback'            => static function () {
				return rest_ensure_response( array( 'ok' => true ) );
			},
			'permission_callback' => 'chatnorris_bookings_can_manage',
		)
	);
	register_rest_route(
		CHATNORRIS_BOOKINGS_NS,
		'/bookings',
		array(
			'methods'             => 'POST',
			'callback'            => 'chatnorris_bookings_create',
			'permission_callback' => 'chatnorris_bookings_can_manage',
		)
	);
}

/** The WooCommerce API key must belong to a user who manages the store. */
function chatnorris_bookings_can_manage() {
	return current_user_can( 'manage_woocommerce' );
}

function chatnorris_bookings_ready() {
	return class_exists( 'WooCommerce' ) && function_exists( 'get_wc_product_booking' ) && function_exists( 'create_wc_booking' );
}

function chatnorris_bookings_error( $code, $message, $status ) {
	return new WP_Error( $code, $message, array( 'status' => $status ) );
}

/** The store's "Hold stock (minutes)"; 60 if empty or 0. */
function chatnorris_bookings_hold_minutes() {
	$minutes = (int) get_option( 'woocommerce_hold_stock_minutes', 0 );
	return $minutes > 0 ? $minutes : CHATNORRIS_BOOKINGS_DEFAULT_HOLD;
}

function chatnorris_bookings_status() {
	$hold = (int) get_option( 'woocommerce_hold_stock_minutes', 0 );
	return rest_ensure_response(
		array(
			'plugin_version'   => CHATNORRIS_BOOKINGS_VERSION,
			'bookings_version' => defined( 'WC_BOOKINGS_VERSION' ) ? WC_BOOKINGS_VERSION : null,
			'ready'            => chatnorris_bookings_ready(),
			'hold_minutes'     => $hold > 0 ? $hold : null,
			'time_zone'        => wp_timezone_string(),
			'currency'         => function_exists( 'get_woocommerce_currency' ) ? get_woocommerce_currency() : '',
		)
	);
}

/**
 * End of the booking for the product duration (one block). Bookings works with
 * "local" timestamps (store time written as if it were UTC).
 */
function chatnorris_bookings_end( $product, $start ) {
	$duration = max( 1, (int) $product->get_duration() );
	switch ( $product->get_duration_unit() ) {
		case 'month':
			return strtotime( '+' . $duration . ' month', $start );
		case 'day':
			return $start + $duration * DAY_IN_SECONDS;
		case 'hour':
			return $start + $duration * HOUR_IN_SECONDS;
		default:
			return $start + $duration * MINUTE_IN_SECONDS;
	}
}

/** Does the store keep orders in the new WooCommerce tables (HPOS)? */
function chatnorris_bookings_uses_hpos() {
	$util = 'Automattic\WooCommerce\Utilities\OrderUtil';
	return class_exists( $util ) && method_exists( $util, 'custom_orders_table_usage_is_enabled' ) && $util::custom_orders_table_usage_is_enabled();
}

/**
 * Order created earlier with the same key (idempotent retries).
 *
 * With the legacy order storage, wc_get_orders() drops `meta_query`, so the key
 * travels in its own variable, translated by chatnorris_bookings_legacy_query().
 * In both cases the key of the order is checked before returning it, because
 * the response carries its payment link.
 */
function chatnorris_bookings_find_order( $key ) {
	$args = array(
		'limit'  => 1,
		'status' => array( 'pending', 'on-hold', 'processing', 'completed' ),
	);
	if ( chatnorris_bookings_uses_hpos() ) {
		$args['meta_query'] = array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
			array(
				'key'   => '_chatnorris_idempotency_key',
				'value' => $key,
			),
		);
	} else {
		$args['chatnorris_idempotency_key'] = $key;
	}
	$orders = wc_get_orders( $args );
	$order  = empty( $orders ) ? null : $orders[0];
	if ( ! $order instanceof WC_Order || ! hash_equals( (string) $key, (string) $order->get_meta( '_chatnorris_idempotency_key' ) ) ) {
		return null;
	}
	return $order;
}

/** Legacy storage: turns the key into a real filter of the query. */
function chatnorris_bookings_legacy_query( $query, $query_vars ) {
	if ( ! empty( $query_vars['chatnorris_idempotency_key'] ) ) {
		$query['meta_query'][] = array(
			'key'   => '_chatnorris_idempotency_key',
			'value' => $query_vars['chatnorris_idempotency_key'],
		);
	}
	return $query;
}

function chatnorris_bookings_response( $order, $already_existed ) {
	return rest_ensure_response(
		array(
			'order_id'        => $order->get_id(),
			'booking_id'      => (int) $order->get_meta( '_chatnorris_booking_id' ),
			'payment_url'     => $order->get_checkout_payment_url(),
			'total'           => wc_format_decimal( $order->get_total(), wc_get_price_decimals() ),
			'currency'        => $order->get_currency(),
			'expires_at'      => gmdate( 'c', (int) $order->get_meta( '_chatnorris_expires_at' ) ),
			'already_existed' => $already_existed,
		)
	);
}

function chatnorris_bookings_create( WP_REST_Request $request ) {
	if ( ! chatnorris_bookings_ready() ) {
		return chatnorris_bookings_error( 'chatnorris_bookings_missing', __( 'WooCommerce Bookings is not active.', 'chatnorris-bookings' ), 503 );
	}

	$product_id   = absint( $request->get_param( 'product_id' ) );
	$resource_id  = absint( $request->get_param( 'resource_id' ) );
	$start_local  = (string) $request->get_param( 'start' );
	$key          = (string) $request->get_param( 'idempotency_key' );
	$conversation = sanitize_text_field( (string) $request->get_param( 'conversation_ref' ) );
	$customer     = (array) $request->get_param( 'customer' );
	$email        = sanitize_email( isset( $customer['email'] ) ? $customer['email'] : '' );

	if ( ! $product_id || ! preg_match( '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/', $start_local ) || ! preg_match( '/^[a-f0-9]{64}$/', $key ) || ! is_email( $email ) ) {
		return chatnorris_bookings_error( 'chatnorris_invalid_request', __( 'Some fields are missing or invalid.', 'chatnorris-bookings' ), 400 );
	}

	$existing = chatnorris_bookings_find_order( $key );
	if ( $existing ) {
		return chatnorris_bookings_response( $existing, true );
	}

	$product = get_wc_product_booking( $product_id );
	if ( ! $product || ! is_wc_booking_product( $product ) || 'publish' !== $product->get_status() ) {
		return chatnorris_bookings_error( 'chatnorris_invalid_product', __( 'This product cannot be booked.', 'chatnorris-bookings' ), 400 );
	}

	// Two visitors choosing the same time at once: one waits for the other.
	global $wpdb;
	$lock = 'chatnorris_book_' . $product_id;
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- MySQL lock: no WordPress API, must not be cached.
	if ( '1' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 10)', $lock ) ) ) {
		return chatnorris_bookings_error( 'chatnorris_busy', __( 'The store is busy, please try again.', 'chatnorris-bookings' ), 503 );
	}

	try {
		// Retry that arrived while waiting for the lock.
		$existing = chatnorris_bookings_find_order( $key );
		if ( $existing ) {
			return chatnorris_bookings_response( $existing, true );
		}

		$start   = strtotime( $start_local . ':00 UTC' );
		$end     = chatnorris_bookings_end( $product, $start );
		$all_day = in_array( $product->get_duration_unit(), array( 'day', 'month' ), true );
		// Same keys wc_bookings_get_posted_data() builds for the Bookings form:
		// is_bookable() requires `date` (and `time` for minutes or hours), not just
		// `_date`/`_time`; without them every time is rejected.
		$data = array(
			'_year'          => (int) gmdate( 'Y', $start ),
			'_month'         => (int) gmdate( 'n', $start ),
			'_day'           => (int) gmdate( 'j', $start ),
			'_date'          => gmdate( 'Y-m-d', $start ),
			'date'           => date_i18n( wc_bookings_date_format(), $start ),
			'_time'          => $all_day ? '' : gmdate( 'G:i', $start ),
			'time'           => $all_day ? '' : date_i18n( wc_bookings_time_format(), $start ),
			'_start_date'    => $start,
			'_end_date'      => $end,
			'_duration_unit' => $product->get_duration_unit(),
			'_all_day'       => $all_day ? 1 : 0,
			'_qty'           => 1,
		);
		// Fixed duration: Bookings does not send `_duration` (is_bookable() uses it
		// as a multiplier). Customer-defined duration: one block.
		if ( 'customer' === $product->get_duration_type() ) {
			$data['_duration'] = 1;
		}
		if ( $product->has_resources() ) {
			if ( ! $resource_id && 'customer' === $product->get_resources_assignment() ) {
				return chatnorris_bookings_error( 'chatnorris_resource_required', __( 'A resource must be chosen.', 'chatnorris-bookings' ), 400 );
			}
			if ( $resource_id ) {
				$data['_resource_id'] = $resource_id;
			}
		}
		if ( $product->has_persons() ) {
			$persons          = max( 1, (int) $product->get_min_persons() );
			$data['_persons'] = array( 0 => $persons );
			$data['_qty']     = $persons;
		}

		$bookable = $product->is_bookable( $data );
		if ( is_wp_error( $bookable ) || true !== $bookable ) {
			return chatnorris_bookings_error( 'chatnorris_slot_unavailable', __( 'This time is no longer available.', 'chatnorris-bookings' ), 409 );
		}

		$cost = WC_Bookings_Cost_Calculation::calculate_booking_cost( $data, $product );
		if ( is_wp_error( $cost ) ) {
			return chatnorris_bookings_error( 'chatnorris_slot_unavailable', __( 'This time is no longer available.', 'chatnorris-bookings' ), 409 );
		}

		$hold    = chatnorris_bookings_hold_minutes();
		$expires = time() + $hold * MINUTE_IN_SECONDS;

		$order = wc_create_order( array( 'created_via' => CHATNORRIS_BOOKINGS_CREATED_VIA ) );
		if ( is_wp_error( $order ) ) {
			return chatnorris_bookings_error( 'chatnorris_order_failed', __( 'The order could not be created.', 'chatnorris-bookings' ), 500 );
		}
		$order->set_billing_first_name( sanitize_text_field( isset( $customer['first_name'] ) ? $customer['first_name'] : '' ) );
		$order->set_billing_last_name( sanitize_text_field( isset( $customer['last_name'] ) ? $customer['last_name'] : '' ) );
		$order->set_billing_email( $email );
		if ( ! empty( $customer['phone'] ) ) {
			$order->set_billing_phone( sanitize_text_field( $customer['phone'] ) );
		}
		$item_id = $order->add_product(
			$product,
			1,
			array(
				'subtotal' => (float) $cost,
				'total'    => (float) $cost,
			)
		);
		$order->update_meta_data( '_chatnorris_idempotency_key', $key );
		$order->update_meta_data( '_chatnorris_conversation', $conversation );
		$order->update_meta_data( '_chatnorris_expires_at', $expires );
		$order->calculate_totals();
		$order->set_status( 'pending', __( 'ChatNorris: booking pending payment.', 'chatnorris-bookings' ) );
		$order->save();

		$booking_data = array(
			'start_date'    => $start,
			'end_date'      => $end,
			'order_item_id' => $item_id,
			'cost'          => (float) $cost,
			'all_day'       => (bool) $data['_all_day'],
		);
		if ( ! empty( $data['_resource_id'] ) ) {
			$booking_data['resource_id'] = $data['_resource_id'];
		}
		if ( ! empty( $data['_persons'] ) ) {
			$booking_data['persons'] = $data['_persons'];
		}
		$booking = create_wc_booking( $product_id, $booking_data, 'unpaid', true );
		if ( ! $booking || ! $booking->get_id() ) {
			$order->delete( true );
			return chatnorris_bookings_error( 'chatnorris_booking_failed', __( 'The booking could not be created.', 'chatnorris-bookings' ), 500 );
		}
		$booking->set_order_id( $order->get_id() );
		$booking->save();

		wc_add_order_item_meta( $item_id, '_booking_id', array( $booking->get_id() ) );
		$order->update_meta_data( '_chatnorris_booking_id', $booking->get_id() );
		$order->save();

		if ( function_exists( 'as_schedule_single_action' ) ) {
			as_schedule_single_action( $expires, CHATNORRIS_BOOKINGS_EXPIRE_HOOK, array( 'order_id' => $order->get_id() ), 'chatnorris-bookings' );
		}

		return chatnorris_bookings_response( $order, false );
	} finally {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- MySQL lock: no WordPress API, must not be cached.
		$wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) );
	}
}

/**
 * Payment deadline: if the order is still pending or failed (declined and never
 * retried) it is cancelled. WooCommerce Bookings then cancels its booking and
 * the time is free again; ChatNorris learns about it from the `order.updated`
 * webhook and tells the customer.
 */
function chatnorris_bookings_expire_order( $order_id ) {
	$order = wc_get_order( absint( $order_id ) );
	if ( ! $order || CHATNORRIS_BOOKINGS_CREATED_VIA !== $order->get_created_via() || ! $order->has_status( array( 'pending', 'failed' ) ) ) {
		return;
	}
	$order->update_status( 'cancelled', __( 'ChatNorris: the payment deadline passed and the time was released.', 'chatnorris-bookings' ) );
	$booking_id = (int) $order->get_meta( '_chatnorris_booking_id' );
	if ( $booking_id && function_exists( 'get_wc_booking' ) ) {
		$booking = get_wc_booking( $booking_id );
		if ( $booking && ! in_array( $booking->get_status(), array( 'cancelled', 'paid', 'confirmed', 'complete' ), true ) ) {
			$booking->update_status( 'cancelled' );
		}
	}
}
