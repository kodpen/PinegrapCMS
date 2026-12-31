---
name: mailchimp-sync-lists-and-orders
description: MailChimp sync: lists read page by page, a title for every product, orders without lines or already sent marked synced, opt_in_status from the order's own box
module: mailchimp_sync
---

## How does the sync read MailChimp's store products and merge fields?
- Page by page: `mailchimp_request_all()` (`mailchimp.php`) asks `pg_mailchimp_page_path()` pages of 1,000 (`count=1000&offset=N`) until `pg_mailchimp_next_offset()` says the last page was read (`total_items`, or a page short of 1,000).
- Before PR #13963 one request asked `count=999999`; MailChimp gives at most 1,000, so with more products the rest were posted again, MailChimp refused the known id and every later sync stopped there.
- A refused merge-fields read is logged and mailed; orders still sync, without SELF_GIFT.

## What title does a product or variant get?
- `pg_mailchimp_title()`: the short description, or the product name when it is empty. MailChimp refuses an empty title; a product without a short description stopped every sync.

## Which orders are sent?
- Placed ones only, `complete` or `exported` (`pg_mailchimp_order_status_sql()`), which the customer's `orders_count` and `total_spent` also read; a cancelled order is neither sent nor counted (`api/mailchimp-sync-hunt.md`).

## Which orders are marked synced without a post?
- An order with no line to send (only recurring items starting after the order date): marked, since MailChimp refuses an order without lines. Left unmarked it came back every run and, with Limit Sync, took the batch's places.
- An order whose post MailChimp refuses with 400 while it already has it (a run stopped between post and mark): a quiet `GET …/orders/<id>` finds it and it is marked synced; before, every later run stopped at it.
- An order without an e-mail address (`pg_mailchimp_customer_sendable()`), such as a walk-in sale: MailChimp cannot hold a customer without one, and the refused post stopped the sync at that order on every run.
- A 400 "Invalid Resource" (an address MailChimp rejects) still sets `orders.mailchimp_sync_error`.

## Whose purchase is a counter sale?
- Its buyer's, the order's contact (`pg_mailchimp_counter_sale_buyer()`): the contact's e-mail address and place (business, else home); the order's `user_id` is the cashier (#19236).
- It never subscribes: nobody is asked at the till (`orders.opt_in` is 0, `commerce/order-opt-in-nobody-asked.md`).
- `orders_count` and `total_spent` read `pg_order_rights_orders_sql()` of the account; without an account, the orders under the address and the counter sales of the contacts with it. A cashier's own site order no longer counts what they rang up.

## Which opt-in does an order send to MailChimp?
- `customer.opt_in_status` is `pg_mailchimp_opt_in_status()`: true only when the order's own box was ticked (`orders.opt_in`) and the address's newest `contacts` row is not opted out.
- Before, the newest contact was read first and the order only without one; a contact made without the question starts at `contacts.opt_in` 1, so an unticked order went out as subscribed.
- Architect (2026-12-06): built this way so nobody is reported to a third party as subscribed without having said so; a later opt-out on the site still wins (`workflow/decisions-made-product-178.md`).

## How does a site opt-out reach MailChimp?
- As the member's status: the sync's opt-out step sets an address whose contacts are all opted out to `unsubscribed` in the audience, once per opt-out, whoever added the member (`api/mailchimp-site-opt-out.md`, #13968). An order's `opt_in_status` still only reaches a member the order creates.

Tests: `tests/mailchimp_sync_test.php`. Running flag: `api/mailchimp-sync-running-claim.md`.
