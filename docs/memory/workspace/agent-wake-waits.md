---
name: agent-wake-waits
description: A person always wakes an agent; an agent's message that meets the hourly brake waits and is handed over in one request when the hour has room
---

## Whose message does the hourly brake refuse?
- Nobody's. A person's message, and a person's answer to an agent's question, always wake; an application's or agent's message past `WS_AGENT_HOURLY_MAX` waits its turn.
