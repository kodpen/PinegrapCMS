---
name: shipping-method-widget
description: The Shipping Method widget (second step of the classic multi-step checkout): handler, next page, methods from get_shipping_methods(), the chosen method, the recipient's items, what is left out.
module: widgets_shipping_method
---

## What is it?
- Kind `shipping_method` (`includes/fn/widgets_shipping_method.php`), the second of the four classic checkout widgets ([[system-widget-page-types]]). It posts `shipping_method`, `page_id`, `next_page_id`, `ship_to_id` to `shipping_method.php`; the handler checks the method again (`check_shipping_method()`), stores its cost and redirects (next recipient, express order, billing or order preview).
- The handler has no page type check, so a designed page needs no page row. `pg_sw_page_type_widgets()` maps the classic type to it.

## Where does the next page come from?
- The widget's `next_page_id`, else the classic page's `shipping_method_pages.next_page_id`, else (0, deleted or binned) the billing information page found by `pg_checkout_next_page_id()`; it is posted and stored as the session's billing information page. None found: staff warning, and the handler sends the visitor back with an error ([[checkout-step-next-page]], #12916).

## Which recipient does it accept?
- The same refusals as the shipping address widget (`pg_sa_recipient_problem()`, `output_error()` on the live page); no `ship_to_id`: the `no_recipient` block, on a converted page the classic message ([[legacy-converted-outside-flow]]). The editor's Preview has no recipient either: methods need one.

## Where do the methods come from?
- `get_shipping_methods()` (shipping.php), as the express order widget and api.php use it, with the recipient's stored address and `arrival_date` (ISO, `arrival_date_id` 0 so the stored date is used as is). Cheapest first; `cost_info` is the classic price HTML.
- An error answer: no methods, flag `no_shipping_methods`, `__no_shipping_methods_message` is the function's own words when it names a line no method carries (code `line_without_method`), else the site's "no shipping methods" message when set, else the function's words. A page with the classic items table says it as the classic page does: [[legacy-converted-shipping-method-items]].
- The chosen radio (`pg_shipping_method_step_choice()`): the posted method, else the stored one, while offered; one that is gone is said, and only a single method that sends the goods is ticked by itself (`commerce/shipping-method-choice-kept.md`).

## How is the recipient's address printed?
- `pg_sm_address_lines()`: company, address lines, "zip district city state" (district and state dropped when they repeat the city) or the order of the country (`commerce/address-in-country-order.md`), the country by `pg_geo_country_label_site()` ("Türkiye").

## Which flags does a method row see?
- `pg_sm_row_flags()`: every widget flag plus the row's own `shipping_method_discounted`, so a block bound to a widget flag can sit inside the row.

## How are the recipient's items printed?
- As a list a designer styles, `shipping.items`, on a newly placed widget; as the closed section `recipient_items` on a page saved before, until "Convert to design elements" ([[shipping-method-items-open]]). Each row has the name, quantity and amount; a product that cannot go to the address carries the restriction message and its remove link.

## What is left out?
- Nothing of the classic custom layout; the currency picker: [[checkout-currency-picker]].
