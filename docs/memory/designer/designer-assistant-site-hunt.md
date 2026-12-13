---
name: designer-assistant-site-hunt
description: Bug hunt of the designer Assistant's whole-site request and proposal sets (2026-12-12): Take all back newest first, the held card's words, what read clean, issues #15289, #15297
---

## What was fixed?
- Take all back ran a set oldest first. A page that took two proposals of one set (the API takes more than one a page) holds the second on top of the first, so the older found the page "saved again" and stayed applied until a second press. `pg_design_ai_set_order()` now runs a revert newest first; Apply all keeps the order they were made in.
- A held card read "Open in another editor: applies when it is free" and list_pages told the model "it is applied when the page is free". Nothing applies a pending proposal once its page is free: the person presses Apply again. Now "apply it once it is free" and "it can be applied once the page is free".

## What was left as an issue?
- #15289: Apply all with two pending proposals for the page on the canvas applies only the last one there (`setAction()` in `designer_ai.js`, the Studio's Assistant tab, held by another hunt).
- #15297: at 390 px a set card's Open the page / Apply / Dismiss row does not wrap and the third button runs past the card (`.sd-ai-prop-btns` in `style_designer.css`).

## What read clean?
- `pg_design_ai_tool_run()` for a site request: page and component places, read-first rule, the 30 read and 20 changed limits, the open-page note; the state's place keys survive the JSON round trip.
- `pg_design_ai_site_find()`, `pg_design_ai_find_in_tree()` (the limit at a page boundary, Turkish capitals), `pg_design_ai_site_list()`.
- `pg_design_ai_store_proposals()` and the left-out pages; `pg_design_ai_apply_to_page()`, `pg_design_ai_revert()`, `pg_design_ai_write_component()` (same steps as the editor's `update`), the page cache's writing sub-actions.
- The API: `GET /design/search` with and without `request`, `set` / `request_id` on page proposals, `api_design_set_has_room()`, Claude's routine lines for a site request; "Go on" of a site request from another page.

## What was not changed on purpose?
- The site prompt line "the change waits until they are done" stays: it is under the prompt hash of `tests/agent_guide_designer_test.php` and does not promise an apply by itself.
