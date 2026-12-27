---
name: workspace-flows-assist-drawing
description: Pictures of the "Complete with an assistant" box's screens (workspace/flows-assist-drawing/): which picture shows which part, and the rule that a change to one of its screens opens its picture first
---

## Where are the pictures?
- `docs/memory/workspace/flows-assist-drawing/`: the sheet `assist.html` (boards A to G, each panel with the id `p-<name>`), `assist-dark.jpg`, `assist-light.jpg`, and one JPEG a screen part under `panels/<name>.jpg`. Labels are Turkish.
- Owner (2026-12-05): "ekran görüntüleride mutlaka olsun yoksa işçiler atlıyor" (`workflow/decisions-made-workspace-63.md`).

## What binds a change to one of the box's screens?
- Open the part's picture first (`Read` shows a JPEG). The PR's "Screen check" names each picture and every part drawn there: built, or why not.
- The picture gives the parts, their order and their words. The look (classes, spacing, colours) comes from the Design examples screen (`CLAUDE.md`, Fixed rules 10). The code has the English text in `lang()`; the Turkish is added with `php tools/tr_add.php` in the picture's words.
- A part the box has that no picture shows is built from the look alone; a picture is not redrawn for each change.

## Which picture shows what?
- `job`: the canvas and the Job tab, with "Report to" moved to the Limits tab and "Ready instructions" (`workspace-flows-assist-box.md`, `-ready.md`).
- `job` draws the day's tokens inside "Who should do it", at its end. The screen writes them in a help line under the field: in the 320 px panel a real count (2,804,924 / 100,000,000) left the assistant's name 13 px (#22329).
- `assistants`: "Who should do it" opened (Pinegrap AI, model assistants, Claude, app agents, MCP agents), "If it does not answer", "Second pair of eyes" (`-agents.md`, `-fallback.md`, `-second.md`).
- `sources`: "Which records" opened with "Add a filter" (`-list.md`, `-translations.md`, `-page-text.md`, `-upkeep.md`). `outside`: "Sources it may look at" (`-outside.md`).
- `instruction`: the ready instructions' menu, a checklist in the instruction and its card rows (`-ready.md`, `-checks.md`).
- `permissions`: the Permissions tab with "Applies", "Changes that cannot be undone", "May publish". `scope`: narrowing an area, adding to "Do not touch" (`-areas.md`, `-applies.md`, `-page-new.md`).
- `limits`: the Limits and approval tab. `deciders`: "Who decides" opened, "When the time ends" (`-limits.md`, `-deciders.md`). `outputs`: the Outputs tab.
- `card-working`, `card-waiting`, `card-done`: the work card's states with "Undo", "Undo this run", "See the difference", a question and a reply, "Add to memory" (`-card.md`, `-answers.md`, `-notes.md`).
- `card-upkeep`: rows of a comment, an SEO problem, a redirect. `card-second`: the second assistant's line, "1 / 2 approvals" (`-upkeep.md`, `-second.md`).
- `difference`: the difference drawer (`-diff.md`); `diff-translation`, `diff-page`, `diff-form`, `diff-newpage`: its forms for a translation, page text, a new form, a new page.
- `record`: the job record in the run view, with "Undo this run", "Source read" and the trial's mark (`-record.md`, `-trial.md`). `site-card`: the Site Settings card (`-site-card.md`).

Related: docs/memory/workspace/workspace-flows-assist-overview.md, docs/memory/workflow/screen-step-opens-screen.md
