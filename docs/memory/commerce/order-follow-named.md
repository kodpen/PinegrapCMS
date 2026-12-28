---
name: order-follow-named
description: Where an order and the order that follows it (exchange, sent again) name each other for staff and the buyer, who may open the link, what an exchanged return says, and why its refund date goes
module: order_follow_names
---

## Where does the buyer read which order follows which?
- On both order views (the order view widget and the classic page), both ways: `pg_order_follow_buyer_html()`. The page just after ordering says nothing of it, the order e-mail only while an exchange's difference is open (`order-exchange-rest-told.md`).
- Staff read it in the header line of View Order: `pg_order_follow_head()`. Both use one reading of the chain and pass the function that writes an order's name.

## Which orders may a buyer be told of?
- Only their own, by `pg_order_rights_user_id()` (a counter sale belongs to the contact's account, not to the cashier). Another account's order is neither linked nor numbered; its return card says "Exchanged." alone.
- A cancelled follower is not named: it replaced nothing. The reason staff gave for sending goods again stays with staff.
- A site without an order page gets the plain number.

## What does an exchanged return say to the buyer?
- "Exchanged with order #…", then what is still to pay, or was paid for the difference, or that the return paid for it in full; and what was given back. A finished one is called "Exchanged", not "Money refunded".
- It is `exchange_html` of `pg_return_customer_view()`, so `status_label` and the refund date of the storefront API follow it.
- In the widget: the tokens `__return_exchange_html` and `__return_exchanged` (1 or empty). The condition reads the second one: a token ending in `_html` is refused as a condition and its node never shows.
- A layout saved before these tokens tells it in the notice above the order (`pg_return_exchange_unplaced()`).

## When has an exchanged return no refund date?
- When its exchange order stands and took all the return is worth (`pg_return_exchange_settled()`), goods still on the way included: no "Refund due by", no red date in the Returns list, no reminder.
- The date stays while money is left to give back and for a return that only wishes an exchange.
- It comes back once the exchange order is cancelled: the return stays `refunded` in the table, but `pg_return_exchange_owes()` says it owes its worth. The buyer reads "goods received" with the date, the Returns list counts it as Open with "Money still owed", the reminders ring, the API gives its refund date. Before, the buyer read "Money refunded" for money that never went back, and no list named it (PR 22439).

## Why is the answer read for all rows at once?
- `pg_return_exchange_rows()` (through `pg_return_rows_exchanged()`) reads the exchange orders and the lines in five queries for the whole list and asks `pg_return_refund_estimate()`. A refund plan a row cost about 10 to 14 queries: the Returns list with 62 exchanged returns 665 queries, now 68; an order page with 20 of them 467, now 212 (209 before the feature). (confirmed 2, 2026-12-27)
- The plan is still asked for one row where the lines alone do not give the figure: an order with an ERP invoice, a set with a kept part, an order an open move of the base currency has not reached. Making the refund always asks the plan.
- Compared on a sandbox with a discount, a tax and one cent more or less paid: the two answers were the same.

## Where else does a buyer read an order's or a return's state?
- My Orders, the refund mail, the order's steps and the push messages were read: they name the order's own state or the money really given back, and stay as they are. An exchange finished with nothing left sends no mail.

## Tests?
- `tests/order_follow_names_test.php`, `tests/widget_default_parts_returns_test.php` (the part draws the line, as the classic list does).

Related: docs/memory/commerce/order-follow.md, docs/memory/commerce/order-exchange-press.md, docs/memory/commerce/order-sent-again.md, docs/memory/designer/widget-conditions.md
