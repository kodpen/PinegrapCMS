---
name: bug-hunt-areas-designer-sketch
description: Hunt of designer-sketch (bug-hunt-areas-12, 2026-11-29): the sketch reader, builder, details, sketch_ai.php and the "Describe it" run; what it fixed, what read clean
---

## What was the area?
- `designer-sketch` of `bug-hunt-areas-12.md`: `style_designer_sketchai.js`, `_sketchbuild.js`, `_sketchdetails.js`, `_sketchread.js`, `pg_sketch_reader.js`, `pg_sketch_details.js`, `includes/fn/sketch_ai.php`; the run of "Describe it": `includes/fn/site_plan.php`, `style_designer_siterun.js`.

## What did it fix?
- "Describe it" run: Stop during a build, then "Go on", ended the run rose ("… could not be built") as the builder was still busy, and the page the build made was not counted. The run now waits for the build and counts it (`site-run.md`).
- "Page details" of a built sketch page could not be saved: its own draft tab (and, once saved, its page row) has the address, so the check said it was used (`sketch-page-details.md`).
- The unsure list of "Build the page": the right arrow on a row whose kind came from "Something else" skipped the first option; `stepKind()` now goes to the first (left to the last).

## What read clean?
- `sketch_ai.php` and `site_plan.php` (input checks, boxes, texts, plan pages, cost), `pg_sketch_reader.js`, `pg_sketch_details.js`'s address and values, `style_designer_sketchread.js`, the AI part's drawing, writing, Stop and Undo lines, the build's plan, arrange and fingerprints.
- Left as found: the earlier hunt's open items (`designer/bug-hunt-sketch.md`); `pg_site_plan_pages()` may make an address past 60 characters when it adds `-2`; the JS `_saItems()` decodes entities before the server strips tags, so a sample text that is only an escaped tag (`&lt;b&gt;`) would make the counts differ. Not run in a browser: the fixes are unit tested in Node.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/workflow/bug-hunt-areas-12.md, docs/memory/designer/designer-sketch-drawing.md
