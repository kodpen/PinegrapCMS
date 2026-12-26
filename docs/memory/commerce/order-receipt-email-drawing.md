---
name: order-receipt-email-drawing
description: The receipt e-mail draws the order it is sent for (PR #12964); phone labels and empty form answers left out; symbol, method, country, shipping and city lines
module: order_completion
---

## Which order does the classic receipt e-mail draw?
- The one it is sent for. `get_page_content()` passes the e-mail's `order_id` to `get_order_receipt()`, and `pg_order_receipt_order_id($properties, $_SESSION['ecommerce'])` takes it before the session's `completed_order_id`.
- Before PR #12964 the classic receipt (page type "order receipt", the starters' `checkout-receipt-notification-email`) read only the session, which `pg_order_complete_receipt()` never sets: the first order's e-mail said "Sorry, it appears that you have not completed an order yet.", a second order in the same session got the first one's receipt, and an order completed by a payment service's message always got the error.

## What does the e-mail copy leave out?
- The layout's phone-only labels (`<span class="visible-xs-inline">Item:</span>`): no mail client loads the stylesheet that hides them, so they stood beside the column headings at every width. `pg_order_receipt_email_labels_removed()` takes them out when `pg_sw_render_context()['email']` is set; it reaches layouts copied from `templates/order_receipt.php` too.
- Shipping and billing form fields the customer left empty: both receipts call `get_submitted_form_content_with_form_fields()` with `'skip_empty' => true`, and a form with no answer draws nothing. The order preview and the order view still list every field.

## What does the e-mail add at the end?
- The link to withdraw from the order online, in the customer's copy alone ([[withdrawal-links]]).
- Who pays for sending goods back, once the shop saved its return settings: HTML, plain text, custom layouts and the Order View widget ([[shop-return-shipping-payer]]).

## How do amounts, method and country read?
- Plain text writes a symbol stored as an entity (`&#8378;`) as its character (`pg_plain_text_currency_symbol()`); it used to drop it, so a Turkish shop's plain-text receipt had amounts with no currency.
- The payment method is named only when there is something to pay (`pg_order_payment_method_shown()`: '' for a total of 0 without a priced recurring line); it is `pg_payment_method_label()` (built-in methods through `lang()`, a driver's own label) in the HTML receipt, its layout variable `$payment_method_label` and the plain text; the HTML "Card Type" label goes through `lang()`.
- Billing and ship-to countries go through `pg_geo_country_label()` in the HTML receipt too ("Türkiye", not the stored "Turkey").

## How are the shipping and city lines joined?
- `pg_order_receipt_shipping_line()`: method, requested arrival date and description joined by "; " with the empty ones left out (no trailing "; " for a method without a description).
- Both receipts' addresses ask `pg_address_rows()` (`address-in-country-order.md`): "City, State Zip" with missing parts left out, or the country's own order.
- The plain-text recurring line names its period through `lang()`, as the HTML receipt does.
- Tests: `tests/order_emails_test.php`.
