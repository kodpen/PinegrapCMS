---
name: architect-looks-at-landed-screen
description: Who looks at a landed screen (owner 2026-11-30): the owner, or the architect when the owner assigned it; how an assigned look is made, its faults as one bug issue a screen
---

## Who looks at a landed screen?
- Owner (2026-11-30): a landed screen is looked at by the owner, or by the architect when the owner has assigned that look to him. No other session is given the look, and no step or PR waits for it.
- Before the landing the step's worker looks itself, on a sandbox (`screen-step-opens-screen.md`); no picture goes to anybody for a yes (`screen-described-in-plan.md`). The look after landing replaces none of that.

## Why a look after landing at all?
- Owner (2026-11-22, agent channel messages 12055, 12057, 12058), the day three redraws he had asked for began to land: "bildirim paneli başarısızca yapılmış. düzeltmek için bir tur daha uğraşacağız", "burada da hatalar var".
- Two things were mixed in what he saw. A redraw lands step by step, so between steps a screen is half new and half old. And the landed step had faults its own round missed: it was checked with the sample data of the drawing (unread shop rows), while his inbox held Workspace rows with nothing unread.

## How does the architect make an assigned look?
- It opens each landed step of the assigned screen on a sandbox or on dev at 1440 and 390 px and holds it against the drawing or the plan's words, a redraw's description line by line (`screen-description-checks.md`).
- It looks first at the states the drawing does not show: nothing unread, nothing at all, the longest name, a row of every kind, the narrowest width, Windows scrollbars.
- What differs goes into one `bug` issue a screen: what is seen, what is drawn (the board), where in the code, what stays, what was not looked at, when it is done. One worker takes it as any `bug` issue (`Fixes #n`). Two screens that lack the same part of the look say so in both issues, so that the part is added once.
- The owner is told what is a fault and what is only not built yet. The architect fixes nothing itself (no product code).

## Which looks are assigned?
- Owner (2026-12-04, agent channel poll 12, message 315): "A: Mimar baksın", asked who looks at the landed screens of plan `workspace-board-depth` (BD2, BD3, BD5 to BD9). Not chosen: "B: Ben bakacağım". The architect looks at each of them and writes the owner only the summary.
- Owner (2026-12-18, agent channel poll 304, message 3485): "ben ve tuğba bakacak, bakınca cevap vermezsek sorun yoktur veya tugba geri bildirim verir", asked who looks at the screens of the five plans landing that day (`workspace-list-branches`, `block-windows`, `canvas-panel-redraw`, `canvas-drop-layers`, `data-site-access-redraw`).
- Not chosen then: the architect, at each plan's end or at each step. He and the human tester look; no word after their look means no fault. The architect makes no look of them.

## What starts an assigned look?
- The coordinator that gave the step out names the landed step to the architect (`coordinator-worker-brief.md`): the architect follows no PR to its merge (`architect-open-prs.md`), so without that word no look is made. A plan whose look the owner kept is not named.

## Why an issue and not a file in `plans/`?
- An issue can be given out the moment it is written, by any coordinator, and closes with its PR.
- A `plans/<plan>-fixes.md` (the bell's five faults, fixed in BR3 #11154) needed a docs PR to land and a step added to the plan before anyone could start; on 2026-11-29 the plan such a file would have named was already being deleted by its close-out (SE3 #12384).
- First issues: #12397 (Site Settings, SEO), #12398 (Languages and Translation).

Related: docs/memory/workflow/screen-described-in-plan.md, docs/memory/workflow/screen-step-opens-screen.md, docs/memory/workflow/architect.md
