---
name: drawing-3d-overview
description: Start file of 3D drawings (plan canvas-3d-drawings, steps TH1-TH14, closed 2026-12-28): why, what holds everywhere, which file holds what, what is open, what is not in it
---

## Why were 3D drawings built?
- Owner (2026-12-24, `workflow/decisions-made-product-336.md`, `-338.md`): pictures of things with the look of a 3D render, made where a design is made, by Pinegrap AI, the connected assistant or a person, and changed later.
- The software draws none itself: it sends a recipe, a small JSON text that names things, places and colours, to the Kodpen API's /3d address and gets a picture back in seconds.

## What holds everywhere?
- While `pg_drawing_3d_offered()` says no, nothing shows but the row on Connections: no tool, mode, panel part or route.
- No 3D engine, no code or file of a drawing program, no library, no schema change. The address alone checks a recipe; the software keeps no list of things or limits, they come with the catalogue.
- No words inside a drawing: words are text layers, which the site's translation reaches (`core/picture-text-overview.md`).
- Editor code stands in `assets/js/pg_image_editor_drawing3d.js`. No test and no sandbox asks the address: tests hand in a transport, a sandbox runs the client's stand-in.
- A fault of the address, or a field it lacks, goes to the architect, never around it in the software.

## Which file holds what?
- The address: `drawing-3d-contract.md` (the calls), `drawing-3d-answers.md`, `drawing-3d-rules.md` (what the software does with them), `drawing-3d-settled.md` (owner and platform side, 2026-12-24).
- `platform/`: `drawing-3d-client.md` (#20228), `drawing-3d-refusals.md`, `drawing-3d-applications-share.md` (#21312), `drawing-3d-trial.md` (#21643).
- `ui/`: `connections-drawing-3d-page.md` (#20506); `image-editor-drawing-3d.md`, the layer (#20507), and its `-words.md` (#20600), `-mode.md` (#20601), `-hand.md` (#20698), `-turning.md` (#20803), `-loop.md` (#20806).
- `workspace/`: `assistant-canvas-3d-drawings.md`, Pinegrap AI (#20696); `assistant-claude-3d-drawings.md` (#20804, #21556); `assistant-design-3d-drawings.md`, a talk and a channel (#20897); `assistant-3d-loops.md` (#21159); `assistant-3d-drawings-budget.md`, the model calls and the first trial; `workspace-flows-assist-3d.md`.
- `designer/`: `turning-object.md` (#20795), `studio-assistant-3d-drawings.md`.
- `api/`: `api-3d-drawings.md` (#21129), `api-3d-channel-canvas.md` and `mcp-3d-drawings.md` (#21312), `api-3d-draft-day-number.md`.

## What is open?
- The trial through the live address was not run at the close (2026-12-28): its tool is in (`drawing-3d-trial.md`), `tools/drawing_3d_trial_results.md` is empty. It needs a site whose licence has 3D.
- How many drawings a licence gets a day, and which licences: set at Kodpen after the first weeks' use.
- `names` by language in the catalogue: asked of the platform side, not answered (`drawing-3d-settled.md`).

## What is not in it?
- A drawing program of the site's own behind an address and key: later, with the same calls. Sound. Scripts in a recipe. A person's own 3D files or pictures inside a recipe. Characters of any company.

## What does the user documentation owe?
- "3D drawings" on Connections; the Artifact Canvas's 3D mode and the panel part "3D drawing" with its folds; what an assistant is asked for; the palette component "Turning object"; the API's four routes and the MCP tools.

Related: docs/memory/platform/drawing-3d-client.md, docs/memory/platform/drawing-3d-contract.md, docs/memory/ui/image-editor-drawing-3d.md, docs/memory/workspace/assistant-canvas-3d-drawings.md, docs/memory/workflow/decisions-made-product-336.md
