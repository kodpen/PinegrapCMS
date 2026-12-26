---
name: orders-over-years-late-counts
description: All Orders over a period of more than 50,000 orders opens first and its quick filters' counts are filled in by one later request; the threshold, the request, the waiting mark, how it was measured
module: order_list_late_counts, order_list_figures
---

## When do the quick filters' counts come after the page?
- When the list's period holds more than 50,000 orders (`pg_order_list_late_limit()`) and the quick filter is All or Awaiting payment. Below it the page is drawn whole, with the same HTML as before.
- The number of orders decides, not the length of the period: a small shop's ten years open whole.
- A list of To ship, Shipped, Delivered or proofs has walked every order's lines for its own total already; late counts save nothing there, so it stays whole.

## How is the number of orders asked?
- `pg_order_list_late_probes()`: `SELECT 1 … LIMIT 1 OFFSET 50000` on the order date's index, 15 ms at most. For ship and delivery dates it first asks whether the shop has that many orders at all; the period itself takes 0.2 to 0.5 s on a million.

## Why 50,000?
- The figures query with the counts, seconds: 14,000 orders 0.39, 55,000 0.81, 69,000 1.01, 167,000 3.1, 1.00 M 15.0. Without them 0.04, 0.14, 0.18, 0.66, 1.9. One second is about 70,000 orders on the test machine; 50,000 leaves room for a slower host.

## How does the later request work?
- `view_orders.php?counts=1&list_tab=…`, right after the rights check and before anything keeps a filter: `pg_order_list_late_reply()` closes the session, so the person's next click does not wait, and answers every count at once in JSON.
- `list_tab` is a key of the filters themselves, so a page cannot get the counts of another choice; an unknown one gets 409. The right is read from the user's row at every request: taken away after the page was drawn, only a refusal comes back.
- Leaving the page drops the request in the browser; the database finishes its query (15 s more over six years). Three such counts at once on four cores: the month's list 1.6 s instead of 1.3, six years 3.5 instead of 3.2; six at once: the month 2.2 to 2.5.
- No polling and no second try: on a failure the marks go and the filters work without a number.

## What does the person see?
- All and the filter in use have their number at once; the others hold a small spinner with a hidden "Loading..." (`.pg-seg-count-late`, also on the Design examples screen).
- The place is as wide as the number of All (`--pg-seg-count-width`), which no other passes, so nothing moves. `position: relative` on it keeps the hidden text from widening the page on a phone.
- The proof filter is hidden until a proof is counted, unless the shop uses proofs.

## What does it save?
- 1.00 M orders, 1.72 M lines, MariaDB 10.11. Six years: the list after 3.2 s, the counts 15.5 s later (whole 17.0). One year (164,000 orders): 2.3 s and 3.1 s later (whole 4.7). One month (14,000) is drawn whole, 1.4 s. Not measured on MySQL.

## How were the million orders made?
- With MariaDB's `seq_1_to_1000000` tables, `INSERT … SELECT` into `orders` (one each 189 seconds, six years; 1 in 80 incomplete, 1 in 35 cancelled), `ship_tos` for six of seven, 1 to 4 `order_items`, a parcel for nearly every address (the newest 10,000 in transit, the rest delivered), `order_refunds`; then `ANALYZE TABLE`.

## Where else are these counts drawn?
- Nowhere: the list's total, the period before, Summary and the exports do not read them. The menu's To ship count is its own (`to-ship-count-speed.md`).

Related: docs/memory/commerce/orders-over-years-speed.md, docs/memory/commerce/orders-list-quick-filters.md, docs/memory/ui/look-design-examples.md
