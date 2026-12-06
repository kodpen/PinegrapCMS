---
name: bug-hunt-areas-visitor-push
description: Bug hunt of visitor push notifications (2026-12-05, #13752): sign-up, renewal, the sender, read limits, the panel screen; four fixes, what read clean, what is left
module: site_push
---

## Which area was it?
- Visitor push notifications: `includes/fn/site_push.php` (sign-up, renew, the read at the door, the sender's pass, tidy-up, waits) and `includes/fn/site_push_panel.php` (the Channels card, Send a notification, Pick a page or record, the sent list). PR #13752. The hunt of 2026-11-17 (`bug-hunt-areas-2.md`) had read the server side before.

## What was fixed?
- Two wakes reading at once both showed the newest message and the older was lost: the read claims its row (`platform/visitor-push-wake.md`).
- A wake before the sender wrote the push service's answer got the fixed notice instead of the news: rows are stamped as on their way (`platform/visitor-push-wake.md`).
- A dropped or stopped subscription's waiting rows of other messages went uncounted, so the sent list's counts did not add up (`platform/visitor-push-wake.md`).
- Pick a page or record offered pages of private folders (`ui/visitor-push-panel.md`).

## What read clean?
- The endpoint's host, port and length check; key lengths; the secret's shape and scope; the door's order (method, origin, switch, rate); the read limit's two buckets; renew keeping id, secret and waits; the 429 hold per service; retries and give-up; the refused-subscription rule; the page cursor; the lock's token release; tidy-up; the watch helpers; the card and list escaping; the send-once form.

## What was left, and why?
- A renew to an endpoint another row already holds still fails with `save` (the known gap in `platform/visitor-push-renew.md`).
- A Stop refused by the write limit (10 an hour per address) still unsubscribes the browser, so the consent log gets no stop until the endpoint answers gone; the limit is the architect's (`platform/visitor-push-read-limit.md`).
- Erasure deletes subscriptions without their queue rows; the pass never sends them and the tidy-up gives them up after a day (counted as failed). Not changed: `includes/fn/privacy.php` is outside the area.
