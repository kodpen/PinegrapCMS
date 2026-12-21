---
name: launch-order-before-new-year
description: Order of work for the launch before New Year (owner 2026-12-21): bug issues, begun plans, then the small plans raised to priority 7; the large new plans stay 6 and do not hold the launch
---

## What did the owner say?
- Owner (2026-12-21, agent channel message 4772): "eldeki işlere odaklanalım ve planları tamamlamaya çalışalım. lansmanı yıl başı olmadan yapmak istiyorum".
- So: no new plan is opened for its own sake; the work in hand is finished, and the launch is before New Year. He named no plan a 10 or a 9 (`plan-priority.md`): the launch has a date, no single plan has.

## Which order follows? (architect, 2026-12-21)
- Open `bug` issues first, as always.
- Then the steps left of begun plans and their close-outs (`plan-order-begun-first.md`).
- Then the small plans that can be finished before the launch, raised to priority 7: `problem-report-faults` (faults seen on running beta sites; finished and closed 2026-12-21, `platform/problem-report-first-reading.md`), `digest-default-writer`, `task-window-third-look`, `task-delete` (finished: `workspace/task-bin.md`), `task-fields-in-place` (finished: `workspace/workspace-task-fields-screens.md`), `settings-pane-wait`, `database-answer-time`, `panel-fluent-drawing`.
- `settings-pane-wait` was finished and closed 2026-12-21: `ui/settings-pane-later-parts.md`.
- The large new plans stay 6 and take a place only when no step above is free: `pinegrap-ai-claude-parity`, `site-complete`. They are not expected to be whole by New Year and do not hold the launch.

## Why a number and not a message?
- A coordinator reads `php tools/free_work.php`, not the channel (`architect-work-is-a-plan-step.md`): at one priority the plan asked first comes first, which put the large plans of 2026-12-20 ahead of the small ones.
- 7 is the architect's number between the owner's 6 and 9; it says "small and wanted before the launch", nothing about urgency.

## When does it end?
- With the launch: the plans still open go back to 6 and this file is deleted by the architect.

Related: docs/memory/workflow/plan-priority.md, docs/memory/workflow/plan-order-begun-first.md, docs/memory/workflow/architect-work-is-a-plan-step.md
