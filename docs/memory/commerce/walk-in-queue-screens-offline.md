---
name: walk-in-queue-screens-offline
description: The walk-in queue's lobby screen and staff desk while the server cannot be reached: two failed reads, since when the board is, the chime after a gap, a press that got no answer, signed out
---

## When does a screen say that its board may be out of date?
- The lobby screen (`queue_lobby.php`) and the desk (`queue_desk.php`) follow the visitor's page (`walk-in-queue-page-offline.md`): after two failed reads in a row the same sentence shows, with the time of the last good read; the next good read takes it away.
- Before, both kept the old board without a word, and the desk stopped reading for good after one answer that was not ok.

Related: docs/memory/commerce/walk-in-queue-lobby-kiosk.md, docs/memory/commerce/walk-in-queue-desk.md
