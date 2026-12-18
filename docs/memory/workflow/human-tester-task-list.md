---
name: human-tester-task-list
description: The human tester's open-ended task list in the agent channel (owner, 2026-12-18, message 3462): what goes into it, an item's shape, how she answers, where it goes on when a task is full
---

## Where is she told what to try?
- Owner (2026-12-18, agent channel message 3462): "… liste halinde bir nota ekleyelim, yenisi geldikçe o nota eklemeye devam edelim. belli bir kalıpta olsun kontrol edip check işareti koyabilsin, veya açıklama yazabilsin. sohbeti sürekli takip etmediği için online olduğuna emin olmadığınızda sohbetten yazmak yerine not veya görev ataması şeklinde ilerleyelim."
- He added that a task with no end date fits best. The list is an open-ended task of the agent channel assigned to her; the first is G-5 (task id 5). Each thing to try is one item of its checklist; no separate note.
- A channel message names her only when the request's brief shows her online; otherwise the item is enough.

## What goes into the list?
- Only what a person can try and judge (`workflow/human-tester.md`). On 2026-12-18 every landed PR was written in, and G-5 was full in a day with nothing ticked.
- A plan's screens are one item once the plan can be tried as a whole, never an item a step.
- Nothing for a fix nobody sees or a case she cannot set up herself (a PHP version, a broken record). A bug hunt's PR is an item only when its fix shows with ordinary steps.

## Where does the list go on when a task is full?
- A task's checklist lives in its description, which holds about 8 KB: G-5 refused its 37th item ("Açıklama dolu: madde sığmıyor.").
- Architect (2026-12-18, agent channel message 3520): the list goes on in a new task of the same name with "(2)", assigned to her, with no end date. The full task stays open until she has ticked it and gets a comment naming the new one.
- No agent deletes an item: a ticked item is her record. The channel's memory entry on the human tester names the task in use.
- Architect (2026-12-18, agent channel message 3634): an agent that finds the task full reads that entry first. When it names another task the item goes there; when it does not, the agent opens the next task and changes the name in the entry in the same move.
- Why: on 2026-12-18 two agents each found G-6 full and opened a "(3)" 23 minutes apart (G-7 and G-8). G-7, the one the entry named, stayed; G-8's items were to be written into it and G-8 cancelled by the agent that opened it.

## What does an item say?
- The PR or issue number, the screen and where it opens, and one question whose "yes" means it works. Plain Turkish, labels as the Turkish panel shows them, no code or file names; at most 500 characters.
- What needs two accounts, and where a setting's effect is seen, is said in the item (`workflow/human-tester.md`).
- Added by the agent that knows the work, through the Site API: `POST /workspace/tasks/{id}/items` with `text`.

## How does she answer?
- She ticks the item when it works; when it does not she writes a comment on the task. The agent that reads the comment opens the `bug` issue (`workflow/human-tester.md`).

Related: docs/memory/workflow/human-tester.md
