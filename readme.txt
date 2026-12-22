=== ChatNorris Bookings ===
Contributors: chatnorris
Tags: woocommerce, bookings, chatbot, appointments, ai agent
Requires at least: 6.0
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0.1
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Let your ChatNorris AI agent book WooCommerce Bookings products from the chat, with payment first.

== Description ==

ChatNorris Bookings connects [ChatNorris](https://chatnorris.ai), an AI agent platform, with the WooCommerce Bookings extension of your store.

When a customer picks a time in the chat, the plugin:

* checks the time again with the rules of WooCommerce Bookings (resources, buffers and capacity);
* creates an order pending payment and its booking, so nobody else can take that time;
* returns the payment link of your own checkout;
* cancels the order and releases the time if it is not paid within your store's "Hold stock (minutes)" setting (60 minutes if empty).

The booking is confirmed only when your store receives the payment. The plugin has no settings and does not change your checkout.

= Requirements =

* A ChatNorris account on a plan that includes WooCommerce.
* WooCommerce 6.0 or later.
* The WooCommerce Bookings extension 1.14.0 or later (sold separately by WooCommerce).
* A WooCommerce REST API key with read and write permissions, saved in ChatNorris.
* Permalinks other than "Plain".

== External services ==

This plugin is the store side of the ChatNorris service. ChatNorris connects to your store with the WooCommerce API key you give it. The plugin does not send requests to ChatNorris or to anyone else: it only answers authenticated requests to its three REST routes.

* Data returned to ChatNorris: plugin and Bookings versions, hold time, time zone and currency; and, for each booking it creates, the order and booking IDs, total, currency, payment link and payment deadline.
* Data received from ChatNorris and saved in the order: the name, email and phone (if any) the customer gave in the chat, the chosen product, resource and time, and a conversation reference.

Terms of service: https://chatnorris.ai/en/terms
Privacy policy: https://chatnorris.ai/en/privacy

== Installation ==

1. In WordPress, go to Plugins > Add New Plugin > Upload Plugin, choose the .zip file and activate it.
2. In ChatNorris, connect your WooCommerce store to the agent with a read and write API key.
3. Add the "WooCommerce Bookings" action to the agent, choose the bookable products and turn it on.

Full guide: https://docs.chatnorris.ai/en/guias/woocommerce-bookings

== Frequently Asked Questions ==

= Does it work without a ChatNorris account? =

No. On its own, the plugin does nothing visible.

= Does it process payments? =

No. Customers pay in your WooCommerce checkout, with the payment methods you already have.

= Can the agent cancel or move a booking? =

Not through this plugin. Do it in WooCommerce.

= Does it support High-Performance Order Storage (HPOS)? =

Yes, and the legacy order storage too.

== Changelog ==

= 1.0.1 =
* English source texts, with Spanish and Brazilian Portuguese translations.

= 1.0.0 =
* Fixed the lookup of repeated requests on stores with the legacy order storage. If you have a 0.1.x version, update.
* Declared compatibility with High-Performance Order Storage.

== Upgrade Notice ==

= 1.0.0 =
Important fix for stores with the legacy order storage. Update from any 0.1.x version.
