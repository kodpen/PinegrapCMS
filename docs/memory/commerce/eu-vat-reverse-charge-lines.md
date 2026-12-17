---
name: eu-vat-reverse-charge-lines
description: The reverse charge of a VIES-confirmed VAT id is decided per line: goods delivered in the shop's own country are taxed, other lines stay exempt; the box still exempts the whole order (#16096)
module: vat_checkout
---

## What is decided per line?
- Architect (2026-12-17): the reverse charge of a VIES-confirmed id is decided for each line, not the order. Goods never leaving the seller's member state are a domestic sale, VAT due whatever the buyer's id (#16096).
- A line taxed on the shop's country (`pg_erp_store_country()`) is taxed as with no id. A line to another country, and a line with no recipient (service, digital product; taxed on the billing country), stays exempt.
- The country is the one the line's tax is already taken on (`order_items.tax_country`'s source): the recipient's `ship_tos.country`, else the billing country. A pick-up line keeps its recipient's address, so a pick-up in the shop's country is domestic.
- Before: `pg_vat_exempt_decision()` looked at the billing country only and the order's flag zeroed every line, so goods to a German recipient of a German shop went out without VAT for a French id.

## How does update_order_item_taxes() tell the box from the reverse charge?
- `pg_vat_order_tax_mode($tax_exempt, $vat_id)` (pure): `exempt` = the flag without `orders.vat_id` (the tax-exempt box, every line zero as before); `reverse_charge` = the flag with `vat_id`; `taxed` otherwise.
- `pg_vat_reverse_charge_lines($lines, $mode, $site_country)` (pure) zeroes the rate and the tax country of the lines `pg_vat_line_reverse_charged()` (`vat_check.php`) names; the others keep their rate and `tax_country`.
- The flag and the three `vat_*` columns are still written as before, also when every line turned out domestic: they are the accountant's proof. No schema.
- A ticked box together with a confirmed id: the id wins, as before (the form redraws the box unticked once `vat_id` is set).

## Where does the note follow the lines?
- `pg_vat_order_lines($order_id)` counts exempt and taxed lines (`pg_vat_line_split()`, pure): with `tax_country` a line taxed in a member state is taxed, '' or NULL is exempt (so orders placed before keep their note); without the column the recipient decides.
- `pg_vat_order_note()` reads `vat_lines`: '' when no line is exempt; a mixed order adds "Goods delivered in the country of the seller are charged VAT." `pg_vat_order_columns()` adds it for the preview, receipt and e-mails; `view_order.php`, `print_order.php`, `get_view_order_screen_content.php` and `erp_order_invoice_notes()` read it too.
- "Tax-Exempt" shows only for the box or a reverse charge with at least one exempt line (`pg_vat_order_tax_exempt_shown()`, `pg_vat_customer_billing()`).
- The checkout notice says domestic goods are charged VAT: the express form writes recipients after the check, so the notice cannot count them.

## What stays as it was?
- Orders already placed are not taxed again. The API `orders` and the One-Stop Shop Report read each line's own tax and `tax_country`: a domestic line shows its tax and falls in the shop's own country, kept apart from the OSS lines.

## Which tests cover it?
- `tests/vat_checkout_test.php`: every line domestic, every line abroad, mixed, no recipient, the box, the note and the notice, both express order doors.
