---
name: agent-sets-own-door
description: POST /workspace/agent-door: an application agent sets its own door (poll or push) with its own key, after an answered trial knock
---

## How does an agent set its own door?
- With `POST /workspace/agent-door` and its own key: a push door is saved only after a trial knock is answered. One function answers whether the application may do it.
