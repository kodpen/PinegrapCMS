---
name: decisions-made-workspace-61
description: Decisions made, workspace part 61 (2026-12-06): the Board tab gets its third view "Timeline" as drawn, in two steps, the view first and moving a bar second; no schema change
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-workspace-60.md`.

## Is the Board tab's third view "Timeline" built? (owner, 2026-12-06, agent channel poll 55, message 738)
- Plan workspace-board-depth (built: `workspace/workspace-board-overview.md`) kept three steps on the owner's word: a channel's own fields (BD10), "Timeline" (BD11), a share link of the board (BD12). BD11 was asked with its drawing, the sheet `workspace/workspace-board-depth-drawing/timeline.html` (removed once built; in git at `592ad1f18a`) (`workspace/workspace-board-depth-timeline-drawing.md`).
- Asked with three ways. Owner: "Açılsın, çizildiği gibi".
- Not chosen: "Yalnız görüntüleme açılsın" (the view without moving a bar; dates changed in the task drawer only); "Sürümden sonra" (the step stays closed until the release).
- Decided: the Board tab's segmented control holds "Board", "List" and "Timeline". Tasks with a date are rows grouped by the channel's columns; a task is a bar from its start to its due date, a diamond with one date; a dependency is an arrow; a bar that starts before the task it waits for ends is rose. Scales "Week", "Month", "Quarter". At phone width no bars: the List view grouped by week.
- Dragging a bar moves both dates, dragging an end one date; the keyboard does the same. Who may not change the task moves nothing.
- Built now, in two steps: BD11 the view, BD14 moving a bar.

## What does it change for running sites?
- Nothing stored changes: no table, no column, no setting. Start and due dates and the dependencies are read as they are kept today (`ws_tasks`, `ws_task_links`); a moved bar writes through `ws_task_move_dates()`, the route the task drawer's dates already use.
- A channel whose tasks carry no date sees the view's empty state and loses nothing; "Board" and "List" stay as they are.

## What stays the owner's?
- BD10 (a channel's own task fields) and BD12 (a read-only share link of the board): each still on his word. Proposed, not answered: BD10 waits for a customer's request, BD12 comes after the release (answered on 2026-12-06: `decisions-made-workspace-62.md`).

## What are the architect's readings, not his words?
- "Çizildiği gibi" is read as the whole sheet, boards A to E, moving included; the cut in two steps is the plan's, so that each is one PR.
- A bar dropped where it starts before the task it waits for ends is not refused: it turns rose. The dependency is a warning on the view, as it is in the task drawer.
- The view the browser last chose is kept as "Board" and "List" are today (`ws-board-view`); the scale is kept the same way.

Related: docs/memory/workflow/decisions-made.md, docs/memory/workspace/workspace-board-depth-timeline-drawing.md, docs/memory/workspace/workspace-channel-board-timeline.md
