---
name: decisions-made-workspace-90
description: Decisions made, workspace part 90 (2026-12-21): My Tasks shows a card's cover to whoever may open its file, a count on every view, and how many tasks the Agent channels toggle holds
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-workspace-89.md`.

## What does My Tasks show of covers, counts and agent channels? (owner, 2026-12-21, to the architect)
- Before: on My Tasks' Board a card had no cover, though the channel's Board drew it; only the pressed view carried a count (`ui/workspace-screen-bar.md`); the "Agent channels" toggle was a quiet button whose pressed state was a faint fill, and said nothing of what it held.
- He had the human tester's fourteen tasks in an agent channel, each with a cover. Under "Mine" his list was empty with the toggle on and off, and nothing on the bar told him that "Everyone" with the toggle on held fourteen.
- Owner: "cover dosyasına erişim yetkim varsa coverları görünsün. filtrelerde sayaç yok sadece aktif te var. ajan kanalında varmı yok mu teşvik edici değil".
- So, on My Tasks:
  - a Board card wears its task's cover wherever the reader may open the cover's file, as on a channel's Board;
  - every view carries the count of what it would list, not the pressed one alone;
  - the "Agent channels" toggle says how many tasks it holds for the view, and reads on and off at a glance.

## How did the architect settle it? (architect, 2026-12-21)
- The cover is read with the reader's own rights (`ws_task_covers_map()`), so a file the reader may not open shows no cover; "Show covers" in "Filter" applies to this Board too.
- A view's count follows what is set on the bar (the toggle, "Filter", the search). "My time" is a time view and carries none.
- The toggle is drawn as the bar's switch on the four screens that have it (My Tasks, Planning Board, Work Calendar, Decision Timeline); the count beside it stands on My Tasks, on and off, and is left out at zero.
- Work: issue #17353, one task for the screen.
