---
name: base-currency-move-sums-told
description: Base currency move, last part and end (BC5b, #18782): visit and daily totals, customer figures worked out again; the list of what is converted, left and looked at by hand, its notice
module: base_move_sums, base_move_told
---

## Which sums are converted?
- The part `sums`, last: `visitors.order_total` and `visitor_stats_daily.order_total`, row by row.
- An order adds to its visit's total, so a visit seen in the last day before the move is in the copy: what it had then is converted, what was added since stays. An older visit is converted when its last page view is older than that day.
- While the part is open `pg_visitor_cleanup_run()` writes and removes nothing, so a statistics day found is of the old base; "Clean up visitor records" says that another cleanup runs.
- A total too high for its column gets the highest: a statistic never stops the move.
- `customer_values` and `customer_rhythm` are not converted: the end asks their passes to start over (`pg_base_move_sums_customers()`), as every order has its currency by then.

## Where does the list of a move come from?
- `includes/fn/base_move_told.php`. Before the answer `pg_base_move_outlook()`: `converts` (part => name => count; null is "not counted", the visits), `leaves` (sentences), `by_hand` (name, text, count or null, url). It only reads: 0.03 s on the sandbox.
- After the end `pg_base_move_result($move)` gives `converts` and `by_hand` from the record; the counts by hand are in `done['sums']`.
- By hand: price endings, flows with a condition, texts, marketplace prices; the last and the flows only when there are any.
- A new part gives its names in `pg_base_move_told_names()` and its count before a move in `pg_base_move_ahead()`.

## What does the end write?
- `pg_base_move_tell()`: one Site Log line with the counts group by group and what to look at by hand, and one notice `base_currency_moved` for role 0. Its text is built from the record in the reader's language (`pg_base_move_notice()`), so once a later move replaces the record it has only its title. The bell cuts it after two lines, so what to look at by hand comes first; it opens the base currency's Edit Currency, whose card shows the whole list.
- A run killed between the end of the move and these two loses them; each part's own Site Log line is there.

Tests: `tests/base_move_settings_test.php`.

Related: docs/memory/commerce/base-currency-move-settings-job.md, docs/memory/commerce/base-currency-move-job.md, docs/memory/visitors/visitor-retention-and-cleanup.md
