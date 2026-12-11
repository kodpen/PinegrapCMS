---
name: studio-assistant-details
description: Page details and design details as Assistant proposals (SA5): the operations page_details and design_details, their fields, how the Studio and the saved page apply them, the start rows, the B3 card
module: designer_ai_details
---

## What are the two operations?
- `page_details` and `design_details` in a proposal's `ops`, beside the tree operations (`pg_design_ai_op_names()`). They leave the tree as it is; `_pg_dai_op()` only checks them (`pg_design_ai_details_check()`) and writes the step `page_details: title, description`.
- Fields of `page_details`: `title`, `description` (one line, 255), `address` (the page's name, 100, no `? % + / \`), `search`, `keywords`, `sitemap`, `noindex`, `nofollow` (true / false), `meta_tags`. Of `design_details`: `name` (100) and `meta_tags`. Map to the page row's and the design form's keys: `pg_design_ai_details_fields()`.
- `meta_tags` is a list of `{name, content}` (or an object name => content), merged by name over what is there; an empty content takes a tag away; a reserved name (description, viewport) is refused.
- Pinegrap AI has the tools `page_details` and `design_details` (flat arguments, `pg_design_ai_tool_op()`); `read_page` of a whole page answers `details` and `design_details` as they are now. Claude and the API write the operations themselves (the guide's designer topic lists them).

## Who may propose and apply them?
- `pg_design_ai_details_refusal()` in `pg_design_ai_proposal_create()`: neither on a shared component; `design_details` only when the person who asked is a full designer (`pg_designer_is_full()`). Applying needs a designer already (`pg_design_ai_user_may()`).
- The start row "Design details" is drawn only when `aiBridge().full()`; a content-level user never has the tab at all today (`designer-assistant-tab.md`).

## How is a proposal with details applied in the Studio?
- Apply sends `details_json` (the open page's fields and the design's name and meta tags as the settings hold them, `aiBridge().details()`). `pg_design_ai_apply_to_editor()` answers `details` with only the values that change (`pg_design_ai_details_merge()`).
- `aiBridge().applyDetails()` writes them into the page object and its fields (`_pgLoadPageIntoFields()`), the design's name field (`#sd-style-name`, its input event moves the design menu) and `#sd-style-meta-tags`. The tab's Save writes them through `pg_designer_save_page()` and the design save, whose checks stay (a name in use is refused there).
- Ctrl+Z takes back the tree only; the toast says so ("Applied on screen, the details in the settings…").

## How is it applied to the saved page?
- `pg_design_ai_apply_to_page()` (a set's card, Apply all, the Workspace, the API) merges `page_details` over the stored row and hands them to `pg_design_ai_write_page()`, which saves them with the tree. The values before go to the proposal's `steps.details_before`; Take back writes them back with the tree.
- `design_details` is refused there ("This change has design details: open the page in the Page Design Studio and apply it there."): the design's row is written by the Studio's Save alone, which holds every field of it.

## What does the card show (board B3)?
- One page's proposal is a card: head "4 changes on Home" with `bi-file-earmark-diff`, a line a details operation ("Page details: title, description", the values under it), "Rewrites the whole page", the words it changes, then a foot with Apply filled and Dismiss quiet at the right (`drawProposal()`, CSS `.sd-ai-card`). A set's card shows the same details lines.
- The server's check line: `studio-assistant-check.md`. Not built yet: Compare, the browser check's line (SA8). Lines of a placed component and of replaced words: `studio-assistant-replace-place.md`.

## Where are the tests?
- `tests/designer_ai_details_test.php`: the check, refusals, the tree kept, the merge, the lines, the tools.

Related: docs/memory/designer/designer-assistant-tab.md, docs/memory/designer/studio-assistant-drawing.md, docs/memory/designer/designer-settings-modal-panes.md
