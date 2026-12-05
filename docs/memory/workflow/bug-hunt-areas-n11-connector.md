---
name: bug-hunt-areas-n11-connector
description: Bug hunt of the n11 connector (connectors/n11.php, 2026-12-05): zero price, object reasons, thousands marks, the order cursor fixed; what read clean and what is left
---

## Which area was it?
- `includes/api/outbound/connectors/n11.php` whole: credentials and `mp_n11_call()`, stock and price push and task read, order pull and package shape, accept, collection request, invoice link (SOAP), category tree and attributes, listing create, catalogue read. Tests: `tests/marketplace_n11_test.php`.
- Read only, as far as the connector feeds them: the push and task part of `sync.php` (`refused`, missing verdict counted as ok), `mp_product_row()`.

## What was fixed?
- A product with no price was sent to n11 as `listPrice`/`salePrice` 0.00 on an account that sends prices; every other connector refuses it. `mp_n11_stock_price_skus()` now answers `refused` (product id => reason, stock included, as Trendyol) and the push hands it to the queue, so the row fails on its mapping with "has no price".
- A refused batch (`REJECT`, on submission or on the task read) printed "Array" when n11 gave its reasons as objects; both now go through `mp_n11_reason_text()`. `mp_n11_read_task()` takes the test transport.
- `mp_n11_minor()` read an amount with a thousands mark ("1.234,56", "1,234.56", "1.234.567") as 0; `mp_n11_decimal()` keeps the last mark as the decimal one when both appear and drops a mark written more than once.
- A pull that read its feed to the end moved the cursor to `time()` at the end of the pass, past the window end fixed at its start; a pass longer than about six minutes stepped over the packages modified in between. `mp_n11_read_to()` holds it to the window end. No red test can move `time()`; the helper is tested.

## What read clean?
- 401/403 and 429 before the body, the cut-off answer vs a long 5xx page, the error envelopes, `IN_QUEUE` without an id retried and `REJECT` final, the warehouse codes (exact, status token, escaped `_`), the 1000-SKU slice.
- The page cap and ceiling, `mp_feed_next_page()` restart, per-unit discount with `discount_total`, `mallDiscount` left out, address province/town order, the invoice link rules and envelope (GMT+3 day, number shape), the VAT rate rounding down (documented), the catalogue's last page.

## What is left?
- Whether n11 has a running task status other than `IN_QUEUE` (such as `PROCESSING`): the read treats any other status as finished and a SKU missing from the answer counts as done in `mp_sync_apply_results()`. Not confirmed from their documentation, so not changed.
- The order dates' GMT+3: the pull sends plain epoch milliseconds and reads them back the same way; only a live call can tell whether n11 shifts them.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/commerce/n11-api-facts.md
