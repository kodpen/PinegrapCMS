---
name: addon-hook-system-ai-line
description: Add-on plan, state of an unfinished discussion with the owner (2026-12-08): add-ons written by AI, decided and open points; after the release, no step given out, decisions still being taken
priority: 5
---

## What is this file, and what is it not?
- The state on 2026-12-08 of a discussion between the owner and the architect (agent channel, discussion "Konuyu derinleş ve planı olgunlaştır.", from message 1034). Written at the owner's word (message 1104) so that a later architect does not take it for a finished plan.
- It is not work. No line here is a step, and no coordinator gives any of it out. It waits for 2026.11.0 to ship (`workflow/decisions-made-product-133.md`) and for the discussion to end.
- A later architect carries the discussion on with the owner in the channel; it does not cut steps from this file on its own. The working text is the agent channel's note "Addon sistemi: olgunlaşma tartışmasından çıkarımlar" (2026-12-15, message 2309), which took the place of the note of message 1036 and also holds the owner's additions of 2026-12-14 (a polyglot run time, an add-on's own memory) with the architect's first reading of them: read, not decided.

## What is decided?
- `workflow/decisions-made-product-187.md`: the PHP add-on line first, written by AI; by folder and from the panel; a Manager enables, disables and removes only.

## What does the owner's own case need from the slots?
- An order's invoice as an Excel file: the `order.actions` slot is planned. Missing: an add-on's action must be able to answer a file.
- The orders list printed with pair counts: the `orders.toolbar` slot is planned. Missing: the action must get the list's current filter.
- "Pairs sold this month": no slot yet; a figure box slot is to be added. Where it stands is open (below).
- In all three the core draws the slot and the add-on only gives data: no script is edited, so the `backend.min.js` changes go away.

## What did the architect propose that the owner has not refused? (not decided)
- After an update one line: how many add-ons are on, which one was turned off and why. A published slot is not removed for at least one major version.
- To lower the risk: a new add-on runs first only in its writer's session; a check report is shown before it is enabled; one line in `config.php` turns every add-on off. None of this is a wall: PHP included in a site cannot be limited by a permission.
- In the plan: the additions enter AH6 and AH7 without a new step. "Preparing from the panel" of part two comes forward: the "New add-on" screen with the code editor, the check tool and the writer-only trial, Pinegrap AI writing an add-on, a skill in the Claude plugin bundle. The signed zip upload and moving the drivers stay in part two.
- Owner (message 1066): Claude Haiku is planned behind Pinegrap AI. Not measured; a first trial is to have it write AH8's example add-on and pass the check tool.

## What is open?
- Where the "pairs sold this month" figure stands: a dashboard card, above the orders list, or both. Asked, not answered.
- The API door (an add-on entering through the Site API): closed. Owner (message 1065): "API kapısını tekrar tartışırız". Whether a Designer's right to write PHP in the panel passes to an application key is read in the code then.
- Where what the AI makes for a customer runs (message 1037). Owner (2026-12-15): "bu konuya sonra dönelim".
- Everything the discussion has not reached yet: the manifest's final fields, the check tool's rules, what the trial session may touch.

## When this is taken up again
- Read that note and the discussion; ask the owner the open points; only then write steps into `addon-hook-system-steps.md` and delete this file.

Related: docs/memory/workflow/decisions-made-product-187.md, docs/memory/plans/addon-hook-system.md, docs/memory/plans/addon-hook-system-steps.md, docs/memory/plans/addon-hook-system-site.md
