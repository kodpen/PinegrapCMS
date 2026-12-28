---
name: site-keeper-silent
description: The Site keeper while its assistant does not answer (site_keeper_silent.php): no failure of the duty, one mail after a day, how an outage is told from an answer with an error
---

## Does an outage of the assistant pause a duty?
- No. A failed run counts for nothing when the service did not answer (`ws_keeper_silent_run()` in `ws_keeper_run_ended()`): the count of failures stays as it was, no "The duty could not finish" is mailed, and the duty starts at its next wake. Symptom before: each hourly run ended after 30 minutes as failed, and three hours of outage paused the duty until a person pressed "Go on" (#22742).

## How is an outage told from a failure?
- The run ended failed, and either its kind is `provider` (tries used up without an answer), or the service is still held back after a failed call: `ws_ai_hold_until` for Pinegrap AI, `door_failures` for a connected assistant. A call that is answered ends the hold.
- An answer with 4xx (a wrong key, a model that is gone; not 408) is an answer: it counts as a failure as before, since only a person can mend it.
- An application agent keeps its own rule: its time counts (`site-keeper-outside-agent.md`).

## When is it told?
- Once an outage, at the first unanswered run a day or more after the first one began (code `assistant_silent`, sent by the site alone). A mail that could not go out is tried at the next run. The mark is the row `ws_site_keeper_silent` (keeper, since, told); a run that was answered clears it.
- The watch that needs no assistant (the site's own alerts) goes on.

## What is not made up for?
- A duty with one wake a day whose hour fell into the outage waits for the next day; no run is made again in between.

Tests: `tests/site_keeper_silent_test.php`.
Related: docs/memory/workspace/site-keeper-allowance.md, docs/memory/workspace/site-keeper-tell.md
