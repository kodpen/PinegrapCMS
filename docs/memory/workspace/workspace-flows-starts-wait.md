---
name: workspace-flows-starts-wait
description: An event over a flow's 60 starts an hour waits in ws_scheduled_queue and starts in the next hours, in the order the events came; a chain is still stopped; how many wait (#19150)
module: events
---

## What happens to the 61st event of an hour?
- It waits in `ws_scheduled_queue` and starts in a later hour, in the order the events came. Nothing is dropped.

Related: docs/memory/workspace/workspace-flows-anchors.md, docs/memory/workspace/flows-a-year-hunt.md
