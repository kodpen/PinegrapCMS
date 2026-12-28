---
name: erp-api-fine-unit-price
description: unit_price and unit_price_exact of a line over the Site API, MCP and a proposed quote: what unit_price alone keeps, how a sent line is matched to a stored one, what is refused
---

## Which fields does a line have?
- `unit_price`, whole hundredths, rounded, always there; `unit_price_exact`, the price as text ("0.085", "19.99", "1250"). On every line of an invoice, a quote, a purchase order and a quote template, read and written.
- A write sends either or both. Both have to be the same price, else 422 on `unit_price_exact`; so are a fifth decimal and a comma. 503 while the site's update has not added the fine column.

## What does unit_price alone mean?
- Architect (2026-12-26): equal to the rounded price the line gives, it keeps the exact price; any other value is a new price in hundredths. Exactly 0.09 on a line of 0.085 is asked for with `unit_price_exact`.
- Symptom before: a document of 859.86 read and sent back unchanged came to 910.44, since 9 was stored as 0.09.
- On a new document there is no line to keep a price of: lines copied from another document go with `unit_price_exact`, or 0.085 becomes 0.09.

## How is a sent line matched to a stored one?
- `erp_line_prices_keep()` in `includes/erp/line_price_sent.php`: the purchase order line's key first, then product and description, wherever the line stands. One found by neither had its description changed: by its product, or without one by its place, when no other sent line stands for that line.
- One stored line may stand for several sent ones with its words: a line split in two keeps its price twice.
- Alike lines at different exact prices that round alike: the quantity decides, then the order when as many are sent as there are; else 422 on `unit_price`, asking for `unit_price_exact`. Nothing is guessed.
- Not `erp_on_behalf_match()`: it gives each stored line once and does not look at the price.

## And an account's own prices?
- `/erp/accounts/{id}/prices`: `price` and `price_exact` by the same rule, matched by the product (`erp_api_account_prices_keep()`). A price of 0.004 is `price` 0 with `price_exact` "0.004"; no price is null in both. `net_price` stays the shop's whole hundredths.

## What does an assistant's proposal do?
- `ws_change_erp_lines()` reads the price with the same `erp_line_price_sent()` and keeps both fields; the card shows 0,085 as the editor does and the quote is written at it. A change only adds a quote, so `unit_price` alone is a new price there.

## What gives no line price?
- The ERP's webhooks: no event carries a document's lines (`webhook_payloads.php`); a receiver reads the document. A stock move has a cost, given as `unit_cost` and `unit_cost_exact` (`erp-fine-stock-cost.md`).

## Where does the rule stand for a client?
- One sentence in the description of `lines`, which the MCP tool carries; how lines are matched in the route's `details`, the OpenAPI document alone, since a tool holds at most 4,096 bytes.

Tests: `tests/erp_api_fine_price_test.php`.

Related: docs/memory/erp/erp-fine-unit-price-lines.md, docs/memory/erp/erp-fine-unit-price-model.md, docs/memory/workspace/workspace-sales-quote-change.md
