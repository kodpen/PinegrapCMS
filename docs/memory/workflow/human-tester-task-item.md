---
name: human-tester-task-item
description: How the human tester's task description and its items are written (owner, 2026-12-21): what the area is, steps and the expected result, the 8,000-character limit, wording
---

## Why are they long?
- Owner (2026-12-21, agent channel message 4979): "o bizim gibi arayüzü bilmiyor bu yüzden görevlerin açıklamalarını biraz daha uzun yazabiliriz daha anlaşılabilir yazabiliriz". She had left items empty because she could not find a screen or tell what the right result was.
- G-30 to G-40 were rewritten this way on 2026-12-21; item counts, numbers, ticks, status and covers were kept, only the wording changed.

## How does the description open?
- "Alan:" the area. "Gün:" the day and whether it is the day's first or second task; a task that needs an earlier one says so here. "Süre:" the minutes, the test site, what a "[Telefon]" item means.
- "Bu alan ne?": three or four plain sentences on what the area is for, where it opens in the panel, and the words the items use (tuval, bileşen, stok, gönderim).
- "Nasıl:" the same paragraph in every task: try the items in order; "Adımlar" says what to do and "Beklenen" the right result; tick when she sees it; otherwise leave the box empty and comment with the item's number, the step she stopped at and what she saw; not finding a button is a finding, not her fault.
- Then the cover line (`human-tester-task-cover.md`) and the checklist: twelve to fourteen items, the last one her overall impression of the area.

## What does an item say?
- One line: a short question; optionally "Ne deniyoruz:" with the reason in one sentence; "Adımlar: (1) … (2) … (3) …" from the left menu on; "Beklenen: …"; "Böyleyse işaretleyin."; then "(~N dk, #PR)".
- A button is named by its Turkish label, a text to type is given letter for letter, a result an item needs later is said ("bu sekmeyi açık tutun").
- An item says what must be switched on or changed first; it never asks her to press a button that is disabled until then (Site Settings' "Save" before a change).
- When the thing may not exist on the test site (a gallery, a connected Search Console), the item says to write that and leave the box empty.
- Plain Turkish, no code or file names. A reply thread is "Tartışma", her own word for it. Items of one screen are one item.
- An item that needs the phone starts with "[Telefon]", one that needs a second account with "[İki hesap]" (`workflow/human-tester.md`).

## What limits it?
- The site takes a task description of at most 8,000 characters, items included: a longer one is refused with 422. Twelve to fourteen items of 400 to 520 characters fit.
- A change of the title, dates and description of a task with no tick (`POST /workspace/tasks/{id}`; `dry_run` goes in the address as `?dry_run=true`, in the body it is refused as an unknown field) keeps its items' count, status and cover. A task with ticks is never rewritten: her ticks are her record.
- Every item is walked on the test site with the screen open before it is written: until 2026-12-23 they were not, and G-32 to G-35 came back with labels and steps that did not match. What could not be walked (the browser's full screen, an assistant's answer) is said in a note on the task.

Related: docs/memory/workflow/human-tester-task-list.md, docs/memory/workflow/human-tester.md
