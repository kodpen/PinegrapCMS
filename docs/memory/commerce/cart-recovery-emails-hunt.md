---
name: cart-recovery-emails-hunt
description: Bug hunt of the cart recovery e-mails (2026-12-18): the reminder mail's pass, schedule, send and return link; two faults fixed, what read clean, what is left
module: cart_recovery
---

## Which area was it?
- The abandoned-order reminder: `job.php`'s pass, the campaign's schedule in `create_auto_email_campaigns()`, the send-time cancel and touch in `email_campaign_job.php`, Send now, the web version, the return link `?r=` on classic and designer pages, and `includes/fn/cart_recovery*.php`. Earlier hunts: `platform/abandoned-carts-hunt.md`, `cart-recovery-figures-hunt.md`.

## What was fixed?
- A pop-up taken after the reminder mail took the mail's return: `pg_cart_recovery_restored()` marked the order's last touch of any channel. It now marks the last message touch (`pg_cart_recovery_link_channels()`: email, whatsapp, sms); a pop-up is taken in the session that already holds the cart, so a link restore is never its doing.
- A cart restored from the mail on a designer cart or express order page kept the builder's IP address and was missing from the Visitor report's "Order Retrieved": only `retrieve_order()` recorded the visit. Both now call `pg_cart_link_record_visit()` (`cart-link-order-owner.md`).

## What read clean?
- The pass's contact, 6-hour and week bounds, the duplicate check over the week (contact or address, cancelled ones left out), the later-completed-order check (completion rewrites `order_date`), the lock.
- Every completion goes through `pg_order_complete()`, which cancels the ready and paused reminders of the order, contact and billing address; a counter sale completes only the till's own `local` order. The order delete cancels too.
- `start_time` against `NOW()`: `init.php` sets the connection's zone to PHP's offset.
- `^^order_reference_code^^` in the job, Send now and the web version; the starter's link is `{path}cart?r=^^order_reference_code^^`.

## What is left?
- The pass still reads `order_date`, not idle time (`platform/abandoned-carts-hunt.md`).
- The designer restore reads only `?r=`, not the older `?reference_code=` (`order-reference-code-link.md`); the starter content uses `?r=`.
