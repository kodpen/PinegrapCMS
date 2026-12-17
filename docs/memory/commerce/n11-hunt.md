---
name: n11-hunt
description: Bug hunt of the n11 connector: the empty country of imported addresses (now TR), what read clean, what was left unverified
---

## What did the hunt fix?
- `mp_n11_address()` (`connectors/n11.php`) writes `country` `TR` when n11 names none; n11 sells and delivers in Turkey only and its addresses carry no country field.
- Symptom before: every imported n11 order had `ship_tos.country` and `billing_country` empty, so the label screens (`shipment_labels.php`, the `=== 'TR'` branches) sent no province code and an empty country to the carrier.
- A country n11 does name is kept. Old rows are not changed; `pg_ship_to_reversed_tr_swap()` already reads an empty country as TR.
- Test: `tests/marketplace_n11_test.php` (`…address_without_a_country_is_turkish`).

## What read clean?
- `mp_n11_call()`: 401/403, 429, cut-off body, error envelopes, non-2xx without an envelope; nothing failed is returned as ok.
- Stock/price body (`mp_n11_stock_price_skus()`): list and sale price together, zero price refused per product, untracked and n11-warehouse quantities left out, quantity already clamped at 0 by `mp_product_row()`; REJECT vs IN_QUEUE in `mp_n11_task_handle()`.
- `mp_n11_minor()`: PHP's `round()` pre-rounds, so `3.335` gives 334, not 333; no exact-decimal helper is needed for their two-decimal amounts.
- Order pull cursor and paging, package mapping (seller discounts only, `discount_total`), stage map, approval refusals per line, invoice link SOAP envelope and answer, listing body, VAT snap to 0/1/10/20, catalogue read with `sender=ALL`.

## What was left?
- The pull sends plain epoch milliseconds although the code comment and `n11-api-facts.md` say "GMT+3"; an epoch has no zone, and no live answer was available to check whether n11 reads it as Istanbul wall time. Not changed.
- n11 does not declare `order_line_cancels`: a line cancelled inside a package that goes on stays on the order. Whether n11 marks such a line (`orderItemLineItemStatusName`) or splits the package is not known without a live answer.
- `mp_n11_read_task()` treats any task status other than IN_QUEUE/REJECT as finished; a status such as PROCESSING, if n11 has one, would close the rows as done.

Related: docs/memory/commerce/n11-api-facts.md, docs/memory/commerce/n11-old-address-order.md
