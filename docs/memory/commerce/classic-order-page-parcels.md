---
name: classic-order-page-parcels
description: The buyer's classic order page (page type view order) lists each parcel with the carrier and tracking link saved on its row; what the other places a buyer meets a parcel number do
module: order_page_facts
---

## Where does the classic order page take a parcel's carrier and link from?
- From the parcel's own row: `pg_shipment_rows()` for the address, then `pg_order_page_parcels()` (`includes/fn/order_page_facts.php`), which puts each row through `pg_shipment_view()`. The row's `tracking_url` wins, then the row's carrier, then the address's shipping method (`shipment-method-carrier.md`), the site's default and the number's shape (`order-view-tracking-link.md`).
- The built-in layout prints `pg_order_page_parcels_html()`: "Tracking Number: 123 (Yurtiçi Kargo)", the number linked when there is a page to open. A carrier typed by hand is named and has no link of its own.
- The custom layout gets the same list in `$recipient['shipping_tracking_numbers']`: `number`, `carrier_name`, `url` for each parcel. A row without a number is no parcel; a cart has none.
- Symptom (#19431): a parcel sent with another carrier than its shipping method's was linked to the method's carrier, which did not know the number.

## Does a custom layout follow?
- A page on the custom layout nobody edited reads the shipped template (`includes/templates/view_order.php`), so it follows.
- A layout edited and saved earlier is the site's own file: it still calls `get_shipping_tracking_url()` with the address's shipping method and works as before. To follow the row it prints `$shipping_tracking_number['url']` instead.
- The layout converter (`_pg_lc_view_order_map()`) knows both forms by their exact text: a changed parcel line in the template needs its entry there.

## What do the other places a buyer meets a parcel number do?
- Order View widget and the shipping e-mail: the same rule.
- The buyer's printed sheet (`order_invoice_print.php`): the numbers alone, no carrier and no link.
- The order receipt (page, e-mail, plain text) and the order history list: no parcel number.

Test: `tests/order_page_parcels_test.php`.

Related: docs/memory/commerce/order-view-tracking-link.md, docs/memory/commerce/classic-order-page-kept-facts.md
