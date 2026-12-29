---
name: withdrawal-panel
description: A buyer's online statement of withdrawal in the panel: the Withdrawals tab of the Returns screen, one statement's screen, its moves, who is told, the reminders, what two people at once leave
module: withdrawal_panel, withdrawal_staff
---

## Where do staff see a statement?
- Returns › tab "Withdrawals" (`view_returns.php?tab=withdrawals`), a server list of 100 rows a batch (`pg_withdrawal_list_source()`, list `view_withdrawals`), those that wait first; one opens in `view_withdrawal.php?id=`. The order screen's Returns card names those that wait.
- The rights of the Returns screen. Without them: no tab, no rows (403), no bell line, no count.
- The tab stands while "Withdrawal online" is on or a statement exists (`pg_withdrawal_panel_shown()`); else nothing new is seen.

## Who is told of a new one?
- `pg_withdrawal_tell_staff()`: the activity log, the bell (kind `order_withdrawal`, `form_id` the statement), a mail to the shop's order address, else the site's, and the event `order.withdrawal.received`. Over the API: its own log line ([[api-withdrawals]]). Called after the receipt, never for a repeat.

## What can staff do?
- `pg_withdrawal_standing()` reads the order anew and says which moves there are; none changes money or stock itself.
- Open the return, a form for each delivery that left: a return of source `withdrawal` with `withdrawal_id`, approved at once with carrier, code and note, the buyer mailed by the approval. What went to no address is received at once ([[order-returns-without-delivery]]). Every piece in a return: the statement is handled.
- Cancel the order, only while nothing left and the buyer keeps nothing: a link to the order's own cancel box (`#order-cancel-modal`). A cancellation from any door marks the waiting statements handled (`pg_withdrawals_order_cancelled()`, only with the order's status `cancelled`: a part refunded or returned elsewhere answers none).
- Restore Order lets what that cancellation answered wait again (`pg_withdrawals_order_restored()`; known by its note and `handled_at`), the money due from the first statement; Restore's notice says so on the order's screen and in the Workspace. Architect (2026-12-28), #22455.
- Mark handled, with a note, no mail. Refuse, with a reason mailed to the buyer in the statement's language; not once a return stands.
- Pieces not sent get no return (#23093): a card says to refund them on the order's screen, then Mark handled; if it has no refund for the payment (`pg_payment_refund_on_order_screen()`: offline, on account), by hand (#23271). Sent pieces the buyer kept are counted off first; a line whose sending is unknown is not cut.
- "It may wait until the goods are back" stands only while goods are to come back (`pg_withdrawal_goods_awaited()`); the API's `refund_may_wait` does not ask it.
- The day the money is due stays in sight after the answer, until it is paid: [[withdrawal-return-money-day]].

## What keeps two people from answering twice?
- Every move runs under the lock of the order's returns and reads the statement again; `pg_withdrawal_settle()` changes only one that waits. A return takes at most the pieces no return of the statement holds (`pg_withdrawal_return_lines()`), asked again under the lock in `pg_return_create()`: the second press is refused "changed", also after 60 seconds.
- Two at one moment, open/open, open/refuse, refuse/handled: one wins.

## When does the bell remind?
- At 3 days without an answer and at 10, once each (`pg_withdrawals_remind()`, general job part `withdrawal_reminders`). How far: `config_text` row `withdrawal_reminded`, moved on by a claim before each bell. A job that stood still rings once, for the later.

## What else holds?
- A statement that waits keeps its order from the retention rules as an open return does.
- An erased address reads "Erased" and is mailed nothing.
- 50,000 statements: the tab 46 ms, a search 126 ms (sandbox).

Tests: `tests/withdrawal_staff_test.php`.

Related: docs/memory/commerce/order-withdrawals.md, docs/memory/commerce/withdrawal-page.md, docs/memory/commerce/order-returns-panel.md
