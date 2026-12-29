---
name: device-notifications
description: How a wake-up becomes a banner on a person's device: the push queue with several devices, what push_pending names, which banners sw.js draws, a tap, a renewed subscription, a shared computer
---

## What does a push carry?
- Nothing: it says "look". The panel's worker (`pinegrap/sw.js`) asks `push_pending` (`includes/panel/notifications.php`) what waits and draws at most three banners. Signed out it draws a fixed sentence.

## What does push_pending name?
- Up to 20 unread bell rows (`PG_PUSH_PENDING_MAX`) and up to three unread chats, the newest first (`pg_panel_push_newest_first()`), so what woke the device is among the first three.
- Left out: Workspace rows inside quiet hours (`workspace/quiet-hours-push-pending.md`), and a kind whose device notice is off in Site Settings (`pg_panel_push_switched_off()`: operations alerts, overdue receivables), and a WhatsApp message marked for the bell alone (`workspace/customer-message-wakes-device.md`). The bell keeps them.

## Which of them are drawn?
- Only the ones this device has not been named before. The worker keeps their tag and time in the cache `pg-banners` (200 at most); everything named counts as seen, so the rest of a burst stays in the bell. A line sent again has a later time and is drawn again.
- With nothing new the newest is drawn: a browser punishes a push that shows nothing.

## What does a tap do?
- It opens the row's page and marks the bell row read (`edit_notifications`, `mark_read`), so no other device goes on counting it. A chat is read by its own screen.

## What happens with two devices when one cannot be reached?
- The queue row stays, up to six tries over about 8.5 hours: waits of 1, 5 and 30 min, 2 and 6 h. The claim counts the try, and the ladder reads the raised count (`platform/queue-attempt-counted-in-claim.md`). A device that took a push since the row was written is passed over (`pg_push_device_woken()`, by `push_subscriptions.last_ok_timestamp`); one gone for good (404, 410) is not waited for (`pg_push_unreached()`).
- The same event queued again starts the row over, for every device.

## Can two runs of the queue send the same row?
- No. The general job, every open Workspace screen and the request that queued a row all work it; a run moves its rows on by `PG_PUSH_CLAIM` (120 s) before it sends, and one that moves none leaves the person.

## What when the browser renews its subscription?
- `pushsubscriptionchange` in `sw.js` takes the new subscription, or makes one with the old key, and sends `push_subscribe` with the session's form token, which it asks for first (`session_token`). Signed out it sends nothing; the bell's switch then reads off.

## Whose is a browser two people sign in to?
- One endpoint, held by whoever turned the notifications on last. The bell's switch reads on only for them (`pg_push_subscription_exists()`, which always takes the person).
- `GET /push/config` of the API answers `known` by the same rule: for the caller's own address only. On a false the client subscribes and the row moves to it.

Tests: `tests/push_pending_order_test.php`, `push_two_devices_test.php`, `push_shared_browser_test.php`, `panel_worker_test.php` (the worker under Node).

Related: docs/memory/ui/one-notice-five-ways-hunt.md, docs/memory/workspace/workspace-push-delay.md, docs/memory/core/push-disabled-account.md

## What happens to shown banners when the person leaves?
- "Logout" takes down the notifications the panel showed on this device, and so does the first panel page of another person: `pg_notifications_put_away()` (`backend.src.js`) says `person-left` to the worker, which closes them (`sw.js`, #22872). The bell keeps its rows.
