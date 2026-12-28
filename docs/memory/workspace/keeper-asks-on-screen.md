---
name: keeper-asks-on-screen
description: "Run now" and "Tell the keeper" on the Site keeper's screen: when they are offered, why the answer says only that it started, one token for one press
---

## How does a person start a duty or give it an order?
- "Run now" in the row and "Tell the keeper" under the list (`site_keeper_asks.php`), only while the keeper is at work and for a duty that can and is not paused; the acts call `ws_keeper_run_for()`. An empty order is refused, as it would run the duty's own text.
- The answer says that it started: the run's record is made a moment later, and a page only drawn anew looked as if nothing had happened.
- One press has one token (`once()` in site_keeper.js): the same order again after a lost connection finds its run, after a success a press is a new order.

Related: docs/memory/workspace/site-keeper-person.md, docs/memory/workspace/keeper-running-screen.md, docs/memory/workspace/keeper-runs-screen.md
