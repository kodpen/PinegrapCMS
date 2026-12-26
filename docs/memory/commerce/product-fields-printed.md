---
name: product-fields-printed
description: Which of a product's four custom fields the buyer's papers print (packing slip, Print Order): the tick per field in Site Settings, its config_text row, who asks it and who does not
module: product_fields_printed
---

## Which papers print a product's custom fields for the buyer?
- The packing slip (`print_packing_slip.php`) and Print Order (`print_order.php`, also opened from a counter sale), a column a field. Heading, cell and column count each ask `pg_product_field_printed($number)` (`includes/fn/product_fields_printed.php`): the field has a label and its tick is on.
- A new paper, mail or page that prints these fields to a buyer asks the same function.
- Architect (2026-12-25): a tick per field, "Print on the packing slip and the order", all on for a running site, so nothing changes until a shop takes one away; the sentence naming both papers stands at the setting and under each field on the product form. Before, neither screen said that the fields print.

## Where is the tick kept?
- Site Settings > Ecommerce > Store, under each "Custom product field #N label". One `config_text` row, `product_fields_printed`, JSON `{"1":1,"2":0,"3":1,"4":1}`; on a running site written on the first change only.
- No row, broken JSON, a missing number: the field prints. A fifth key is left out.
- Saved by who saves the Ecommerce settings (manager and above), only when the card drew the ticks (`product_fields_printed_card`); a change leaves its own audit line under those settings, both sides in it.
- The papers read the setting of the moment they are printed: an old order printed today follows today's ticks.

## How does a new site start?
- Field 1, which the seed names "Inventory Location" (in the chosen language; English on the classic sample site), is off; the other three are on. Architect (2026-12-25): a shelf is for staff, not for the buyer.
- `pg_install_seed_fields_printed_write()` (`includes/fn/install_seed.php`) writes the row once, with the last step `new_site_mark`: every new site, from the baseline or the classic sample site, after the versions made `config_text`. The number comes from the seed's own text (`pg_install_seed_shelf_fields()`), not from the label's language.
- An upgrade writes no row; a restored or copied site keeps the row it brings, or none.

## Who shows the fields without asking the tick?
- Staff: View Order, the products list, order and product exports, the API and MCP, Workspace proposals and flows. The tick is about paper for the buyer.
- The site: the catalogue widgets' `__custom_field_1` … `__custom_field_4` show a field only where a designer placed it; the setting's sentence says so.
- Nobody else prints them: order and shipping mails, receipts, the printable invoice, the buyer's order page, carts, quotes, product feeds, structured data and marketplace listings do not hold them. Custom Field #1 and #2 of an order are the billing form's, another thing.

Tests: `tests/product_fields_printed_test.php`, `tests/install_seed_test.php`. Related: docs/memory/commerce/pick-pack-slip.md, docs/memory/data/config-table-no-varchar.md
