---
name: channel-clear-closes-open
description: Clear the conversation closes what the cleared messages had started, as deleting each message does: open approval requests are withdrawn and their people told, a flow box waiting on one goes on
---

## What does clearing a conversation close?
- Architect (2026-12-24): clearing closes what it covers, by the same path as deleting each message. An open approval request is withdrawn (`ws_approval_settle()`), its people are told once a request, and a flow's approval box waiting for it goes on by its withdrawn path. Before, the request stayed open in the records, the box waited for ever and the asker heard nothing.
