---
name: assist-job-answer-cut
description: An outside assistant's answer to a flow's job is written in one transaction and finished by steps that may run again; what a cut process leaves and who finishes it (#24306)
---

## What happens when the process that carries an assistant's answer to a flow's job ends half way?
- The answer and the close of its request are one transaction; what follows is a finish that can be run again.

Related: docs/memory/workspace/agent-answer-with-close.md, docs/memory/workspace/workspace-flows-assist-claude-end.md
