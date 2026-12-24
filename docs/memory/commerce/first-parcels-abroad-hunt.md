---
name: first-parcels-abroad-hunt
description: Bug hunt of a shop that sends its first parcels abroad (2026-12-23): customs value after an order discount, a long street on the classic shipping page; what read clean, what was left
module: shipment_labels
---

## What did the hunt follow?
- A shop that sold only at home opens a country inside the EU, one behind customs and one with another alphabet, on a sandbox: zones, tax zones, orders to Greece, France, Switzerland and Ukraine from the classic checkout to the slip, the invoice and the mail, a country changed at the last step, a return with its tax, the One-Stop Shop Report. No carrier was called: the label's request was read in code and unit tests.

## What was fixed?
- A label behind customs declared each line at its price before the order discount, so the buyer paid duty on money never paid. `pg_shipment_label_paid_items()` takes the line's share off (`pg_order_discount_shares()` over the whole order's lines, so two recipients do not both carry it); the parcel's total is summed from the same lines. Outbound and return labels.
- A line whose share takes it to nothing keeps its price: the goods still have a value, and carriers refuse 0.
- The classic shipping address page held Address 1 and Address 2 at 50 characters while the column holds 255: a pasted long street lost its end without a word. Both boxes read `pg_address_line_length()`.

## What read clean?
- The tax follows the country at once when it changes at the last step; the state of the old country is cleared; the order is refused until a shipping method is chosen again, which works the cost and its subtotal tiers out anew. A country no zone covers is refused with a sentence.
- Greek, Cyrillic, Polish and accented letters on the packing slip, the printed order, the invoice, the ERP invoice's PDF and the receipt mail.
- The VAT exemption is dropped on a change of country; a VIES that does not answer is told and exempts nobody.
- One of two units sent back: the refund carries the buyer's country's tax. The report lists each country at its own rate.
- A parcel the carrier returns: the status, the end of the polling, the tower's `returned` problem, a new number after it.

## What was left?
- Where two zones cover an address and the cart's products allow both, the one charged is the first in the products' own zone rows, not a fixed one (`get_valid_zones()`): reported as a bug.
- The ERP invoice's PDF draws Chinese, Japanese, Korean and Thai letters as empty boxes: DejaVu Sans does not hold them, and a font that does weighs megabytes.
- An offer's free gift line is declared at 0.00.
- An ERP account that exists keeps its own address on the invoice of an order billed elsewhere (erp-account-contact-link.md).

Tests: `tests/first_parcels_abroad_test.php`, `tests/address_lengths_test.php`.

Related: docs/memory/commerce/carrier-label-customs.md, docs/memory/commerce/shipping-rate-paths.md, docs/memory/commerce/address-text-lengths.md
