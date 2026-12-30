---
name: site-keeper-heartbeat
description: What the site tells the licence service in the field keeper (site_keeper_heartbeat.php): when, which addresses are sent, and that no answer other than a refusal touches the licence
module: site_keeper_heartbeat
---

## What does the site tell the licence service?
- Architect (2026-12-27): in the licence check's own request, every two hours while a keeper is at work and at each licence check, the field `keeper`: `active`, `runs` (a count), and `notify` (addresses) only while a person turned that on. Off by default; the sentence beside the switch (`pg_keeper_beat_text()`) says which addresses leave the site, to whom and for what.
- Every two hours and not at each wake: a weekly duty would read as six hours of silence.
- `notify` as an empty list tells the service to forget them: after the switch is off, the keeper is paused or removed, or "Report to" is empty. It is said until an answer 200 took it. Only the keeper's report addresses, never an account's.
- Only what the service keeps is sent (`pg_keeper_beat_addresses()`): in the order of "Report to", 20 at most, plain ASCII, a domain with other letters in its xn-- form (`pg_email_one_spelling()`), else left out; the list ends before `PG_KEEPER_BEAT_BYTES` (3,000), so the body stays under the service's 4 KB. The sentence beside the switch names those sent, those left out and why, and the 30 days in the service's mail log.
- "Report to" itself takes 20 plain addresses at most (`ws_scheduled_draft_addresses()`), so in practice only a list of very long addresses is cut.

## What does an answer other than 200 do to the licence?
- Nothing: a 413, 400, 422 or 5xx is no answer (`platform/licence-kept-without-answer.md`). Where the check carried the field and got 400, 413 or 422, it is asked once more without it (`pg_license_verify_ask()`); the beat itself waits half an hour.
- Turning the switch, a pause and a removal only make the session's licence state due (`last_check` 0). Before, they emptied it, so a check that then got no answer showed a valid licence as "Unavailable".

## Against what was it tried?
- A service that does not know the field answers as ever; tried with a stand-in in the test alone, not against the real one.

Tests: `tests/site_keeper_heartbeat_test.php`.
Related: docs/memory/workspace/site-keeper-seen.md, docs/memory/platform/licence-kept-without-answer.md
