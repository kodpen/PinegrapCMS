---
name: keeper-asks-on-screen
description: "Run now" and "Tell the keeper" on the Site keeper's screen: when they are offered, why the answer says only that it started, one token for one press
---

## How does a person start a duty or give it an order?
- "Run now" in the row and "Tell the keeper" under the list (`site_keeper_asks.php`), only while the keeper is at work and for a duty that can, is not paused and has a live flow; the acts call `ws_keeper_run_for()`. An empty order is refused, as it would run the duty's own text.
- The answer says that it started: the run's record is made a moment later, and a page only drawn anew looked as if nothing had happened.
- One press has one token (`once()` in site_keeper.js), sent as `start_token`: `pgTokenFetch()` writes the CSRF token over `token`, so a mark under that name never arrives and a lost answer pressed again made a second run: the same order again after a lost connection finds its run, after a success a press is a new order.

## What does a press answer where another one is in its way?
- Of presses at the same moment one starts; `ws_scheduled_execute()` answers '' to the others and writes no line, so `ws_keeper_run_for()` says "at work already" and does not read the last line, which is another start's.

## Where does the answer of an act on a run stand?
- In that run, under its buttons (`data-ws-keeper-run-says`): the page's own line can be two screens above. Refused, the focus stays on the button.

## Why does saving the minutes of the urgent mail keep who is away?
- With one address left the day is not drawn, so it is not sent; `ws_keeper_seen_save()` takes `null` as "leave it". An empty day still means that nobody is away.

Related: docs/memory/workspace/site-keeper-person.md, docs/memory/workspace/keeper-running-screen.md, docs/memory/workspace/keeper-runs-screen.md
