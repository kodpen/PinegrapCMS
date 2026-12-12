---
name: visitor-push-hunt
description: Bug hunt of visitor notifications (2026-12-12): the "Notify me" block, Send a notification, the sender, the site worker, App mode, consent and erasure; two fixes, what read clean, what is left
module: site_push
---

## Which area was it?
- Visitor (web push) notifications: the Features switch and App mode, the "Notify me" block and `pg_site_push.js`, the door `site_push.php`, the sender (`pg_site_push_queue_run()`), the worker `site_push_sw.php` / `pg_site_push_sw.js`, the screen "Send a notification", the order button, the consent log, export and erasure. No push service was reached: unit tests and crafted payloads only.

## What was fixed?
- A push whose service failed or answered 429 kept the flight stamp (`visitor-push-wake.md`). For a minute a wake brought by another message of the same browser read it as unread, showed it instead of the message that arrived, marked it read so it was never sent again, and left the delivered one waiting. The retry query and `pg_site_push_grounded_query()` (a held row) now clear `sent_at`.
- A browser subscribed on a page marked `tr-TR` or `de-AT` got its back-in-stock and order notices in English: `lang()` has files only for `tr`, `en`, `de`. `pg_site_push_watchers()` now gives each device the language from `pg_site_push_text_language()`: the tag when a file exists, else its base language, else the tag as it was.

## What was read and found clean?
- The door: method, origin, switch and rate order; array or missing fields (action, secret, keys, endpoint, order_id) refused or cast harmlessly; endpoint hosts, port, user part and key lengths; renew; Stop with its counts and consent row; the order action's owner check.
- The message check (title, text, link on the site's own hosts, `//host`, backslash, control characters); the panel's test by endpoint and the send-once script; the pick list's private folders.
- The sender's pages, groups, held services, refusals, drop counts and tidy-up; the worker's click target (other origin, outside the scope), fixed notice, renew and offline page; the block's states; App mode's manifest display and ETag; privacy export columns and the erasure row.

## What is left?
- Writes (subscribe, stop, order, renew) stay 10 an hour per address (`visitor-push-read-limit.md`): many visitors behind one carrier address can be refused a subscribe. Decided with #12740; not changed.
- An erasure deletes the account's subscriptions but leaves their queue rows: a waiting row is counted failed after the day instead of ended. Waits are tidied by the sender (`visitor-push-watch.md`).
- A language with no file at all (`fr`) is still told in English: `lang()` with an explicit language does not use the site's own translations.

Related: docs/memory/platform/visitor-push.md, docs/memory/platform/visitor-push-wake.md, docs/memory/platform/visitor-push-sender.md
