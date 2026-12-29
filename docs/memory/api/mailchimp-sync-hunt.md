---
name: mailchimp-sync-hunt
description: Bug hunt of the MailChimp sync (December 2026): flag cleared on a thrown error, cancelled orders not sent, a refused product passed over, unchecked keys; what read clean, what was left
module: mailchimp_sync
---

## What did the hunt read?
- `mailchimp.php` (claim, products and groups, orders, opt-out step, `mailchimp_request()`, `mailchimp_request_all()`), `includes/fn/mailchimp_sync.php`, `mailchimp_opt_out.php`, `mailchimp_settings.php`, `mailchimp_key.php`, the Mailchimp save in `connections.php`, job.php's `mailchimp` part, `get_product_group_for_product.php`.

## What was fixed?
- Running flag: `mailchimp_sync()` clears `config.mailchimp_sync_running` in a `finally`. An error thrown half-way (job.php catches it per part) left it at 1 and every later run refused to start until cleared by hand. A fatal (time limit) still leaves it (`mailchimp-sync-running-claim.md`).
- Cancelled orders: the orders picked and the customer's `orders_count` / `total_spent` read `pg_mailchimp_order_status_sql()`, `complete` or `exported`. Before, `status != 'incomplete'` sent a cancelled order to MailChimp as a purchase and counted it. One restored later is sent then.
- A product, group or variant MailChimp refuses with 400 (`pg_mailchimp_row_refused()`) is marked synced and passed over; the request has logged and mailed it, and an edit sends it again. Before, the row stayed unmarked, every later run stopped at it and no order was synced again. A 401, 5xx or timeout still stops the run.
- An order line whose product is not in MailChimp posts it with the order. A refusal of that product (400) marks the order `mailchimp_sync_error = 1` and the next one is sent; a later order with the same product is marked without asking again in the run. Before (#23442), the run ended there and every later run at the same order, with an alert each time.
- Unchecked keys (PHP 8 warnings): `mailchimp_request()` reads method and body through `pg_mailchimp_request_method_data()` (every GET warned); an order line whose product is in no group or deleted no longer reads `display_type` of false; SELF_GIFT is read by `pg_mailchimp_self_gift()`; the Connections save's store check reads a 404 with `pg_mailchimp_answer_missing()`, so a timeout no longer warns.
- Tests: `tests/mailchimp_sync_hunt_test.php`.

## What read clean?
- The atomic claim, list paging, key masking and data-center check, the opt-out record and batch, opt_in_status, Limit Sync and Historical Sync (whole numbers on save), prices with `sprintf('%01.2lf')` (rounds, no truncation), the order currency, the 400 already-sent order check, the sync switch (job.php runs it only with `MAILCHIMP` and `ECOMMERCE` on), the settings gate.

## What was left, and why?
- An order synced and cancelled later stays a purchase in MailChimp: telling it needs a stored state of what was sent (schema).
- A deleted product or group, and a product taken out of a select group, stay in MailChimp's store: nothing on delete reaches MailChimp.
- List ID and Store ID go into the request path unencoded; only a manager types them and MailChimp's own ids are plain.
- Order lines are grouped by product, so one product at two prices in an order is sent at one of them.
