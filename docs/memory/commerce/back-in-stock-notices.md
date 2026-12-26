---
name: back-in-stock-notices
description: Back-in-stock notices (includes/fn/stock_notify.php): who may ask, request rules, the inventory.changed listener, claim then mail, the limits, trim, export, delete hooks
module: stock_notify
---

## Where is it kept?
- `stock_notify` (11.0.14): id, product_id, email_address VARCHAR(100), user_id, phone (SMS: [[back-in-stock-sms]]), created_at, sent_at (0 = waiting). KEY (product_id, sent_at); no unique key (duplicates refused in code). `calendar_event_id > 0`: an event's waiting row ([[event-tickets-waiting-list]]).
- `includes/fn/stock_notify.php` (PR #1659); before the table, `pg_stock_notify_ready()` is false and all answers are empty.

## Which product can be asked for?
- `pg_stock_notify_product_out()`: enabled, `inventory = 1`, `inventory_quantity <= 0`, no `backorder` (the catalog widgets' `__out_of_stock`); back-orderable is `in_stock`.
- Back (`pg_stock_notify_product_back()`): enabled and stock > 0, or untracked; a back order is no stock.

## What does a request answer?
- `pg_stock_notify_request()` → `pg_stock_notify_request_status()`, in order: `unavailable` (no table), `email` (`pg_stock_notify_email()`: trimmed, one line, ≤ 100, `validate_email_address()`), `product` (none or switched off), `in_stock`, `already` (address or account waits), `limit` (`PG_STOCK_NOTIFY_PENDING_LIMIT` = 50 waiting per address), `added`.
- Signed in, no address typed: `USER_EMAIL_ADDRESS`. `pg_stock_notify_status_ok()`: `added`, `already`; `pg_stock_notify_status_message()`: the sentence.

## What does the endpoint do?
- `stock_notify.php`, POST `product_id`, `email_address`, `token`, `send_to`. Checks: body size, method, token (`hash_equals`), id, rate (`pg_stock_notify_throttled()`: 10 / 10 min per `waf_ip_subject()`, logged `rate-stock-notify`), then the write.
- XHR gets JSON `{status, ok, message}`; a form goes back to `send_to` (`pg_safe_redirect_path()`), the sentence in the `catalog_detail` liveform, which the product page's Messages node shows.
- No stored page goes old (`pg_page_cache_request_dirties()`).

## When does the notice go out?
- `pg_stock_notify_heard()` hears every `inventory.changed`: from `pg_announce()` (checkout, local sale, product screens, barcode, bulk edit, file manager, Workspace, ERP documents) and from the stock API right after its own quiet `pg_announce()`. Imports and ERP stock counts announce nothing, so mail nobody (plan decision (c)).
- `pg_stock_notify_heard_product()` (pure) takes an `inventory.changed` whose `out_of_stock` is false. Nobody waiting: one indexed read. A failed query (`pg_error_throws(true)`, try/catch) is logged and never breaks the writer.
- How many (`pg_stock_notify_send_plan()`, [[back-in-stock-leftover-pass]]): a sale only queues; the general job sends what is left, 500 rows a run.
- Without the general job: one stock change sends at most 10 in the request; sales send none; the rest wait for the next stock change that is not a sale.
- `pg_stock_notify_send()` reads the product again; `pg_stock_notify_send_rows()` then per waiting row: claim (`UPDATE … sent_at … WHERE … AND (sent_at = 0)`, one affected row) and only then `email()`. Two senders at once mail once; one address on two rows, one mail; an invalid address is claimed, dropped.
- `pg_stock_notify_mail()`: the name (`short_description`, else SKU) escaped, a link from `pg_stock_notify_url()` when both exist. Source language: [[back-in-stock-mail-language]].

## What removes rows?
- Daily (`pg_stock_notify_trim_daily()`, `job.php`, `data/temp/stock_notify_trimmed.txt`): sent rows after 30 days, waiting rows after a year, batches of 1000.
- `pg_stock_notify_forget_user()` (`delete_users.php`, `edit_user.php`) and `pg_stock_notify_forget_product()` (`pg_pb_delete_product()`): an id MySQL 5.7 hands out again never inherits requests.

## Where else is it?
- Data export: section `stock_notify`, by account or address ([[personal-data-export]]). The item view's field: [[catalog-stock-notify-form]]. Taking a request back: [[back-in-stock-withdraw]].
