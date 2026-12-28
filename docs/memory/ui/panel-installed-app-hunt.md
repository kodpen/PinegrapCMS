---
name: panel-installed-app-hunt
description: Bug hunt of the panel installed as an app on a phone, and on a bad line (2026-12-28, #22872): start, sign out, another person, the offline notice, the till, the chat; what was fixed, read clean, left
---

## How was it walked?
- Chromium at 390 x 844 with `isMobile`, and at 1440, on a sandbox: `context.setOffline(true)` for the lost line, `route.fetch()` and then `route.abort()` for an answer lost after the server did the work.
- Wait for `navigator.serviceWorker.ready` first: the worker of the first visit answers only from the next page on.
- A second account: sign out and in in another tab, and go on in the page left open.

## What was fixed?
- The offline notice stayed until somebody pressed Retry; it loads the page asked for by itself: `panel-offline-and-install.md`.
- A page's requests go out only as the person it was drawn for: `workspace/workspace-stale-token-renewal.md`.
- The till said "The cart was reloaded" over a dead line, and a product scanned again was sold twice: `commerce/counter-sale-lost-line.md`.
- The panel's chat said nothing of a reply or a file without an answer, and the reply sent again reached the customer twice: `chat-window-send-and-unread.md`.
- A button of a form nobody typed in (Save, Mark as shipped) opened the browser's error page without a connection. The form keeper asks first then, as for typed work: `asksFirst()` in `pg_form_keeper.js`.
- Signing out left the panel's notifications on the device: `device-notifications.md`.

## What read clean?
- Install, start while signed out (the sign-in screen, then the dashboard), the notice in the panel's language, no panel page in a cache.
- A Workspace message with two files: refused without a line, words and files stay, sent once when the line is back.

## What is left?
- The manifest asks for `portrait-primary`: an installed panel does not turn on an Android tablet.
- Not walked again, as earlier hunts did: tasks and notes on a slow line (`panel-slow-connection-hunt.md`), a page left open overnight (`panel-open-overnight-hunt.md`), an update while the panel is open (`platform/updated-while-open-hunt.md`).
- Not tried: two sites on one phone, a real phone, Safari, a push on a real device, a call over a weak line.

Tests: `panel_offline_notice_test.php`, `panel_page_of_another_test.php`, `add_order_lost_line_test.php`, `chat_reply_lost_answer_test.php`, `form_keeper_test.php`, `panel_sign_out_notifications_test.php`.
