<?php
/**
 * The lookup by idempotency key must never return someone else's order: the
 * response carries its payment link.
 */
class OrderLookupTest extends WP_UnitTestCase {

	private $clock = 0;

	/** Each order is newer than the previous one, so "the latest" is always someone else's. */
	private function order( $status, $key = null ) {
		$order = wc_create_order();
		$order->set_date_created( time() + 60 * ++$this->clock );
		$order->set_billing_email( 'someone-else@example.org' );
		if ( $key ) {
			$order->update_meta_data( '_chatnorris_idempotency_key', $key );
		}
		$order->set_status( $status );
		$order->save();
		return $order;
	}

	private function book( $key ) {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		wp_get_current_user()->add_cap( 'manage_woocommerce' );
		$product = new WC_Product_Simple();
		$product->set_name( 'Class' );
		$product->set_status( 'publish' );
		$product->save();
		$request = new WP_REST_Request( 'POST', '/wc-chatnorris/v1/bookings' );
		$request->set_body_params(
			array(
				'product_id'      => $product->get_id(),
				'start'           => '2030-01-15T10:00',
				'idempotency_key' => $key,
				'customer'        => array(
					'first_name' => 'Ana',
					'email'      => 'ana@example.org',
				),
			)
		);
		return rest_do_request( $request );
	}

	public function test_runs_in_the_requested_storage() {
		$this->assertSame( '1' === getenv( 'CN_HPOS' ), Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled() );
	}

	/** @dataProvider statuses */
	public function test_unknown_key_never_returns_another_order( $status ) {
		$this->order( $status );
		$this->order( $status, str_repeat( 'c', 64 ) );
		$this->assertNull( chatnorris_bookings_find_order( str_repeat( 'a', 64 ) ) );
	}

	public function statuses() {
		return array( array( 'pending' ), array( 'on-hold' ), array( 'processing' ), array( 'completed' ) );
	}

	public function test_known_key_returns_its_own_order() {
		$mine = $this->order( 'pending', str_repeat( 'b', 64 ) );
		$this->order( 'pending' );
		$this->order( 'pending', str_repeat( 'c', 64 ) );
		$found = chatnorris_bookings_find_order( str_repeat( 'b', 64 ) );
		$this->assertInstanceOf( WC_Order::class, $found );
		$this->assertSame( $mine->get_id(), $found->get_id() );
	}

	public function test_cancelled_order_is_not_reused() {
		$this->order( 'cancelled', str_repeat( 'b', 64 ) );
		$this->assertNull( chatnorris_bookings_find_order( str_repeat( 'b', 64 ) ) );
	}

	public function test_booking_never_leaks_another_customers_payment_link() {
		$other    = $this->order( 'pending' );
		$response = $this->book( str_repeat( 'd', 64 ) );
		$data     = $response->get_data();
		$this->assertSame( 200, $response->get_status() );
		$this->assertNotSame( $other->get_id(), $data['order_id'] );
		$this->assertStringNotContainsString( $other->get_order_key(), $data['payment_url'] );
		$this->assertFalse( $data['already_existed'] );
		$this->assertSame( 'ana@example.org', wc_get_order( $data['order_id'] )->get_billing_email() );
	}

	public function test_retry_returns_the_same_order() {
		$first = $this->book( str_repeat( 'e', 64 ) )->get_data();
		$this->order( 'pending' );
		$retry = $this->book( str_repeat( 'e', 64 ) )->get_data();
		$this->assertTrue( $retry['already_existed'] );
		$this->assertSame( $first['order_id'], $retry['order_id'] );
		$this->assertSame( $first['payment_url'], $retry['payment_url'] );
	}
}
