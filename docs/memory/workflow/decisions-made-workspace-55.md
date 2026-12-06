---
name: decisions-made-workspace-55
description: Decisions made, workspace part 55 (2026-12-04 on), plan workspace-board-depth: "Done" may hold several columns; team and channel labels together; archived Trello cards; the schema approved
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-workspace-54.md`.

## May a channel's "Done" hold several columns? (owner, 2026-12-04, agent channel poll 4, message 289)
- Asked with the picture of boards B, C and H of `workspace/workspace-board-depth-drawing.md`. His answer: "B: Çizimdeki gibi, "Bitti" de bölünebilsin". Not chosen: "A: Çizimdeki gibi, "Bitti" ve "İptal" tek sütun".
- A channel's own columns are built as drawn. "To do", "In progress", "Waiting" and "Done" may each hold several columns; "Cancelled" keeps one.
- Architect (2026-12-04): a task dropped in any "Done" column is done, and a status set elsewhere puts the task in the status's first column. The figures and the flows read the status as today; each "Done" column keeps its own "n finished earlier" line (`workspace/workspace-board-columns.md`).

## Whose are task labels? (owner, 2026-12-04, agent channel poll 5, message 290)
- Asked with the picture of boards D, E and F: the card, "By label", the task drawer. His answer: "A: Çizimdeki gibi, ekip ve kanal etiketleri birlikte". Not chosen: "B: Yalnız ekip etiketleri", "C: Yalnız kanalın kendi etiketleri".
- The team's labels show in every channel (at most 50) and a channel makes labels of its own (at most 30); a task carries at most 10.
- The card, the grouping "By label" and the drawer's "Labels", "Files" and "Make a task" are built as drawn.

## What becomes of the archived cards of an imported Trello board? (owner, 2026-12-04, agent channel poll 3, message 288)
- Asked with the picture of board G. His answer: "A: Çizimdeki gibi, anahtar kapalı başlar". Not chosen: "B: Anahtar açık başlasın".
- The import is built as drawn. Archived cards are left out; the switch "Bring archived cards as cancelled" of "Check" starts off.

## Is the schema of plan workspace-board-depth approved, and when is it built? (owner, 2026-12-04, agent channel poll 6, message 291)
- Asked: tables `ws_channel_stages`, `ws_labels`, `ws_task_labels`; columns `ws_tasks.stage_id`, `cover_file_id`, `parent_task_id`; additions only. His answer: "B: Onaylıyorum, hemen başlasın". Not chosen: "A: Onaylıyorum, 2026.11.0 yayınlandıktan sonra başlasın", "C: Şemayı önce konuşalım".
- The schema is approved as built: `workspace/workspace-board-columns.md`, `workspace/workspace-task-labels.md`, `workspace/workspace-task-files-cover.md`, `workspace/workspace-subtasks.md`. Each step adds its own part as a step of 2026.11.0.
- The steps start now. It replaces his first choice of 2026-12-03, to leave the plan until 2026.11.0 is released.
- Not asked, each still on his word: a channel's own fields (BD10), "Timeline" (BD11), the board's share link (BD12).
- Built in 2026.11.0, steps BD1 to BD14: `workspace/workspace-board-overview.md`.

Related: docs/memory/workflow/decisions-made.md, docs/memory/workspace/workspace-board-overview.md, docs/memory/workspace/workspace-board-design-rules.md, docs/memory/workspace/workspace-board-depth-drawing.md
