---
name: subscriptions-bulk
description: Skip one delivery or change the product for all subscriptions of a product (#20546): the screen, the run in pieces, how it is taken up again, what a refused subscription says
module: subscription_bulk
---

## Where is it and who opens it?
- `edit_subscriptions.php`, opened from the Subscriptions screen; the gate is the one of `edit_subscription.php`. Module `includes/fn/subscription_bulk.php`.
- It has two moves: skip the next delivery (`subscriptions-skip.md`), and change the product. No typed price, no other period, no second skip.

## Which rules does a subscription go through?
- The single action's own: `pg_subscription_operator_action()` for a skip, `pg_subscription_change_shop_plan()` and `pg_subscription_change_posted()` for a change. Checks, prices, locks and mails are those; the run only hands over one subscription after the other.
- A refused one is kept with the words of the refusal and stops no other.
- A subscription moved to another product since the start is refused by the run itself, and so is a change once the new product's price is another than the one the start was agreed to.

## What is said before the start?
- How many running subscriptions the product has, on how many the move can be made now, why not on the others (counted by reason), what happens to the rest and whether a mail goes out. One confirmation. A start whose list or price changed since is refused (`pg_subscription_bulk_state()`).
- A change also counts out those in another currency than the store's, and once the new product is chosen those it does not fit by period, number of payments or delivery (`pg_subscription_bulk_offers()`, #23813; before, they were counted as possible and refused in the run).
- An address, stock or form refusal of a change shows only in the run: the preview counts what the row itself tells.
- With no "Subscription Changed" profile but one for a price change, only customers whose amount goes up are mailed, and the screen says so (`pg_subscription_bulk_mail_text()`).

## How does the run go on?
- The page asks for one step after the other by fetch, 8 s each, one subscription at a time. Only the Start or Continue button makes a page work on it (a session flag), no address does.
- Files: `data/subscription_runs/<product>.json` (the list and who began), `<product>-<token>.log` (one JSON line per begun, finished or ended), `<product>.lock` (flock). One run a product; the last is kept 30 days, removed by the job part `subscription_runs`.
- No table: nothing in it outlives the 30 days, and the history of each subscription is in `subscription_events`.

## What if it breaks off?
- The page closed: the step under way ends, the run waits, Continue takes it up. A killed request: a subscription begun and not finished is looked up in `subscription_events` first; the run's own event there counts as done. Cut off at the same one twice, it is refused and named.
- The row and its history are written in one transaction (`pg_subscription_transaction()`), for the single action too. Before, a request killed between them left a changed line with no history and no price notice, and the run read it as someone else's change.
- A skip or change is never called inside another transaction: its START TRANSACTION would commit that one. No caller does (panel, My Account, Site API, Workspace; read in the query log, #23770).
- 90 kills in two runs of 672 left each moved subscription with exactly one event (#23770).
- A request killed after the transaction and before the mail loses that one mail, as the single action does.

## What does a second person see?
- The flock lets one step work at a time; a second start is refused and shown the run, its Continue follows it and goes on when the first page stops.

## How fast is it?
- 41 to 48 queries with 1 subscription and with 3,080; 34 to 136 ms. A step makes some 50 to 100 changes a second on a sandbox.
- `subscriptions.product_id` has no key: the preview reads the table once.

Related: docs/memory/commerce/subscriptions-skip.md, docs/memory/commerce/subscriptions-change-shop.md, docs/memory/commerce/subscriptions-move-lock.md
