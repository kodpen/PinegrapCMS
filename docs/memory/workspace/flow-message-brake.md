---
name: flow-message-brake
description: The brake of twenty messages a minute is for what a person types; what a flow or a scheduled action writes in its owner's name neither meets it nor counts in it (#21087)
---

## Whom does "You are sending messages too quickly" stop?
- A person who writes by hand: twenty messages in the last minute, over all channels (`ws_rate_limited()`, `messages.php`).
- Not a flow or a scheduled action, which writes in its owner's name: its messages are neither refused by the brake nor counted in it.

Related: docs/memory/workspace/workspace-file-groups-limits.md
