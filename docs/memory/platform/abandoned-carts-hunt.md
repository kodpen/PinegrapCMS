---
name: abandoned-carts-hunt
description: Bug hunt of abandoned carts and orders (2026-12-02, #12950): the abandoned-order pass and mail, carts on the Orders list, View Order and dashboard; five fixes, what read clean, what is left
---

## Which area was it?
- "Abandoned carts and orders": the abandoned-order pass of `job.php` under its lock `job_order_abandoned` (`platform/job-abandoned-orders-lock.md`), the send-time cancel in `email_campaign_job.php`, the reminder e-mail with its unsubscribe and consent, the cart link `?r=`, and how carts show on the Orders list, View Order and the dashboard. PR #12950.

## What was fixed?
- A cart whose lines were all saved for later got the abandoned-order mail, whose link restored an empty cart: the pass and the send-time cancel read active lines that can still be ordered (`pg_abandoned_order_lines_sql()`).
- The old dashboard's Orders card summed a saved line into a cart's total, one query per cart: it reads `pg_order_list_cart_totals()` like the Orders list.
- The greeting's "N baskets" and the new dashboard's Carts box opened the Orders list's default month, not what they counted (`ui/dashboard-list-links.md`).
- The Orders list showed no customer for a cart with a contact but no billing name; the row was named `#id` (`commerce/orders-list-columns.md`).
- View Order of a cart listed and counted a saved line ("2 items, 3 units").

## What was read and found clean?
- The pass's lock, its week and later-order checks, the opt-in skip of a commercial profile, `pg_order_complete_abandoned_campaigns()` and the order delete's cancel, the restore by reference code and the take-over, the touch on send, the signed unsubscribe link in HTML and plain text.
- On the sandbox at 1440 and 390 px, light and dark: the Orders list on Incomplete, View Order of two carts, the dashboard, the profile, the campaigns list and the rendered mail (the starter's "Sipariş Yardımı"; only its stock picture, an outside address, did not load there).

## What is left?
- A cart's View Order shows the Payment card at 0,00 (nothing charged yet) while the list shows the cart's total: a look question, not changed.
- The pass reads `order_date` (the cart's start), not its last change: a shopper still in checkout on a cart started 6 hours ago can get the mail. `orders.last_modified_timestamp` moves with cart edits (`pg_cart_saved_after_write()`), but the pass does not read it; not changed.
