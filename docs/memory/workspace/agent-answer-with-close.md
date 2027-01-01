---
name: agent-answer-with-close
description: An agent's answer and the close of its request are written together: what a process ended in the middle leaves, what sending again gets, how the wake is finished (#24292)
---

## What happens when the server ends the process in the middle of an agent's answer?
- The close and the message happen together or not at all: an answer that was not written leaves the request open, and the agent can send it again.
