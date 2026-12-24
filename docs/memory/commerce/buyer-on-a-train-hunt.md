---
name: buyer-on-a-train-hunt
description: Bug hunt of a buyer whose connection comes and goes: a site form sent while the line is away, a session that ended while the address was typed, a lost answer, a tab brought back after a night
module: order_sent_again
---

## What happens to the typed words when a site form is sent without a connection?
- Site pages are sent `no-store`: after the browser's own error page, Back asks the server for the page again, so what was typed cannot be counted on to come back. The form must therefore not leave the page while the line is away.

## How is it driven?
- A browser on the sandbox (`tools/setup_sandbox.sh`) with Playwright: `context.setOffline(true)`, and `page.route()` with `route.fetch()` followed by `route.abort()` for a request that arrived while its answer was lost.

Related: docs/memory/platform/visitor-slow-connection-hunt.md, docs/memory/core/pressed-twice-hunt.md, docs/memory/ui/one-person-two-tabs-hunt.md
