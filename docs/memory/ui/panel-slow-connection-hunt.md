---
name: panel-slow-connection-hunt
description: Bug hunt of the panel and the Workspace on a slow or broken line (2026-12-22): answers held back, requests dropped, answers lost after the work was done; what was fixed, what read clean
---

## How was it driven?
- A browser on the sandbox with every request to the panel's endpoints held back, dropped before the server, or dropped after it (Playwright's `route()`: `route.fetch()` runs the server, `route.abort()` loses the answer).

Related: docs/memory/ui/panel-unsaved-work-hunt.md, docs/memory/platform/visitor-slow-connection-hunt.md
