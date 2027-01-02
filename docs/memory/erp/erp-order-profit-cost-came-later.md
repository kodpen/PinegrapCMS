---
name: erp-order-profit-cost-came-later
description: An order sold before its product had a cost, or its feed price an exchange rate: the order profit job finds it once either comes and works its Profit card out again
---

## When is an "Incomplete" order worked out again after its product got a cost?
- On the next run of the order profit job (#19773), whatever gave the product its cost: an opening cost, a purchase invoice (in any currency, at its cost in the shop's own), a supplier feed's buy price. Before, only issuing a purchase invoice marked the orders, and those stuck from earlier stayed Incomplete with the whole price as profit, while Profit and loss counted the cost at once.
- `erp_order_profit_mark_costed()` marks them `stale` before the pass's own parts (`erp-order-profit-record.md`); the marked rows are then computed as any other.

## How does the job avoid reading the hopeless orders every hour?
- It starts from the costs given since its last look (`erp_product_costs.updated_at`, `supplier_feed_items.changed_at`), not from the incomplete orders. The place is kept in `config_text` `erp_order_profit_costs_seen` as "time|product id"; no place yet means every known cost is looked at once, which mends the orders stuck from before.
- Each look reads the last 10 minutes before the previous one again: a document writes its cost's time before its transaction is committed.
- Measured with 100,000 orders, 20,000 of them incomplete: the first look 0.8 s, a quiet hour under 0.01 s; the whole pass stays about 5 s, nearly all of it the recheck by `basis`.
- `order_item_components` has no index on `product_id`, so bundles are found by reading that table once per 500 costed products: 1.8 s for the first look with 300,000 parts.

## Which cost does the order take?
- The first one the job meets after it is known, the average of that moment; it is kept, so a later purchase never rewrites a costed line. The Profit card then says "taken after the sale, on <date>" beside the source, when the cost was taken more than a day after the order (`erp_order_profit_cost_taken_later()`).
- Never the last price paid: it is a hint for the next purchase. An average of 0 is no cost, as in Profit and loss (`erp-purchase-undone-cost.md`).
- A cost of 0.00 (a purchase at no price) is no cost: the order stays Incomplete and Profit and loss counts the line in "no cost known".
- With one of two products costed the order stays Incomplete and counts the known part. A bundle needs every part's cost.

## What when the feed's price is in a currency that had no exchange rate? (#19795)
- Once the rate is added, the next run works the waiting orders out: `erp_order_profit_mark_rated()` compares the currencies that have a rate now with those of its last look (`config_text` `erp_order_profit_rates_seen`) and reads only the products whose feed price is in a new one. Before, the order stayed Incomplete until the feed's price itself changed.
- A rate that changes, or is taken away, moves no order: a line that has its cost keeps it.
- The rate is the store's own (`currencies.exchange_rate`) at the moment the job works the order out, as for every line costed from a feed; not the rate of the order's day.

## Can it change a closed period?
- No booked figure: the pass writes `erp_order_costs` and `erp_order_profit` only, no invoice, ledger or till. The profit shown for an old order does change, as Profit and loss does.

## Why can Profit and loss still differ from the orders' sum?
- Profit and loss costs an order without an invoice at today's average (`erp-profit-report.md`), the order keeps the cost it met first; they part once a later purchase moves the average.
- A line costed at a supplier feed's buy price (#24423): Profit and loss reads the feed's price and the exchange rate of today, the order keeps the feed cost it met first; they part once the price or the rate changes, or a purchase invoice gives the product an average. Before, the report counted such a line at no cost at all.

## Which tests cover it?
- `tests/erp_order_profit_cost_later_test.php`.
