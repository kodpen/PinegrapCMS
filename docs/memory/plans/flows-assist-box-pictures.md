---
name: flows-assist-box-pictures
description: Plan flows-assist-box: the picture of every screen part (workspace/flows-assist-drawing/panels/), the step that builds each, and the rule that a screen step opens its pictures first
---

## What binds a step that draws or changes a screen?
- Owner (2026-12-05): "ekran görüntüleride mutlaka olsun yoksa işçiler atlıyor". Every screen part has a picture; a step is not finished while a part of its pictures is missing on the screen.
- Before any code the step opens its pictures (`Read` shows a JPEG): `docs/memory/workspace/flows-assist-drawing/panels/<name>.jpg`. The whole sheet is `assist.html` beside them (boards A to G; each panel has the id `p-<name>`), with `assist-dark.jpg` and `assist-light.jpg`.
- The PR's "Screen check" names each picture and, under it, every part drawn there: built, or left to the step this plan names for it. A part no step's text names goes to the architect.
- The picture gives the parts, their order and their words. The look (classes, spacing, colours) comes from the Design examples screen (`CLAUDE.md`, Fixed rules 10). The picture's labels are Turkish: the code has the English text of the step in `lang()`, and the Turkish is added with `php tools/tr_add.php` in the picture's words.
- The step's own screenshots follow `workflow/screen-step-opens-screen.md`.

## Which picture shows what, and which step builds it?
- `job`: the canvas and the Job tab as built. AB10 moves "Report to"; AB20 adds "Ready instructions".
- `assistants`: "Who should do it" opened (Pinegrap AI, model assistants, Claude, app agents, MCP agents), "If it does not answer", "Second pair of eyes". AB22, AB23, AB24.
- `sources`: "Which records" opened, with "Add a filter". AB14 (translation missing), AB15 (review date), AB16 (comments, SEO problems, addresses not found).
- `outside`: "Sources it may look at". AB17.
- `instruction`: the ready instructions' menu (AB20); a checklist in the instruction and its card rows (AB27).
- `permissions`: the Permissions tab. AB8; the column "Applies" and "Changes that cannot be undone" AB9; "May publish" AB26.
- `scope`: narrowing an area, adding to "Do not touch". AB8; languages AB14.
- `limits`: the Limits tab. AB10; "Second pair of eyes" AB24.
- `deciders`: "Who decides" opened, one or everyone, "When the time ends". AB10.
- `outputs`: the Outputs tab as built; no step changes it but to add a value it makes.
- `card-working`, `card-waiting`, `card-done`: the work card's three states. AB9 ("Undo", "Undo this run"), AB12 ("See the difference"), AB13 (question, reply), AB18 ("Add to memory").
- `card-upkeep`: rows of a comment, an SEO problem and a redirect. AB16.
- `card-second`: the second assistant's line, the second pair of eyes (AB24), "1 / 2 approvals" (AB10).
- `difference`: the difference drawer. AB12.
- `diff-translation`: AB14. `diff-page`: AB15. `diff-form`: AB25. `diff-newpage`: AB26.
- `record`: the job record. AB9 adds "Undo this run", AB17 the line "Source read", AB19 the trial's mark.
- `site-card`: the Site Settings card. AB11.
- `try`: the trial's result. AB19.
- `ready-flows`: ready flows in the gallery. AB20; the form and page flow AB26.

## What when the picture and the text differ?
- The step's text decides behaviour; the picture decides which parts exist and their order. A clash that changes what a person can do goes to the architect.
- Known differences are in `flows-assist-box-phases.md` (the last section): build the text.
