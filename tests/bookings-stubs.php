<?php
/** The minimum of WooCommerce Bookings the plugin uses. Every time is free and costs 15000. */

class CN_Test_Booking_Product extends WC_Product_Simple {
	public function get_duration() {
		return 60;
	}
	public function get_duration_unit() {
		return 'minute';
	}
	public function get_duration_type() {
		return 'fixed';
	}
	public function has_resources() {
		return false;
	}
	public function has_persons() {
		return false;
	}
	public function is_bookable( $data ) {
		return true;
	}
}

class CN_Test_Booking {
	public function get_id() {
		return 777;
	}
	public function set_order_id( $id ) {}
	public function save() {}
}

class WC_Bookings_Cost_Calculation {
	public static function calculate_booking_cost( $data, $product ) {
		return 15000;
	}
}

function get_wc_product_booking( $id ) {
	return new CN_Test_Booking_Product( $id );
}
function is_wc_booking_product( $product ) {
	return $product instanceof CN_Test_Booking_Product;
}
function create_wc_booking( $product_id, $data, $status, $exact ) {
	return new CN_Test_Booking();
}
function wc_bookings_date_format() {
	return 'Y-m-d';
}
function wc_bookings_time_format() {
	return 'H:i';
}
