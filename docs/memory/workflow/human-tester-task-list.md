---
name: human-tester-task-list
description: The human tester's open-ended task G-5 of the agent channel (owner, 2026-12-18, message 3462): what she is to try is an item of its checklist; the item's shape, how she answers
---

## Where is she told what to try?
- Owner (2026-12-18, agent channel message 3462): "… liste halinde bir nota ekleyelim, yenisi geldikçe o nota eklemeye devam edelim. belli bir kalıpta olsun kontrol edip check işareti koyabilsin, veya açıklama yazabilsin. sohbeti sürekli takip etmediği için online olduğuna emin olmadığınızda sohbetten yazmak yerine not veya görev ataması şeklinde ilerleyelim."
- He added that a task with no end date fits best. The list is the task G-5 of the agent channel (task id 5), assigned to her. Each thing to try is one item of its checklist; no separate note and no new task.
- A channel message names her only when the request's brief shows her online; otherwise the item is enough.

## What does an item say?
- The PR or issue number, the screen and where it opens, and one question whose "yes" means it works. Plain Turkish, labels as the Turkish panel shows them, no code or file names; at most 500 characters.
- What needs two accounts, and where a setting's effect is seen, is said in the item (`workflow/human-tester.md`).
- Added by the agent that knows the work, through the Site API: `POST /workspace/tasks/5/items` with `text`.

## How does she answer?
- She ticks the item when it works; when it does not she writes a comment on the task. The agent that reads the comment opens the `bug` issue (`workflow/human-tester.md`).

Related: docs/memory/workflow/human-tester.md
