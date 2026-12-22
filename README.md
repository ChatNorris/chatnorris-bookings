# ChatNorris Bookings

WordPress plugin that lets a [ChatNorris](https://chatnorris.ai) AI agent create **WooCommerce Bookings** reservations from the chat, with payment first.

It is needed because the public WooCommerce Bookings REST API flags its own booking `POST` as "INCOMPLETE DO NOT USE!".

## Installation

1. Download `chatnorris-bookings.zip` from the [latest release](https://github.com/ChatNorris/chatnorris-bookings/releases/latest).
2. In WordPress: **Plugins → Add New Plugin → Upload Plugin**, then activate it.
3. Follow the [setup guide](https://docs.chatnorris.ai/en/guias/woocommerce-bookings).

Requires WordPress 6.0+, PHP 7.4+, WooCommerce 6.0+ and WooCommerce Bookings 1.14.0+ (a paid extension, not included).

## How it works

1. The customer picks a free time in the chat and ChatNorris calls `POST /bookings`.
2. The plugin checks the time again with the Bookings rules, under a lock, and creates a `pending` order plus an `unpaid` booking.
3. The customer pays in the store checkout. Bookings confirms the reservation when the order is paid.
4. If it is not paid within **Hold stock (minutes)** (60 if empty), the order is cancelled and the time is released.

## REST routes

Under `/wp-json/wc-chatnorris/v1`, authenticated with a WooCommerce API key of a user who can `manage_woocommerce`.

| Method | Route | Purpose |
|---|---|---|
| GET | `/status` | Plugin and Bookings versions, hold time, time zone, currency |
| POST | `/ping` | No side effects: confirms the key can write |
| POST | `/bookings` | Creates the pending order and booking. Idempotent by `idempotency_key` |

`POST /bookings` body: `product_id`, `resource_id`, `start` (`YYYY-MM-DDTHH:mm`, store time), `customer` (`first_name`, `last_name`, `email`, `phone`), `idempotency_key` (64 hex characters), `conversation_ref`.

## Limitations

- One person per booking (or the product minimum) and one block of the product duration.
- It does not move or cancel paid bookings.

## Development

Tests run on a real WordPress and WooCommerce, with both order storages. WooCommerce Bookings is replaced by `tests/bookings-stubs.php`, so its availability rules are not covered: check those on a store that has the extension. The test database is wiped on every run.

```bash
composer install
WP_PATH=/path/to/wordpress WP_TESTS_DB_NAME=wordpress_test WP_TESTS_DB_USER=root WP_TESTS_DB_PASSWORD= composer test
composer lint
```

After changing a text, update the `.po` files and run `wp i18n make-pot . languages/chatnorris-bookings.pot` and `wp i18n make-mo languages`.

### Release

1. Set the same version in the plugin header, `CHATNORRIS_BOOKINGS_VERSION`, `Stable tag` in `readme.txt` and `CHANGELOG.md`.
2. Merge to `main`, then push the tag (for example `1.0.1`, without `v`) or create it from **Releases → Draft a new release**. The workflow builds the `.zip` and publishes the release.

## License

GPL-2.0-or-later
