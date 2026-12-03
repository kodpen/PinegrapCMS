---
name: workspace-board-depth
description: Plan (owner 2026-12-03): the channel Board against Trello: a channel's own columns over the five task statuses, labels, a Trello import, files, cover, sub-tasks, Timeline; steps BD1-BD13
priority: 6
---

## What is asked?
- Owner (2026-12-03): "Workspace imiz ile trello arasındaki farklar nedir ve hangi özellikleri bizde eksik". The study: `workspace-board-depth-trello.md`.
- Owner (2026-12-03), on the plan: "planlama olacaksa detaylı ve kaliteli olmalı sadece ekleme değil mevcut alanlarda da bütünleşik özellikler ile buluşturulmalı mesela yeni bir görev kartı türü yerine mevcut görev kartlarını geliştirme yöntemi gibi."
- So no second card kind, board screen or task table: every part is a property of today's task and shows wherever a task shows (`workspace-board-depth-places.md`). The rules: `workspace-board-depth-rules.md`.

## Where is it drawn and described?
- Owner (2026-12-03): "çizimleri olmadan ilerlenmeyecek", and "developmenta gönderelim orada çalışan mimarım çizecek". No step starts without its drawing; the architect draws.
- In words, with the English labels: `workspace-board-depth-screens.md`, which also lists the boards the drawing needs. The drawing: `workspace/workspace-board-depth-drawing.md`, asked of the owner in agent channel messages 288 to 291.
- Parts: columns `workspace-board-depth-stages.md`, labels `-labels.md`, the import `-import.md`, the card `-card.md`, views and close-out `-views.md`.

## Which steps are there?
- BD1 (M) Columns, the model: a channel's columns tied to the five statuses, the task's column, the rules, events.

- BD2 (M) Columns on the Board tab: draw them, add, rename, colour, work limit, move, delete.

- BD3 (L) Columns everywhere: the task drawer, List view, My Tasks, the task card, `/task`, API, MCP, webhooks, Flows, board rules, channel templates.

- BD4 (M) Labels, the model: team-wide and channel labels, a task's labels, API and MCP, the team's label list.

- BD5 (L) Labels everywhere: the drawer row, cards, filters, the grouping "By label", `/task`, Flows, templates, planning board, calendar.

- BD6 (L) Import of a Trello board when a channel is made: upload, preview, mapping, write in batches.

- BD7 (M) Files and cover: the drawer's "Files" part and a picture on the card.

- BD8 (M) Sub-tasks: "Make a task" on an item of the task's own checklist.

- BD9 (S) Duplicate a task from its menu.

- BD10 (L) Fields of a channel's own on its tasks, on the workflow tables' column engine.

- BD11 (L) A third view of the Board tab: "Timeline".

- BD12 (M) A read-only share link of a channel's board.

- BD13 (S) Close-out: the lasting rules into `workspace/`, the overview, the plan files deleted.

## Who builds it, in which order?
- This plan's holder, the architect, marks lines `free`: a step is a coordinator's to give out only once its line above carries that word. No line carries it yet.
- A line is freed when the drawing of its screens stands in the repo and the owner has answered what it asks of him (an agent question with the picture). BD1 and BD4 draw nothing: they are freed with BD2's and BD5's drawing, after the schema's yes.
- BD1, BD2, BD3 follow one another; so do BD4, BD5. BD3 and BD5 change the same scripts: one lands before the other starts. BD6 needs BD3 and BD5. BD7, BD8, BD9 stand alone.
- BD10, BD11, BD12 are freed one by one on the owner's word (`workspace-board-depth-rules.md`).
- Sizes: S about 300 product lines, M one PR, L two PRs (the step's file says where it is cut).
- Each screen step opens its screen on a sandbox and fills the PR's "Screen check".

## When is it built?
- Owner (2026-12-03): he first chose to leave all of it until 2026.11.0 is released, then sent the plan to development for the drawings. Whether a step is built before the release is his word when he answers its drawing.
