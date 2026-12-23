---
name: assistant-actions-steps-screen
description: Plan assistant-actions, steps AA14-AA17: the assistant fills the open panel form and saves nothing, the Add Product screen with its variants, Claude's half, the screen over MCP
---

## AA14 (M): fill the open form, the engine
- "Watch my screen" (`assets/js/pg_assistant_watch.js`) gives each field a key (its name), its type and, for a select or chips, its choices (at most 50); a rich text field is read. What is never read stays so (`workspace/assistant-screen-view.md`).
- Pinegrap AI gets the tool `fill_screen`: a list of key and value. Offered as `look_at_screen` is: the asker's own talk in the panel's Assistant column, the switch on.
- The server keeps only keys of the last look; never a field the watch does not read, a file field, or a screen marked `data-pg-secret="screen"`. The fill is an answer part of `ws_talk_extras()`, as the canvas's steps are.
- The column writes each value through the field's own setter (`pg_fields.js`, the editor's `setData`, `input` and `change` events), marks it as `pg_ai_fields.js` marks a written field, and never presses or submits anything.
- Under the answer: the card "Filled 12 fields on this screen", the fields by their labels with old and new value, "Undo" (one step, the old values back). A value the field refused is listed as not filled.
- Another screen open than the one looked at: nothing is written, the card says so.
- The tool's text: fill when the person asks for this screen's fields; a record made without the screen is a proposal card.

## AA15 (M): the Add Product and Edit Product screen
- Every field of the form `#pg_pb_form` has a key the fill reaches: groups and categories as chips, pictures by file id, allowed zones.
- Variants: the fill gives the axes with their options and a row a variant (price, stock, SKU, barcode); `assets/js/product_builder.js` draws them through its own functions (`renderMatrix()`, `collectVariants()`), never by writing `variants_json`.
- First act: list the screen's fields beside AA10-AA13's kind fields; a field the screen has and the kind lacks is added to its step's PR or named here.
- Screen check: a variant product filled from one sentence, saved by hand, opened on the site.

## AA16 (S): Claude's half in the panel's talk
- `GET /workspace/claude/requests/{id}/screen` answers the keys, types and choices; `POST …/answer` takes `fill` as `fill_screen` does, through the same check. The talk's brief names it while the switch is on.

## AA17 (M): the screen over MCP
- Owner (2026-12-23): wanted if a road exists. Two routes, both MCP tools: `workspace.screen.get` (the look) and `workspace.screen.fill`.
- Only a person's own connection, only that person's screen, only while their switch is on and the column open; the answer says why when it cannot.
- Architect (2026-12-23): a permission of its own (`screen`), off in every consent preset, since a screen shows more than a connection's other permissions cover.
- Architect (2026-12-23): a fill from outside the talk waits in the column as the card "Claude has 12 fields for this screen" with "Fill" and "Dismiss", since nobody asked in that column.
- The column asks the server while idle too: on the panel's own poll if it has one (first act: find it), else every 10 s, only with the switch on and the tab in front.
- No road to a screen whose column is shut, to the Workspace talk or to the Studio.

## What do the four share?
- Look and labels from the Design examples screen; `lang()` for every text; `data-pg-secret` on anything new that shows a secret.
- Tests: the reader's and the check's pure parts (`tests/assistant_screen_reader_test.php` is the model). Screen check on a sandbox in every step.
- Memory: `workspace/assistant-screen-view.md`, `assistant-screen-look.md` and a new `assistant-screen-fill.md`.

Related: docs/memory/plans/assistant-actions.md, docs/memory/workspace/assistant-screen-look.md
