---
name: read-receipt-late-joiner
description: Read receipts in the Workspace: somebody who joined a channel after the request was asked is reminded only of requests of the last 14 days (WS_ACK_LATE_DAYS), by the daily reminder and by Ask again
---

## Which old requests is somebody who joins a channel later reminded of?
- Architect (2026-12-24): only of requests asked in the last 14 days, counted from the moment the request was asked. An older one stays readable and can be answered on its message; neither the scheduled reminder nor Ask again tells them of it.
- Why: the reminder of late joiners looks at every open request of the channel, so a new colleague in a channel with thirty old requests got thirty lines, twenty a run, about matters long over.

## Where is the figure?
- `WS_ACK_LATE_DAYS` in `includes/workspace/acks.php`, the only place. The twenty requests a run of `ws_acks_run()` are a separate limit and stay.

Related: docs/memory/workspace/read-receipt-ask-again.md
