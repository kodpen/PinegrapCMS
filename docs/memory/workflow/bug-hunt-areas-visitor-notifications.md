---
name: bug-hunt-areas-visitor-notifications
description: Bug hunt of visitor notifications (2026-12-01): the site worker, the Notify me block, the order button, the door and Send a notification; what was fixed, what read clean, the issue left
---

## Which area and files?
- `visitor-notifications` of `bug-hunt-areas-15.md`: `site_push.php`, `site_push_sw.php`, `includes/fn/site_push.php`, `site_push_block.php`, `site_push_order.php`, `site_push_panel.php`, `messages_notifications.php`, `assets/js/pg_site_push.js`, `pg_site_push_sw.js`, `pg_site_push_panel.js`.
- The first hunt (`bug-hunt-areas-2.md`, 2026-11-17) read the server side before VP3, VP6b and VP7 were built; this one read those and the screens.

## What was fixed?
- The site's worker had no pushsubscriptionchange handler: an endpoint the push service renewed never reached the site, the old one answered 410, the row was deleted and the block still said "Notifications are on." Now the worker posts the door's `renew` (`platform/visitor-push-renew.md`).

## What read clean?
- The block's states and Stop, a door refusal unsubscribing the browser, a subscription made with another key replaced, the secret in IndexedDB shared by page and worker.
- The order button: who may follow (receipt session or owner), an unknown secret replaced once, nothing to ship hides the button, moments sent once.
- The worker's click target (another origin or a path outside the scope opens the scope; a tab the worker does not control is not navigated, a new window opens), the fixed notice, App mode's offline page skipping the panel.
- Send a notification at 1,440 and 390 px, light and dark: no overflow, the sent list's table and phone cards, the confirm before news, the one-send guard.

## What was left?
- #12740: the door's read limit (120 an hour per address) shows the fixed notice instead of the news to subscribers sharing one address; the limit is recorded, so a decision.
- Back in stock naming the device on the product page: the known gap in `platform/visitor-push.md`.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/workflow/bug-hunt-areas-15.md, docs/memory/platform/visitor-push-renew.md
