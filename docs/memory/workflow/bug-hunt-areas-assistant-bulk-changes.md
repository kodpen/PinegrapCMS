---
name: bug-hunt-areas-assistant-bulk-changes
description: Bug hunt of assistant bulk changes (assistant-bulk-changes, bug-hunt-areas-15, PR #12739): the five faults fixed, what was read clean, the card's screen check
---

## What was the area?
- `includes/workspace/bulk.php` (one proposal for many records), its doors (`ws_ai_propose_bulk()` in ai.php, the `bulk` branch of `ws_changes_input()` in changes.php), Apply (`ws_change_apply()`, `ws_bulk_start()`), the slices (`ws_bulk_step()`, the `ws_ai_bulk_step` action, `ws_bulk_continue()`), the decision and the card (`ws_changes_map()`, the card code in workspace.js).

## What did it fix?
- A money decrease clamped at 0 made products free; refused now (`workspace/workspace-bulk-update-rules.md`).
- More than 1000 records were cut silently; refused at proposal now.
- The card's sample showed pages, files and events out of a user-role person's reach.
- A text change applied without Pinegrap AI ran every slice for nothing and ended "applied".
- At 1440 px a long record name in the sample took the label column and left the values one letter wide (`.ws-change-fields` in backend.src.css; the column now stops at 40%).

## What read clean?
- Who applies: only the person the change was proposed to (`ws_change_apply_check()`), with their rights record by record; the step action checks `requested_by`; one runner at a time under `GET_LOCK`, status read again under it.
- An app agent at tier 3 may apply a bulk change at once: `action` bulk is not in a kind's actions, so `ws_change_tier()` counts it tier 3, as designed.
- Create rows, delete switch at proposal and start, the decision's counts and the failed status when nothing was written and something failed.

## The screen check
- Sandbox, channel `urun-lansmani`, a pending percent card with a long product name and an applied text card with errors; 1440 and 390 px, light and dark: no page wider than the viewport, no script error; the 390 px layout stacks the sample and was clean before.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/workflow/bug-hunt-areas-15.md
