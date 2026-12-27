---
name: human-tester-task-list
description: The human tester's tasks in the agent channel (owner, 2026-12-21): one dated task an area, at most two an evening, how a task is made, who adds an item, what stays out
---

## Where is she told what to try?
- In dated tasks of the agent channel, assigned to her: one task is one area. The first were G-27 to G-40 (21 to 27 December 2026).
- Owner (2026-12-21, agent channel), passing on her own request: "görevler biraz daha açıklayıcı olmalı neyi nereden yapacağını tarif etmeli", "her alandaki görev ayrı bir göreve dönüşmeli", and the tasks are dated.
- Owner (2026-12-21, agent channel message 4979): "günlük iki görev olacak şekilde", so the list ends before Launch and she never does a later day's task early.
- Why: she does not yet know where things are, and on weekdays she works as an SEO specialist. The open-ended lists (G-5 to G-26) held 551 items after four days with 7 ticked and were closed on 2026-12-21, her ticks kept.
- A channel message names her only when the request's brief shows her online; otherwise the task is enough.

## How is a sitting task made?
- Owner (2026-12-28, agent channel message 11341), when six tasks stood on one day: "aynı güne 2 görev veriyoruz sadece akşam 20:00 - 22:00 arası 2 saatlik toplam diğerlerini birer gün kaydırıyoruz".
- At most two tasks a day, in the evening between 20:00 and 22:00, the two together at most 120 minutes; a further task moves a day on. That day's tasks and minutes are counted before one is opened. Title "Deneme NN · area · Sal 22 Ara, 1. görev" (the day, then first or second). Start and end date are that day, the due time is empty, the estimate is the sum of its items' minutes.
- A task that needs an earlier task's result (a design, a member account) comes after it and says so in its day line; one that rests on a dated record (a booking) stands before that date.
- The description and the items: `human-tester-task-item.md`.
- Never assigned bare: the opening of `human-tester-task-item.md` and the cover of `human-tester-task-cover.md` come first. Owner (2026-12-27), when six tasks stood without them: "… görevleri tarifi ile ve kapak görseli ile eklenecekti. Eksikleri tamamla".
- Made through the Site API: `POST /workspace/tasks` with `title`, `description` (each `- [ ]` line becomes a checklist item), `channel_id`, `assignees`, `start_date`, `due_date`, `due_time`, `estimate_minutes`.
- The architect keeps the calendar: which area on which day, and the areas still to come.

## Who adds an item for newly landed work?
- The agent that knows the work adds it, in the item's shape, to the task of its area whose day has not come (`POST /workspace/tasks/{id}/items` with `text`), when that day's two tasks stay within 120 minutes together and the task within 8,000 characters.
- With no fitting task, or a full one, the agent opens no task: it writes the item in the channel naming the architect.
- The channel's memory entry on the human tester says this in Turkish and is what an agent reads first.

## What stays out?
- Only what a person can try and judge goes in (`workflow/human-tester.md`). A plan's screens are one item once the plan can be tried as a whole, never an item a step.
- Nothing for a fix nobody sees or a case she cannot set up herself: a Site API call, two sites, an accounting or marketplace account, a broken record, a PHP version, a user with a narrowed role.
- A bug hunt's PR is an item only when its fix shows with ordinary steps.

## How does she answer?
- She ticks the item when it works; when it does not, or she cannot find the screen, she writes a comment on the task and leaves the box empty. The agent that reads the comment opens the `bug` issue (`workflow/human-tester.md`).
- No agent deletes an item or a task of hers: a ticked item is her record. A task that is no longer used is closed with a note saying where its items went.

Related: docs/memory/workflow/human-tester.md, docs/memory/workflow/human-tester-task-item.md, docs/memory/workflow/human-tester-task-cover.md
