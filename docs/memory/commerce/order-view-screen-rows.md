---
name: order-view-screen-rows
description: The panel order screen's card rows (includes/fn/order_view.php): empty rows hidden, address type, country, arrival date and contact named, the provider panel link (#2051, #2050)
module: order_view
---

## Which rows does the order screen hide?
- `pg_order_view_row($label, $value_html, $wide)` prints a "label: value" row only with a value: Custom Field #1/#2, Salutation, Company, Address 2, PO Number and Address Verified no longer appear as empty lines (#2051). The rows that always have a value (name, address, city, country, e-mail) are unchanged.

## How are stored codes named?
- Address type: `pg_order_view_address_type()` names `residential` / `business` through `lang()`, escaped; another stored value is shown capitalised and escaped (it was printed with `ucwords()` unescaped and untranslated).
- Country: `pg_order_view_country()` turns a two-letter code into its name (`pg_geo_country_name()`) in the billing card and at the end of the shipping address line; an older order that stored a name keeps it.
- Requested arrival date: `pg_order_view_arrival_names()` reads the names of the order's arrival date codes in one query (enabled row first, else the newest) and `pg_order_view_arrival_text()` prints "date (name)", the name alone for a dateless choice, or the code when its row is gone. Before, the raw code `(AT-ONCE)` was printed without escaping.
- Contact link: `pg_order_view_contact_text()` gives the contact's name in the order of the contact's own country, else the company, else the e-mail, else `#<id>`; the link text was the bare id when the contact had no name.

## Where does the provider button go?
- The toolbar's payment button (`view_order.php`) reads "<provider> panel" (`lang('{var:1} panel')` with `ECOMMERCE_PAYMENT_GATEWAY`) and opens the provider's merchant panel in a new tab (`target="_blank" rel="noopener noreferrer"`): the transaction page when the order has a transaction id, else the dashboard. It was labelled "View Orders" (the screen's own name) and opened a 500×500 popup (#2050; the orders list got the same in #2481).

## What do the form, recurring and gift card rows print?
- The product form heading closes with `</div>` (it was `</legend>` on an order without a shipping recipient: the answers rendered inside the heading and each form card left a div open); an unlimited recurring line reads `lang('No limit')`; the applied gift card rows start from `''` and show "Givex Auth #" only for a Givex card (`givex != 0`) (#3764, test `tests/order_view_form_gift_cards_test.php`).

## Where are the Restore Order button and the order's columns taken?
- `pg_order_view_restore_button($status)` builds Restore Order for every cancelled order, after both shipping branches: it sat inside the branch with a shipping address, so a cancelled download, gift card or counter sale had no way back. `view_order.php` reuses `$row` for later result sets: an order column the cards print (e.g. `vat_id` for the EU VAT ID row) is taken next to the main query (tests `tests/view_order_restore_button_test.php`, `tests/view_order_vat_id_row_test.php`).

## Where do these rows stand since the redraw?
- The side panel and Payment print `.pg-kv` rows (`pg_order_view_kv()`, #11139); `pg_order_view_row()` stays for `print_order.php` and the gift card boxes. Layout: `ui/order-screen-wide-layout.md`.

## What is left?
- The "Withdrawal deadline" date on the legal documents card still prints in the US order (#2040 names it with the other date displays).

Test: `tests/order_view_rows_test.php`.
