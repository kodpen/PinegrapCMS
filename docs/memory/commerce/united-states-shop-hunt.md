---
name: united-states-shop-hunt
description: Bug hunt of a small shop in the United States (2026-12-29), from its installation to its first quarter: what was fixed, what read clean, what is left
module: print_paper, shipping, widgets_cart, widgets_express_order
---

## What was walked?
- A shop in Austin, Texas on a sandbox (PR #23190): US dollars, English, pounds and inches, month before day, 12-hour clock, the week from Sunday. Not repeated: what `install-country-hunt`, `tax-exemption-certificates-hunt`, `fiscal-year-hunt`, `bookings-clock-change-hunt` and `start-and-end-times-hunt` hold.

## What was fixed?
- Print Order, the queue poster and both certificates were laid out on A4. `pg_paper_size()` (`includes/fn/print_paper.php`) is the one list of the Letter countries; `erp_paper_size()` asks it.
- Puerto Rico, Guam and the other territories chosen as a country (not as a state of the United States) got "no shipping". The zone "US Territories" of `default.php` names them as countries too. A running site adds them on the zone's screen.
- Ticking "I am tax exempt" in the checkout widget left the old tax and total until the order was sent (`express-order-tax-address.md`).
- A delivery note put the ZIP code behind the street: "New York, NY 10001-2345" now, as the invoice has it.
- Quotes, invoices, purchase orders and delivery notes had no pound, ounce, inch, foot, yard, square foot, cubic yard or gallon in the unit box. A site whose Units choice is pounds and inches offers them after the others (`erp_waybill_unit_choices()`); their names are read on every site.
- The ERP's invoice file headed three columns "VAT Withholding…" on every site. Outside Turkey: "Withholding Code", "Withholding", "Invoice Withholding", in the same places.
- The carrier scorecard and a flow's value said "Province": `pg_address_state_words()`.

## What read clean?
- Installer: currency, time zone, date and hour formats, Texas 8.25%.
- Checkout to a Texas address, New York (8.875%), Georgia (no tax), APO AE, a P.O. Box, Puerto Rico as a state, an exempt buyer; ZIP+4, "(512) 555-0143", "Robert J. Miller Jr.".
- One order's figures to the cent on checkout, summary, View Order, print, invoice PDF, Order Report, Tax Report, receipt and refund mails; a refund of one line with its tax.
- Quote, purchase order, invoice, delivery note: Letter, 3/4/2026 for 4 March; none says VAT or "Tax invoice".
- A calendar event typed 03/04/2026 12:30 AM and 12:30 PM, over both clock changes and on Thanksgiving; 13/04/2026 is refused.
- A booking from a browser in Los Angeles: 12:00 PM with "America/Chicago" named, kept at that moment; a closed day and shorter hours by the staff member's exceptions.
- The ERP's invoice CSV: dates Y-m-d, a point as the decimal mark.

## What is left?
- A new site starts in kilograms and centimetres in every country (`install-region-built.md`): a decision, issue #23211.
- Not walked: a payment by check, the sheets read back in, a named tax zone per ZIP code.
- The personal data export prints on A4 (`privacy_export.php`), a file another PR changed at the time.

Tests: tests/united_states_shop_test.php, tests/express_order_live_tax_test.php, tests/erp_address_order_test.php. Related: docs/memory/commerce/address-in-country-order.md, docs/memory/platform/install-region-shipping.md
