---
name: subscription-skipped-month-closes
description: A skipped delivery ends the folder access a subscription gives without days on the day left out, until the next payment; why no job closes it, closed once, what the closed page and file say
module: subscription_folder_access_skip, subscription_folder_access, subscription_skip_ends
---

## What happens to a folder without days when a delivery is skipped?
- Owner (2027-01-01, channel message 14448): it closes in the skipped period. The day left out is the last day of the access, and the next payment opens it again: the rule of the gap of access sold by days (`subscriptions-skip-ends-access.md`). Before (#24190) a customer who skipped after every charge had seven months for four payments.
- A pause without a skip keeps the folder open; a skip that stands through a pause closes it. A cancel: `subscriptions-skip-then-cancel.md`.

## Who closes and opens it?
- No job. The write of the `skipped` event (`event` of `pg_subscription_customer_io()`) puts the day on the folder right (`pg_subscription_folder_access_skip_written()`), so it ends by itself when no job runs. A new writer of `skipped` uses the same `event`.
- A take back takes the day off, but not an end the shop set sooner, nor a right it closed.
- The next paid renewal's order opens it without an end. Paid without an order: `pg_subscription_folder_access_skip_paid()`.

## What counts while the skip stands?
- The subscription's lines give until the day left out (`until`, `pg_subscription_folder_access_running_lines()`), so every later reckoning (a second purchase cancelled, a refund) ends on that day. Something else bought keeps the folder open, and the right ends with that.
- An order restored before the day opens it to that day, after it not at all. A pre-order that opens then: the same.
- The folder of a product the subscription had left is not touched.

## Why does it close only once?
- After the day, neither the end of the subscription nor a charge for another product closes it again: what the shop opened by hand stays open (`pg_subscription_folder_access_end()`, `_changed()`).

## What is said, and where?
- The question before the skip and beside the next charge: `subscriptions-skip-ends-access.md`. The Subscriptions screen names the skip as the reason, also while paused (`pg_subscription_skip_ends_shop_beside()`). API: `access_ends_date`.
- A change of product while the skip stands: "The access that comes with … ends on …, the day of the skipped delivery, and does not open again."
- The closed page and file tell the customer why, since when, and with which payment it opens (`pg_subscription_folder_access_skip_told()`, called from `pg_order_access_ended_told()`), with no link to buy it again. Everybody else reads what they read before.

## What was tried?
- On a sandbox with a moved clock and a stand-in for the charge: four payments over seven months, page and file on the day before, on and after each boundary. (confirmed 1, 2027-01-01)

Tests: `tests/subscription_changed_access_test.php`, `tests/subscription_skip_ends_test.php`.

Related: docs/memory/commerce/subscription-folder-access.md, docs/memory/commerce/subscriptions-skip.md, docs/memory/commerce/bought-access-shown.md
