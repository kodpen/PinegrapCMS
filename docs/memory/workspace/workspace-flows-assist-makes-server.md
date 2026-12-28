---
name: workspace-flows-assist-makes-server
description: A flow's assistant on a server that draws no canvas (no Imagick) or only some parts: which making tools a job is offered, what the assistant and the Permissions tab say, what a refusal names
---

## What is a job offered where the server draws nothing?
- Free photos (`find_photos`) and documents (`write_document`, which draws nothing), the first's description ending with the real reason: the drawing tools are left out, as nobody's browser stands behind a job. `ws_assist_making_tools()` asks `ws_assist_making_closed()`, which reads `pg_image_draw_can()` (once a request).
- Before (#22271) the job had every drawing tool and spent its run on refusals that advised another font: 342,173 tokens in one run, nothing made.
- Reasons: no Imagick, an Imagick that draws wrongly, or drawing paused for up to a day after a drawing that did not finish. A drawing tool called all the same is answered with the reason and counts nothing.
- `load_tools` names only tools the job really has (`ws_assist_reading_pick()`).

## What is the assistant told first?
- An instruction that asks for a picture, a design or a 3D drawing gets one line in the first message (`ws_assist_making_closed_line()`): the reason, that it has no tool for one, that it says so and does the rest. It stands in place of the 3D line (`workspace-flows-assist-3d.md`), which offers a flat drawing.
- Words: the group `make` of `ws_assist_reading_groups()` without its photo words. Other wordings are covered by the tool's description.

## What does the Permissions tab say?
- Under "Pictures and designs": "This server cannot make pictures or designs. The assistant can only use free photos and write documents.", or that it is paused and tries again within a day. Key `makes_closed` of `ws_assist_areas_offer()`; '' where the server draws. The level can still be chosen: the server may be mended later.

## What does a refusal name where the server draws some parts?
- `ws_assist_making_undrawn()` names the layer (id, type, name, first words) and the part, found by planning one layer at a time with `pg_image_draw_plan()`.
- Its advice is read from what this server draws: no font is advised where no text is drawn, no svg where it has no SVG reader (Debian and Alpine packages often lack it). A new reason of the plan needs its sentence in `ws_assist_making_unable_text()`.

## Do the other roads without a person have it?
- No (read in code, 2026-12-27): canvases of talks, channels and scheduled prompts, and drawings of the Site API (`file_drawings.php`), are saved as waiting and drawn by the browser of the next reader or of the panel. Only a flow's job makes its picture on the server alone.

Code: `includes/workspace/assist_making_server.php`, loaded only where it is asked; tests `tests/workspace_assist_making_server_test.php`.

Related: docs/memory/workspace/workspace-flows-assist-made.md, docs/memory/platform/image-server-draw.md
