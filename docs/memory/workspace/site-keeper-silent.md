---
name: site-keeper-silent
description: The Site keeper while its assistant does not answer (site_keeper_silent.php): no failure of the duty, one mail after a day, how an outage is told from an answer with an error
---

## Does an outage of the assistant pause a duty?
- No. A failed run counts for nothing when the service did not answer (`ws_keeper_silent_run()` in `ws_keeper_run_ended()`): the count of failures stays as it was, no "The duty could not finish" is mailed, and the duty starts again the same day or at its next wake. Symptom before: each hourly run ended after 30 minutes as failed, and three hours of outage paused the duty until a person pressed "Go on" (#22742).

## How is an outage told from a failure?
- The run ended failed, and either its kind is `provider` (tries used up without an answer), or the service is still held back after a failed call: `ws_ai_hold_until` for Pinegrap AI, `door_failures` for a connected assistant. A call that is answered ends the hold. A run cut by its time ends "left unfinished" and not failed; it was not answered when it cost no token.
- A server that ends the process inside each call (the host's time limit) is an outage too, named apart: a call is counted before it is made and a failed one leaves a hold, so one that was counted and left none never came back (`ws_keeper_server_cut()`, `failed_by` `server`).
- That is said: the run, the summary and the one mail (code `server_cut`) say that the host's time limit for PHP is the thing to raise. The last call decides: a hold older than it (`sent_at`) is an earlier call's. Sandbox, the process killed in every call (confirmed 1, 2026-12-28).
- An answer with 4xx (a wrong key, a model that is gone; not 408) is an answer: it counts as a failure as before, since only a person can mend it.
- An application agent keeps its own rule: its time counts (`site-keeper-outside-agent.md`).

## When is it told?
- Once an outage, at the first unanswered run a day or more after the first one began (code `assistant_silent`, sent by the site alone). A mail that could not go out is tried at the next run. The mark is the row `ws_site_keeper_silent` (keeper, since, told); a run that was answered clears it.
- The watch that needs no assistant (the site's own alerts) goes on.

## Is a missed day made up for?
- Architect (2026-12-28): one more try an hour later the same day, three at most, by the flows' own retry (`ws_keeper_silent_again()` from `ws_assist_step_settle()`). None where the duty's next wake comes within the hour, the day ends, or the run had changed or proposed something. The box holds no retry setting, so a failure of the duty itself is not tried again.
- A day no try answered stands in the run list and in the daily summary as "The assistant did not answer", apart from "The duty could not finish". Each try is a run of its own in the figures.

Tests: `tests/site_keeper_silent_test.php`.
Related: docs/memory/workspace/site-keeper-allowance.md, docs/memory/workspace/site-keeper-tell.md
