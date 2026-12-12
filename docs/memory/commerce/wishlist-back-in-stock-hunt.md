---
name: wishlist-back-in-stock-hunt
description: Bug hunt of the favourite heart, the customer's favourites and back-in-stock notices on 2026-12-11: the number freed when a row is put back, what read clean, the leftover notices left as issue #15090
module: stock_notify
---

## What was hunted?
- Back-in-stock notices: `includes/fn/stock_notify.php`, `stock_notify.php`, the listener's announcers (`pg_announce_listeners()`, the stock API's own call), the item view's form and its variant switch (`pg_civ_variants.js`), the event waiting list's request and withdraw (`reserve_calendar_event.php`).
- The heart (`pg_wishlist.js`, `pg_wishlist_inject()`, the binding passes), `wishlist.php`, the Favourites widget, the API's `GET /customers/{id}/wishlist`. The favourites core was hunted the same day ([[wishlist-hunt]]); it was read again, not opened on a sandbox.
- Code read and unit tests run (`stock_notify`, `wishlist`, `event_waiting`); no sandbox run.

## What was fixed?
- `pg_stock_notify_send()`: a row put back after its mail failed in the request (no mail job) kept its mobile number counted as told in that pass. A later row with the same number but another address was claimed and closed with no message. The number is now freed with the address (`unset($mailed[$phone])`). Test: `test_stock_notify_unsent_mail_waits_again`.

## What read clean?
- Request order and limits (`pg_stock_notify_request_status()`), number and provider, the "already" read by address or account, the endpoint's checks (size, method, token, id, rate), the JSON and form answers, and `send_to`.
- Listener: a sale (`checkout`, `local_sale`) only queues ([[back-in-stock-leftover-pass]]). A cancelled order's put-back announces as `cancel` (a marketplace's own cancel as `marketplace`), so it is heard. Every announcer sends `out_of_stock`. A failure is caught and the writer is never broken.
- Sending: claim then mail, one notice per address or number, SMS only while `pg_sms_job_alive()`, WhatsApp next to the mail or text, device notification next to them, retry only for a failure that is not for good.
- Withdraw (which rows, the same answer either way, the stop form once per page), trim, forget (account, product, event), privacy export, product insights count.
- Item view: `can_notify` agrees with `pg_panel_get_product()`'s `out_of_stock` (backorder counted), and the variant script moves the request form's `product_id`. A product page carries the form token, so the page cache never keeps it.
- Heart: state and token come from the no-store GET, the variant event, the back/forward cache re-read, the group card strip. The API list pages by row id; `sku` is the product id, as in every API answer.

## What was left?
- Issue #15090: rows past the first batch (10 sent in the request, 500 queued), or put back after a failed mail, wait for the product's next stock change that is not a sale. After a restock that is often never. Which path sends them needs a decision.

Related: docs/memory/commerce/back-in-stock-notices.md, docs/memory/commerce/back-in-stock-send-retry-shared-dates.md, docs/memory/commerce/wishlist-heart.md
