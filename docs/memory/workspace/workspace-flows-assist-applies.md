---
name: workspace-flows-assist-applies
description: Level "Applies" of the assistant box: a job's change written at once (applied_by_kind assist), tier 3 in box and site, Undo on the card, Undo this run
---

## When does a job write a change itself?
- When `ws_assist_gate()` answers `apply` for the stored change (its area at "Applies", nothing lower in the gate's lines). It is decided when the request's answer is stored: `ws_assist_answered()` logs `proposed`, then `ws_assist_apply_at_once()` runs `ws_change_apply($actor, $id, 'assist')`, the approval route with every check, in the name of the person the flow runs for.
- Not inside the `propose_change` tool call: the tool merges a record's fields into one change over several calls, and the change row exists only once `ws_assist_deliver()` stores it.
- The journal is the `ws_ai_changes` row: `applied_by_kind = 'assist'` (step 11.0.315), the decision posted under the work card says it was applied at once and may be undone on the card for 7 days.
- A refusal of `ws_change_apply_check()` or a failed write logs `not_applied` with the reason ("Not applied at once, left as a proposal"); a refused change stays pending on the card.
- `ws_assist_applying()` is on while the job applies: `ws_assist_job_changed()` then logs `decided` but does not settle; the answer settles the job once.
- A change of the Site keeper's job passes a guard of its own first, and again right before the write: `site-keeper-alone.md`.

## What does tier 3 do?
- Gate line six (`ws_assist_gate_answer()`, facts `tier`, `tier3_box`, `tier3_site`): a tier 3 change is `read` unless the box's `tier3` is on, `propose` unless the site's `tier3` is on too, else what the lines before gave.
- The tier is `ws_assist_change_tier()`: a deletion or invoice, a kind of `ws_change_tier3_types()`, a money field, a field of `ws_change_tier3_fields()` (an order's status or cancellation reason, a stock count), the map `ws_change_tier()` reads too, so the two cannot drift (#16794: a job set a stock count at once with the switch off). Unlike `ws_change_tier()` an unknown or create-only field is not raised, so a new note or event is still proposed and applied.
- With the box's `tier3` on, `ws_assist_proposable()` adds `delete` for each kind of a proposing area whose catalogue has it; `ws_assist_area_of($type, 'delete')` is the kind's area.
- Putting a product on sale and switching an offer are proposed whatever the switches say: `sale-flags-ask-a-person.md`.

## How is it undone?
- One function for an agent's change and a job's: `ws_agent_change_undo()` (`agent-risk-tiers.md`), open for `ws_agent_undo_kinds()` = app, assist. A job's undo also logs `undone` {change, by} ("The change was undone").
- The card: an applied change of the job reads "Applied" with "Undo" where `ws_changes_map()` gives `can_undo`; an undone one "Undone" with "Undone by X · time".
- "Undo this run" (`ws_assist_undo_run()`, panel action `ws_assist_undo_run`): every change the job applied that is still open, newest first, a record's creation last (`workspace-undo-made-record.md`), each through `ws_agent_change_undo()`; the answer says how many were undone and how many could not be, each reason once (`ws_assist_undo_run_text()`). Asked first.
- `ws_assist_counts()` keeps an undone change apart (`undone`): neither applied nor rejected in the pill and the figures.
- Offered on the card while `ws_assist_undo_run_count()` > 0, on the job record while `ws_assist_undo_run_offered()` > 0 (record key `undo_run`), with "within 7 days". The run view reads the run again after it.

## Where is it on the Permissions tab?
- "Applies" is the fourth level of every row; the preset "Full access" reaches it, no more than the site's `ceiling`.
- Under the rows the switch "Changes that cannot be undone" · "deletion, money, stock, who may open something, where mail goes" with the rose pill "tier 3" (`drawTier3()`), key `tier3` in the box, default off.

Related: docs/memory/workspace/workspace-flows-assist-areas.md, docs/memory/workspace/workspace-flows-assist-card.md, docs/memory/workspace/agent-risk-tiers.md
