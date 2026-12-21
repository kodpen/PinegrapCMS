---
name: architect-work-is-a-plan-step
description: Work the architect hands on is a plan step the free-work list shows or a bug issue, never only a coordinator named in the agent channel; how a step line is written and checked
---

## How does the architect hand work on?
- Owner (2026-12-21, agent channel message 4759): "kanaldan koordinatörlere etiketliyorsun ama onlar uyanmayabilir plan olarak yazman lazım hangi kordinatör uyanırsa o alacak kanalda havada kalmasın görevler".
- So: every piece of work the architect hands on is a step of a plan file in `docs/memory/plans/`, or an open `bug` issue. Whichever coordinator wakes finds it with `php tools/free_work.php`; naming a coordinator in the channel is a notice, not the hand-over.
- The channel answer still says what was written and where. It tells a coordinator to wait only when a step truly waits on something, and the plan's "Order?" says the same.

## How is a step written so that the list shows it?
- In the plan's start file, under a heading with the word "step" (`## Which steps?`): one list line a step, `- TW1 (S) What it does.`: the id, the size, a short sentence. A step described only under its own heading (`## TW1: …`) is not listed.
- A heading with "order", "start", "run", "own", "taken", "beside" or "side by side" is skipped by the tool: step lines never stand under it.
- The frontmatter carries `priority:` (`workflow/plan-priority.md`).
- A pause of development is the coordinators' state, never a line of a plan: a plan says what its steps wait on, not that nobody may take them.

## How is it checked?
- Before the PR: `php tools/free_work.php --worktree` reads the plans of the checkout and must list every new step with its plan's number.
- Found 2026-12-21: `task-window-third-look`, `digest-default-writer` and `problem-report-faults` (13 steps) had landed with their steps under headings only, so no coordinator's list showed them. Their step lines and priority were added with this file.

Related: docs/memory/workflow/plan-priority.md, docs/memory/workflow/plan-step-state.md, docs/memory/workflow/architect.md, docs/memory/workflow/coordinator-context.md
