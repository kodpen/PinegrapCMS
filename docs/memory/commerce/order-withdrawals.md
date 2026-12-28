---
name: order-withdrawals
description: The online right of withdrawal, its model: which orders and lines can be withdrawn from, until when, the pieces left, the repeat guard, how a statement is written, what an erasure does
module: withdrawals
---

## Until when can a buyer withdraw from an order online?
- `pg_withdrawal_order_state()` (`includes/fn/withdrawals.php`) alone answers: the order's `open`, `code` (why not), `until`, and for each line the pieces that can be named (`can`).
- Goods sent to an address close on the day the buyer is shown: `pg_legal_withdrawal_of_order()` ([[order-withdrawal-deadline]]), the legal period alone, never the shop's own longer one ([[shop-return-period]]). Only a recorded delivery closes it: an estimate is told while it lies ahead and closes nothing, though the order page still says that the right ended.
- What is not sent (a service, a download) counts from the day of the order, the last day included.
- No date known: the line stays open and staff answer. So do goods without an address while Shipping is off: nothing tells when they were handed over (`pg_withdrawal_line_counts_from()`).
- A legal period of 0 switches the function off (`pg_withdrawal_period_set()`, code `no_period`): its switch may not be turned on, and no link is printed.
- `pg_withdrawal_timing()` tells staff how a statement stood to the period: `late` only by a recorded day, `estimated` while nobody can tell.

## Which orders and lines take a statement?
- Completed orders, online ones: not a cart, a cancelled order, a counter sale (`type` local) or a marketplace import.
- A line whose product is marked has `exempt`, the reason's code, and cannot be named. The mark of today counts ([[product-withdrawal-mark]]).

## How many pieces are left?
- `pg_withdrawal_taken()`: statements that are not refused, plus return requests that hold goods. One opened from a statement (`order_returns.withdrawal_id`) is about the same pieces: the larger of the two counts, never both.
- A statement its returns answered (handled, no staff note) holds only what those returns hold: one closed with nothing sent frees its pieces for a new statement and for Record a Return. Before #22442 they were held for good.
- Pieces View Order refunded by lines count too (`pg_credit_points_lines_counted()`) and may have answered a statement: again the larger counts; a return that paid money is about other pieces.
- `ended` is said only where no line's period runs any more; where the lines still open are all taken, `nothing_left`.
- The other way round, `pg_return_held()` counts what is stated and not refused (`pg_withdrawal_taken_of_order($order_id, false)`, without refunds); with no statement it is one query.

## How is a statement written?
- `pg_withdrawal_create()` writes `order_withdrawals` and `order_withdrawal_items` in one transaction, under the lock of the order's returns (`pg_return_lock_name()`). `pg_withdrawal_check()` is the same without the write: the page's first step, a dry run ([[withdrawal-page]]).
- "The whole order" is stored as `whole` and as its lines, the pieces that could still be named then.
- The same words and pieces within 60 seconds answer with the first statement (`repeat`). At most 5 an hour for one order (`often`), refused ones counted.
- A name, address or note that is too long is refused, never cut: a statement is evidence.
- Statuses `received`, `handled`, `refused`; sources `link`, `lookup`, `account`, `panel`, `api`; a refused statement gives its pieces back.
- It checks no right and tells nobody: the caller does ([[withdrawal-panel]], [[api-withdrawals]]).

## What happens to a statement when its order or buyer goes?
- `delete_order()` removes the statements with their lines.
- An erasure and the retention rule of orders keep the row and replace the name, the address, both notes and the account (`pg_privacy_erase_tables()`); a statement the person made for somebody else's order is found by its account or address. Of a shared address, account and name say whose it is (`pg_privacy_address_owners()`).
- The export of a person's data has the section `withdrawals` with the lines, found as the erasure finds them.

Related: docs/memory/commerce/withdrawal-online.md, docs/memory/commerce/order-returns.md
