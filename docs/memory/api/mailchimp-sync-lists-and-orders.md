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

## Which orders are marked synced without a post?
- An order with no line to send (only recurring items starting after the order date): marked, since MailChimp refuses an order without lines. Left unmarked it came back every run and, with Limit Sync, took the batch's places.
- An order whose post MailChimp refuses with 400 while it already has it (a run stopped between post and mark): a quiet `GET …/orders/<id>` finds it and it is marked synced; before, every later run stopped at it.
- A 400 "Invalid Resource" (an address MailChimp rejects) still sets `orders.mailchimp_sync_error`.

## Which opt-in does an order send to MailChimp?
- `customer.opt_in_status` is `pg_mailchimp_opt_in_status()`: true only when the order's own box was ticked (`orders.opt_in`) and the address's newest `contacts` row is not opted out.
- Before, the newest contact was read first and the order only without one; a contact made without the question starts at `contacts.opt_in` 1, so an unticked order went out as subscribed.
- Architect (2026-12-06): built this way so nobody is reported to a third party as subscribed without having said so; a later opt-out on the site still wins (`workflow/decisions-made-product-178.md`).

## How does a site opt-out reach MailChimp?
- Only through `opt_in_status`, which MailChimp applies to new members only; a member already in the audience keeps its status. Owner (2026-12-06): the opt-out is pushed as the member's status `unsubscribed`, for every member of the audience (`workflow/decisions-made-product-179.md`); not built yet (issue #13968).

Tests: `tests/mailchimp_sync_test.php`. Running flag: `api/mailchimp-sync-running-claim.md`.
