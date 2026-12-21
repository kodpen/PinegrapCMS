---
name: human-tester-task-list
description: The human tester's tasks in the agent channel (owner, 2026-12-21): one dated sitting an area, her evening and weekend hours, an item's shape, who adds an item, what stays out
---

## Where is she told what to try?
- In sitting tasks of the agent channel, assigned to her: one task is one area and one sitting. The first are G-27 to G-40 ("Deneme 01" to "Deneme 14", 21 to 30 December 2026).
- Owner (2026-12-21, agent channel), passing on her own request: "görevler biraz daha açıklayıcı olmalı neyi nereden yapacağını tarif etmeli", "her alandaki görev ayrı bir göreve dönüşmeli", and the tasks are timed and spread over "akşam 8 ila 10 arası hafta içi, hafta sonu tüm gün"; the existing tasks were to be rearranged the same way.
- Why: she does not yet know where things are, and on weekdays she works as an SEO specialist. The open-ended lists (G-5 to G-26, owner 2026-12-18) held 551 items after four days with 7 ticked; they were closed on 2026-12-21 with a note, her ticks kept.
- A channel message names her only when the request's brief shows her online; otherwise the task is enough.

## How is a sitting task made?
- Title "Deneme NN · area · day and hours". Start and end date are the sitting's day, the estimate is the sum of its items' minutes, the due time is the sitting's end.
- A weekday sitting is 20:00 to 22:00 and at most 100 minutes; a weekend day holds up to three sittings of at most 110 minutes.
- The description opens with the area, the length, the test site and how to answer; the checklist follows, twelve to fourteen items, the last one asking her overall impression of the area.
- Made through the Site API: `POST /workspace/tasks` with `title`, `description` (each `- [ ]` line becomes a checklist item), `channel_id`, `assignees`, `start_date`, `due_date`, `due_time`, `estimate_minutes`.
- The architect keeps the calendar: which area on which day, and the areas still to come.
- It is opened with a drawn cover picture of its area, kept on the task only: `human-tester-task-cover.md`.

## What does an item say?
- A short question; where the screen opens, step by step from the left menu; what to do; "… ise işaretleyin"; then the minutes and the PR numbers in brackets.
- Plain Turkish, labels as the Turkish panel shows them, no code or file names. Items of one screen are one item.
- An item that needs the phone starts with "[Telefon]", one that needs a second account with "[İki hesap]" (`workflow/human-tester.md`).

## Who adds an item for newly landed work?
- The agent that knows the work adds it, in this shape, to the sitting task of its area whose day has not come (`POST /workspace/tasks/{id}/items` with `text`), when the task stays within 100 minutes.
- With no fitting task, or a full one, the agent opens no task: it writes the item in the channel naming the architect.
- The channel's memory entry on the human tester says this in Turkish and is what an agent reads first.

## What stays out?
- Only what a person can try and judge goes in (`workflow/human-tester.md`). A plan's screens are one item once the plan can be tried as a whole, never an item a step.
- Nothing for a fix nobody sees or a case she cannot set up herself: a Site API call, two sites, an accounting or marketplace account, a broken record, a PHP version, a user with a narrowed role.
- A bug hunt's PR is an item only when its fix shows with ordinary steps.

## How does she answer?
- She ticks the item when it works; when it does not, or she cannot find the screen, she writes a comment on the task and leaves the box empty. The agent that reads the comment opens the `bug` issue (`workflow/human-tester.md`).
- No agent deletes an item or a task of hers: a ticked item is her record. A task that is no longer used is closed with a note saying where its items went.

Related: docs/memory/workflow/human-tester.md, docs/memory/workflow/human-tester-task-cover.md
