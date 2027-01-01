---
name: assist-stopped-job-closes
description: The proposals of a flow's assistant job whose run was cancelled, or whose flow was deleted, close when their decision time ends, always with Close; who runs the closing
---

## Do the proposals of a stopped job wait without end?
- Architect (2027-01-01): no. The decision time closes them, and always with Close, whatever the box says: somebody stopped the run on purpose, so nothing is applied by itself after that.

Related: docs/memory/workspace/workspace-flows-assist-stop.md
