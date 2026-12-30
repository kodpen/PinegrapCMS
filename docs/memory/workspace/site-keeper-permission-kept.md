---
name: site-keeper-permission-kept
description: How the Site keeper's permission is stored (site_keeper_permission.php): the proposal and its mark, Allow, taking away, a second administrator, the history, the trial week
---

## Where is it?
- One JSON in `ws_site_keepers.permission`: `v`, `rev` (counts the writes), `allowed` (a plan of `site-keeper-plan.md`), `proposed`, `given`, `trial_until`, `alone` (`keeper-older-permission.md`), `history`. `ws_keeper_permission()` is its one reader and `ws_keeper_permission_write()` its one writer; no step parses the column itself.

## How does a plan become allowed?
- On one way: `ws_keeper_propose()` keeps the plan with a mark, `ws_keeper_allow()` takes that mark. The plan never comes back from the browser. A test holds that no other function writes `allowed`.
- The mark is good for a day and only while the keeper, its assistant, its share and what is allowed are as they were; a newer proposal takes the place of the one before. A mark is used once.
- Switches a person turns off on the way only take (`ws_keeper_plan_narrow()`).
- Allow writes the plan, the assistant, `allowed_by`, `allowed_at` and the report's `to` and `channel_id` in one UPDATE; the report's other keys are another writer's and stay.

## What if two people press at once?
- The UPDATE asks for the revision, state, assistant, share and report it was read with, so the second is told to look again. A right that was taken away in between does not come back.

## What may a second administrator do?
- Architect (2026-12-27): what stood stays, whoever allowed it; what is new is held against the rights of who allows it. Changed words steer every right of a duty, so they are taken only from a person who could allow the whole duty; else the duty stays as it stood and its card says why. `ws_keeper_plan_cut_new()` is the one place of this rule.
- `given` keeps who allowed which part (duty key, code, what it is about).

## What does only a person turn on?
- Architect (2026-12-27): "May change the site after reading from outside" (`outside_texts` of a duty, what it does: `job-outside-words-switch.md`) is off unless a person turned it on. A plan that carries it has it cut away with a note on the card (`ws_keeper_plan_over()`, and the reading of the assistant's answer).
- The Permission step draws `ws_keeper_person_switch()` beside the changes that cannot be undone, in the warning tint; null where the duty applies nothing. The duties turned on go into `ws_keeper_allow()` as `$on`; for a duty that is allowed already its plan is proposed again first.
- It stands for the words it was turned on for: changed words turn it off. It is given only by a person who holds every "Applies" of the duty, and goes with the last one.

## What needs no permission?
- `ws_keeper_narrow()`: a lower level, a kind, a source, a wake, a duty or an address less, at once and also where the keeper is no longer offered. Without its last duty the keeper has nothing allowed and is not ended.

## What does the history hold?
- Who, when, what came and what went, as codes, the newest 200. No name of a record.

## What is the trial week here?
- `trial_until`: the first permission sets it to seven days on unless the person says no; a later one leaves it, `ws_keeper_trial_end()` ends it.

Tests: `tests/site_keeper_permission_test.php`.

Related: docs/memory/workspace/site-keeper-plan-stands.md, docs/memory/workspace/site-keeper-plan.md, docs/memory/workspace/site-keeper-row.md, docs/memory/workspace/site-keeper-actor.md
