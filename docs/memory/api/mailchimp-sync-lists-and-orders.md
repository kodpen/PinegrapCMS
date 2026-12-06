---
name: mailchimp-sync-lists-and-orders
description: MailChimp sync of the general job: lists read page by page, a title for every product and variant, orders with no line or already in MailChimp marked synced (PR #13963)
module: mailchimp_sync
---

## How does the sync read MailChimp's store products and merge fields?
- Page by page: `mailchimp_request_all()` (`mailchimp.php`) asks `pg_mailchimp_page_path()` pages of 1,000 (`count=1000&offset=N`) until `pg_mailchimp_next_offset()` says the last page was read (`total_items`, or a page short of 1,000).
- Before PR #13963 one request asked `count=999999`; MailChimp gives at most 1,000, so with more products the rest were posted again, MailChimp refused the known id and every later sync stopped there.
- A refused merge-fields read is logged and mailed; orders still sync, without SELF_GIFT.

## What title does a product or variant get?
- `pg_mailchimp_title()`: the short description, or the product name when it is empty. MailChimp refuses an empty title; a product without a short description stopped every sync.

## Which orders are marked synced without a post?
- An order with no line to send (only recurring items starting after the order date): marked, since MailChimp refuses an order without lines. Left unmarked it came back every run and, with Limit Sync, took the batch's places.
- An order whose post MailChimp refuses with 400 while it already has it (a run stopped between post and mark): a quiet `GET …/orders/<id>` finds it and it is marked synced; before, every later run stopped at it.
- A 400 "Invalid Resource" (an address MailChimp rejects) still sets `orders.mailchimp_sync_error`.

## How does a site opt-out reach MailChimp?
- It does not: only `customer.opt_in_status` of an order is sent, which MailChimp applies to new members only. Open for a decision: issue #13968.

Tests: `tests/mailchimp_sync_test.php`. Running flag: `api/mailchimp-sync-running-claim.md`.
