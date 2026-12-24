---
name: walk-in-queue-page-offline
description: The walk-in queue visitor's page (queue.php, queue_page.js) says when its place may be out of date: two failed reads, the time limit, reading at once on online, late answers
module: walk_in_queue_tickets
---

## When does the page say its place may be out of date?
- After two failed reads in a row: "This page could not be refreshed, so what it shows may be out of date. Trying again." The next good answer takes the line away; the place shown stays as it was. Before (#19482) a failed read was swallowed, and a person could be called while the page showed an old place as current.
- A failed read is a network fault, an answer that is not ok (the firewall's 429 and a cleared number's 404 too), an answer that is not the JSON expected (a venue Wi-Fi's sign-in page), or none within 10 seconds (`LIMIT` in `assets/js/queue_page.js`).
- One failed read says nothing: the next one, 15 seconds later, is usually good.

## When does it read again?
- Every 15 seconds as before, whether the last read failed or not: a site that is down is not asked faster.
- At once on the browser's `online` event and when the page comes back to the front. That read replaces one still under way, which may hang on the lost connection.
- A tick that finds a read under way starts none. After a final state nothing reads.

## Why can a late answer not undo a call?
- Each read has a number and only the newest one's answer is drawn. An older read that answers late ("2 ahead of you") cannot replace "It is your turn", and does not count as failed.

## How is it told to a screen reader?
- `queue.php` prints the line hidden inside its own `role="status"` box, apart from the headline's box. The script shows it once and does not touch it at the next failed reads, so it is read out once.

## Do the other queue screens do the same?
- No: the lobby screen (`queue_lobby.js`) and the desk (`queue_desk.js`) still keep the old board without a word after a failed read; the desk stops reading for good after an answer that is not ok.

## How was it checked?
- `tests/walk_in_queue_page_offline_test.php` runs `queue_page.js` in Node on a stub page.

Related: docs/memory/commerce/walk-in-queue-number-page.md, docs/memory/waf/waf-queue-status-bucket.md
