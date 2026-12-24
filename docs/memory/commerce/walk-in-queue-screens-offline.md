---
name: walk-in-queue-screens-offline
description: The walk-in queue's lobby screen and staff desk while the server cannot be reached: two failed reads, since when the board is, the chime after a gap, a press that got no answer, signed out
module: walk_in_queue_connection
---

## When does a screen say that its board may be out of date?
- The lobby screen (`queue_lobby.php`) and the desk (`queue_desk.php`) follow the visitor's page (`queue.php`, #19559): after two failed reads in a row they show "This page could not be refreshed, so what it shows may be out of date. Trying again." and "Last refreshed" with the time of the board on the screen, the day too when it was not today. The next good read takes it away.
- A failed read: a network fault, an answer that is not ok or not the board, or none within 10 seconds.
- Before (#19625) both kept the old board without a word, and the desk stopped reading for good after one 503.

## Which code does it?
- `assets/js/queue_reads.js` (`PGQueueReads.start()`), loaded before `queue_lobby.js` and `queue_desk.js`; the sentences are printed hidden by `includes/fn/walk_in_queue_connection.php`. `queue_page.js` has its own copy of the rule.

## How does a screen come back by itself?
- It never gives up: at its own beat for three failed reads (lobby 5 s, desk 15 s), then the wait doubles up to 60 seconds. It reads at once on `online` and when the page comes back to the front.
- Only the newest read's answer is drawn; a late older one is dropped.

## Does the lobby chime for a call made during the gap?
- No. The read carries the server's clock (`at`); a call older than three reads (15 s) is drawn without a sound, the next new one chimes. `PGQueueLobby.fresh()`.

## Why is the lobby number's size on a span inside `.pg-figure-value`?
- `pgFitFigures()` (`backend.src.js`) empties the value's own inline size, so the number was drawn small until the first good read.

## When does the desk stop reading?
- Only when the server says so with the header `X-Queue-Desk: ended` on the live part (`pg_waiting_desk_end_reading()`): signed out, or no right to this desk. The screen says it, with a "Sign in" link that leads back to the desk. A 403 alone is tried again, since the firewall sends it too.

## What happens to a press without a connection?
- Every button and "Send to another service" is sent by the script. An answer that is the desk's redirect reloads the screen; anything else, or nothing within 30 seconds, keeps the board and says that no answer came to that button, so it may not have been done.
- Nothing is sent again by itself: the answer can be lost after the work was done. The board is read at once, and a second press while the first waits sends nothing.
- Before, the browser's error page or the bare 503 text took the desk's place.

## Why may the line stay after a good read?
- A board is not drawn over an open drawer or menu, or a focused button; the line goes when the new board is drawn.

## How was it checked?
- `tests/walk_in_queue_screens_offline_test.php` (Node, a stub page); a sandbox in Chromium, offline and 503.

Related: docs/memory/commerce/walk-in-queue-lobby-kiosk.md, docs/memory/commerce/walk-in-queue-desk.md
