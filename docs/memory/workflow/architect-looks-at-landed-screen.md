---
name: architect-looks-at-landed-screen
description: The architect opens each landed step of a screen the owner asked for on a sandbox, in the states nobody drew, and writes what differs into one bug issue a screen; no step waits for the look
---

## Why?
- Owner (2026-11-22, agent channel messages 12055, 12057, 12058), the day three redraws he had asked for began to land: "bildirim paneli başarısızca yapılmış. düzeltmek için bir tur daha uğraşacağız", "burada da hatalar var".
- Two things were mixed in what he saw. A redraw lands step by step, so between steps a screen is half new and half old. And the landed step had faults its own screenshot round missed: it was checked with the sample data of the drawing (unread shop rows), while his inbox held Workspace rows with nothing unread.

## What does the architect do?
- For a plan of priority 6 (the owner's own request) the architect opens every landed step on a sandbox at 1440 and 390 px and compares it with the drawing or the plan's words.
- It looks first at the states the drawing does not show: nothing unread, nothing at all, the longest name, a row of every kind, the narrowest width, Windows scrollbars.
- What differs goes into one `bug` issue a screen: what is seen, what is drawn (the board), where in the code, what stays, what was not looked at, when it is done. The architect names the issue to the coordinators in the agent channel; one worker takes it as any `bug` issue (`Fixes #n`).
- Two screens that lack the same part of the look say so in both issues, so that the part is added once.
- The owner is told in the channel what is a fault and what is only not built yet.

## What does it not do?
- It holds no step: no screenshot is sent to the architect or the owner for a yes, and no PR waits for the look (`screen-described-in-plan.md`, owner 2026-11-20).
- It fixes nothing itself (no product code).

## What starts the look?
- The coordinator that gave the step out names the landed step to the architect in the agent channel (`coordinator-worker-brief.md`). The architect follows no PR to its merge (`architect-open-prs.md`), so without that word no look is made.
- Symptom (2026-11-28): nobody named MB4 (#12325) of `main-menu-counts-active`, the architect made no look, and the owner met its fatal error on every panel page of his own site (issue #12342).

## What does the step itself check?
- Its own look, before the `ready` label: `screen-step-opens-screen.md`. The architect's look comes after it and replaces none of it.

## Why an issue and not a file in `plans/`?
- An issue can be given out the moment it is written, by any coordinator, and closes with its PR.
- The rule first asked for `plans/<plan>-fixes.md` (the bell's five faults, fixed in BR3 #11154). That needed a docs PR to land and a step added to the plan before anyone could start, and on 2026-11-29 the plan such a file would have named was already being deleted by its close-out (SE3 #12384).
- First issues: #12397 (Site Settings, SEO), #12398 (Languages and Translation).

Related: docs/memory/workflow/screen-described-in-plan.md, docs/memory/workflow/architect.md
