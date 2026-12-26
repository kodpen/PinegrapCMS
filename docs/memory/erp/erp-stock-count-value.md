---
name: erp-stock-count-value
description: The Value column of a stock count and its missing, more and net totals: at which cost, how a product without a cost is named, in which currency and decimals, who sees it
---

## What does the count's screen show?
- Each line's difference at the product's average cost (the Value column of `erp_stock_count.php`), and in the Summary card the value missing, the value more and the net. `includes/erp/stock_count_value.php` works them out.
- The formula is the stock screen's (`erp_stock.php`) and the accountant's pack's: `avg_cost * pieces`, with `erp_stock_cost()`; here each line is rounded and the lines add up, there the exact sum is rounded once.
- Open count: the difference the apply would make. Applied count: the difference it made, as the Difference column shows it.

## How does a line look on a phone?
- "Add to the count" wraps (`text-wrap`): the German label ran out of its box (#21079).
- The product, its code and the sentences about it take the whole width; Stock, Counted, Difference and Value stand on one row under them, below headings that still sort (`.erp-count-table` in `backend.src.css`). The sentences stood in the Stock cell before and broke to one to three words a line at 390 px (#21067).

## At which day's cost?
- Today's. The average cost of the day of the apply is not stored (no column for it), so a purchase invoice booked later moves the figures; the screen says so on an applied count, with the date.

## What of a product without a cost?
- Its value is a dash and it is not counted as 0: the Summary says how many products with a difference have no cost.

## In which currency?
- The books' (`BASE_CURRENCY_CODE`), in the currency's smallest unit: a yen shop's line is rounded to whole yen and written without decimals, so the lines add up to the totals.

## Who sees it?
- Whoever opens the count: the screen has the same gate as the stock screen (`validate_erp_access()`), which shows every average cost.

## Is it booked?
- No. Architect (2026-12-24): information only. A count carries no cost and writes no entry (`erp-stock-count.md`).
- Profit and loss reads the net of each applied count (`erp_stock_count_applied_totals()`) as goods lost: `erp-profit-goods-lost.md`.
- The API gives the same difference and value a line: `erp-stock-count-api-answer.md`.

Tests: `tests/erp_stock_count_value_test.php`.

Related: docs/memory/erp/erp-stock-count.md, docs/memory/erp/erp-stock-moves-and-cost.md
