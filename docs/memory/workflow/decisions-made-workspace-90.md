---
name: decisions-made-workspace-90
description: Decisions made, workspace part 90 (2026-12-21): My Tasks opens as a Board with a channel Board's cards, a count on every view, agent channels' tasks shown until switched off
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-workspace-89.md`.

## What does My Tasks show of cards, counts and agent channels? (owner, 2026-12-21, to the architect)
- Before: My Tasks opened as a List. On its Board a card had no cover, though the channel's Board drew it. Only the pressed view carried a count (`ui/workspace-screen-bar.md`). The "Agent channels" toggle was off at first, showed the agent channels' tasks alone when on, was a quiet button whose pressed state was a faint fill, and said nothing of what it held.
- He had the human tester's fourteen tasks in an agent channel, each with a cover. Under "Mine" his list was empty with the toggle on and off, and nothing on the bar told him that "Everyone" with the toggle on held fourteen.
- Owner: "cover dosyasına erişim yetkim varsa coverları görünsün. filtrelerde sayaç yok sadece aktif te var. ajan kanalında varmı yok mu teşvik edici değil". Then: "kısaca görevler ekranında da kanaldaki yetenekleri sunsun görev kartları." "filtrelerin altında kaç görev var sayaçta gösterilsin. ajan kanalları varsayılan aktif ama kullanıcı kapatmışsa kapalı olsun". "varsayılan görünüm Pano olsun liste istenirse".
- So, on My Tasks:
  - it opens as the Board; the List comes when the person picks it, and the pick is kept;
  - a Board card does what a card of a channel's Board does: its cover wherever the reader may open the cover's file, its "⋯" menu, cover and labels from the card, a file dropped on it;
  - every view carries the count of what it would list, not the pressed one alone;
  - agent channels' tasks are shown with the rest at first; a person who switches "Agent channels" off has them left out, and that is kept; the switch says how many it holds.
- This replaces, for My Tasks alone, the toggle's meaning of 2026-11-16 (`decisions-made-workspace-36.md`, poll 80): there it was off at first and showed the agent channels' tasks alone. The Planning Board, the Work Calendar, the Decision Timeline and the counts of `workspace/agent-channel-readers.md` keep that rule.

## How did the architect settle it? (architect, 2026-12-21)
- "Agent channels" means the same in every view of My Tasks, "Mine" too: off leaves those tasks out. It is on at first, so nobody loses a task of their own without switching it off.
- The cover is read with the reader's own rights (`ws_task_covers_map()`); "Show covers" in "Filter" applies to this Board too. What a card writes is checked as on the channel's Board: only on a task the reader may change, with its own channel's labels.
- A view's count follows what is set on the bar (the switch, "Filter", the search). "My time" is a time view and carries none.
- The toggle is drawn as the bar's switch on the four screens that have it; the count beside it stands on My Tasks, on and off, and is left out at zero.
- The layout and the switch are kept the way the layout is kept today (per browser, `ws-tasks-layout`); no schema.
- Work: issue #17353, one task for the screen.
