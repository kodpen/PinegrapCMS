---
name: dashboard-v2-ai-card-box
description: The dashboard Assistant card's one writing box, "Ask" or "Give a job": whom its picker lists, which channel a job goes to, what is said when it is sent or refused
---

## What is the box?
- One form on the Assistant card: the field, and under it the switch "Ask" / "Give a job", the assistant picker and Send.
- "Ask" writes into the person's own talk (`dashboard-v2-ai-card-ask.md`); "Give a job" writes a message into a channel through the Workspace's own `ws_send`. The card writes nothing itself and approves nothing.

Related: docs/memory/ui/dashboard-v2-ai-card.md, docs/memory/ui/dashboard-v2-ai-card-ask.md, docs/memory/ui/dashboard-v2-ai-card-states.md
