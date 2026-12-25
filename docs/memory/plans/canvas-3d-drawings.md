---
name: canvas-3d-drawings
description: Plan (owner 2026-12-24): 3D drawings on the Artifact Canvas: a recipe goes to the Kodpen API, a picture comes back, words stay text layers; assistants, editor, API, pages; steps TH1-TH14
priority: 6
---

## What is asked?
- Owner (2026-12-24, `workflow/decisions-made-product-336.md`): pictures of things with the look of a 3D render, made where a design is made, by Pinegrap AI, the connected assistant or a person, and changed later.
- The software draws none itself. It sends a recipe, a small JSON text that names things, places and colours, to the Kodpen API and gets a picture back in seconds.
- Read with this file: the calls `-contract.md`, the answers `-answers.md`, what the software does with them `-rules.md`, what a drawing is on a canvas `-layer.md`, what an assistant is given `-assistant.md`, what was settled after the plan was written `-platform.md`. Answers as the service gave them on 2026-12-24: `canvas-3d-drawings/answers.json`, which TH1 moves to `tests/fixtures/drawing_3d/`.

## What holds for every step?
- Read `ui/image-editor-overview.md`, `workspace/agent-canvas-overview.md`, `workspace/assistant-canvas-photos.md` and `platform/photo-route.md` first: a drawing goes the way of a free photo.
- While `pg_drawing_3d_offered()` says no (`-rules.md`) nothing shows but the row on Connections (TH2): no tool, mode, panel part or route. So a step can land before the address is live.
- No 3D engine, no code or file of a drawing program, no library, no schema change.
- The address alone checks a recipe. The software knows the few fields it writes itself (`-answers.md`) and keeps no list of things or limits: they come with the catalogue.
- No words inside a drawing: words are text layers, which the site's translation reaches (`core/picture-text-overview.md`).
- Editor code, its pure functions too, goes into `assets/js/pg_image_editor_drawing3d.js`; `pg_image_editor_model.js` gets only the lines that join it (`workflow/large-file-growth-check.md`).
- No test and no sandbox asks the address: tests hand in a transport, a sandbox runs TH1's stand-in.
- A fault of the address, or a field it lacks, goes to the architect, never around it in the software.

## Which steps are there? (claim as `[plan:canvas-3d-drawings] TH1 — …`)
- TH1 (M) `free` The client of the address, its kept state, a stand-in for sandboxes.
- TH2 (S) `free` after TH1: "3D drawings" on Connections: state, today's use, a switch for this site.
- TH3 (M) `free` after TH1: a drawing as a picture layer that keeps its recipe; waiting and done.
- TH4 (M) `free` after TH3: words and pictures laid on a thing, moved with it, fitted in every language.
- TH5a (M) `free` after TH4: Pinegrap AI draws on the open canvas.
- TH5b (S) `free` after TH5a: the connected assistant draws on the open canvas.
- TH6 (M) `free` after TH5b: a talk's design and a channel's canvas; a drawing changed later.
- TH7a (M) `free` after TH6: the API; a drawing under the words of a picture for Files.
- TH7b (S) `free` after TH7a: MCP, a channel's canvas over the API, a key's share of the day.
- TH8 (M) `free` after TH3: the editor's 3D mode: a ready thing searched for and placed.
- TH9 (M) `free` after TH4 and TH8: a drawing changed by hand: colours, turn, ground, light, room for words.
- TH10 (S) after TH6 and once the address is live: twelve drawings asked of Pinegrap AI.
- TH11 (M) `free` after TH9: the switch "Turning object" of a drawing.
- TH12 (M) `free` after TH11: the page component "Turning object".
- TH13a (M) `free` after TH9: a short loop made by hand.
- TH13b (S) `free` after TH6, TH13a: one by an assistant.
- TH14 (S) after all, by the architect: topic files written, this plan's files deleted.

What each changes: `-steps.md` (TH1-TH3), `-steps-2.md` (TH4, TH5a, TH5b), `-steps-3.md` (TH6-TH8), `-steps-4.md` (TH9-TH11), `-steps-5.md` (TH12-TH14, what is left out, what is open).

Related: docs/memory/workflow/decisions-made-product-336.md, docs/memory/workspace/assistant-canvas-photos.md, docs/memory/ui/image-editor-overview.md
