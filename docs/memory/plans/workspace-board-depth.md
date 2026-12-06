---
name: workspace-board-depth
description: Plan (owner 2026-12-03): the channel Board against Trello: own columns over the five task statuses, labels, a Trello import, files, cover, sub-tasks, Timeline, own fields, a share link; steps BD1-BD14
priority: 6
---

## What is asked?
- Owner (2026-12-03): "Workspace imiz ile trello arasındaki farklar nedir ve hangi özellikleri bizde eksik". The study: `workspace-board-depth-trello.md`.
- Owner (2026-12-03), on the plan: "planlama olacaksa detaylı ve kaliteli olmalı sadece ekleme değil mevcut alanlarda da bütünleşik özellikler ile buluşturulmalı mesela yeni bir görev kartı türü yerine mevcut görev kartlarını geliştirme yöntemi gibi."
- So no second card kind, board screen or task table: every part is a property of today's task and shows wherever a task shows (`workspace-board-depth-places.md`). The rules: `workspace-board-depth-rules.md`.

## Where is it drawn and described?
- Owner (2026-12-03): "çizimleri olmadan ilerlenmeyecek", and "developmenta gönderelim orada çalışan mimarım çizecek". No step starts without its drawing; the architect draws.
- In words, with the English labels: `workspace-board-depth-screens.md`, which also lists the boards the drawing needs. The drawing: `workspace/workspace-board-depth-drawing.md`, answered by the owner on 2026-12-04.
- Parts: columns `workspace-board-depth-stages.md`, labels `-labels.md`, the import `-import.md`, the card `-card.md`, views and close-out `-views.md`.

## Which steps are there?
- Done: BD1 #13173, BD2 #13184, BD3 #13555, BD4 #13170, BD5 #13195, BD6 #13550, BD7 #13171, BD8 #13172, BD9 #13174, BD10a #14055, BD10b #14080, BD10c #14085, BD12 #14052
- They built: columns (BD1 to BD3), labels (BD4, BD5), the Trello import (BD6), files and cover (BD7), sub-tasks (BD8), "Duplicate" (BD9).

- BD10a (M, `free`) A channel's own task fields: the schema step, the model, the API.

- BD10b (M, `free` after BD10a) The fields in the task drawer, the "Task fields" window, the card's line.

- BD10c (S, `free` after BD10a) A Flows condition on a task field.

- BD11 (M, `free`) A third view of the Board tab, "Timeline": the rows, bars, arrows and scales; at phone width the list by week.

- BD12 (M, `free`) A read-only share link of a channel's board.

- BD14 (M, `free` after BD11) "Timeline": moving a bar, an end and a diamond, by pointer and by keyboard.

- BD13 (S, `free`) Close-out, the last step: the lasting rules into `workspace/`, the overview, the plan files deleted.

## Who builds it, in which order?
- This plan's holder, the architect, marks lines `free`: a step is a coordinator's to give out only once its line above carries that word. BD1 to BD9 carried it from 2026-12-04 (`workflow/decisions-made-workspace-55.md`).
- A later line is freed when its drawing stands in the repo and the owner has answered it.
- BD14 waits for BD11: it moves the bars BD11 draws. BD10b and BD10c wait for BD10a, then run side by side (`workspace-board-depth-fields.md`). BD12 runs beside them: whichever of BD10b and BD12 lands first builds the board's "⋯" menu, the other adds its row. BD13 comes last; every other step has landed (2026-12-06), so it is free.
- BD11 and BD14 are free since 2026-12-06 (`workflow/decisions-made-workspace-61.md`); their drawing: `workspace/workspace-board-depth-timeline-drawing.md`. BD10 and BD12 are built in 2026.11.0 (owner 2026-12-06, `workflow/decisions-made-workspace-62.md`): Their drawing, answered by the owner on 2026-12-06: `workspace/workspace-board-depth-fields-share-drawing.md`.
- Sizes: S about 300 product lines, M one PR, L two PRs.
- Each screen step opens its screen on a sandbox and fills the PR's "Screen check".

## When is it built?
- Owner (2026-12-04): now, its schema steps in 2026.11.0: "Onaylıyorum, hemen başlasın". His first choice (2026-12-03) was after the release.
