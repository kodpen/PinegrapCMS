---
name: designer-assistant-apply-preview
description: A proposal's After tree without writing (#15369): pg_design_ai_apply_plan() behind Apply, ai_preview / ai_preview_page and the API dry run; answer, refusal codes
---

## What is it for?
- Compare's After side for a proposal (#15369, `designer-proposal-compare.md`): the tree the server's own Apply would give, asked for without writing, so After is never built in the browser.

## Which function decides?
- `pg_design_ai_apply_plan($user, $row, $target)` in `includes/designer_ai.php` works out the apply and writes nothing. `pg_design_ai_apply_to_editor()`, `pg_design_ai_apply_to_page()`, the panel's previews and `POST /design/proposals/{id}/apply` (dry run and real call) all go through it, so a preview cannot differ from Apply.
- `$target` is read first: `pg_design_ai_apply_target_editor($tree_json, $details_json)` (the tab's tree and settings) or `pg_design_ai_apply_target_page($row)` (the page or shared component, its fields where the proposal has page details, whether a tab holds it). Reads only.
- Apply then writes what the plan gives: the editor marks the row applied; the page path writes the page or component, `details_before` and `details_after` and the row, or on `stale` marks the row stale with the plan's `stale` text.

## What do the panel actions answer?
- `ai_preview` (proposal_id, tree_json, details_json: the tab's page) and `ai_preview_page` (proposal_id: the saved page or component). Clean actions in `pg_page_cache_panel_sub_actions()`.
- Applies: `status` success, `outcome` `would_apply`, `unchanged` (same tree, no details, nothing placed), `tree`, `steps`, `dropped`, `removed`, `place`, `details` (`page`, `design` objects). `ai_preview_page` adds `before` (the page as saved) and `details_before`.
- Refused: `status` success, `outcome` the code, `message` Apply's own sentence.

## Which refusals, in which order?
- Both: not a full designer (`refused`), no proposal (`closed`). The panel's calls answer a proposal that is not there, or not open to the person, before the plan (`studio-assistant-calls.md`).
- Editor: closed, or applied to the page (`closed`); a shared component's change (`refused`); the tab's tree unreadable (`failed`); operations no longer fit (`stale`, with the operation's error in brackets; the row stays pending).
- Page: not the person who asked (`refused`), not pending (`closed`), page or component gone (`gone`), unreadable (`failed`), design details or a block to place (`refused`), a whole-page rewrite on a changed page (`stale`, kept as "page changed"), operations no longer fit (`stale`), somebody has the page open (`held`), a shared component that would hold itself (`refused`).

## What stays as it is?
- A preview never changes the proposal's status, error or steps; a stale verdict is kept only by the real Apply.
- The API's dry run keeps its answer (`would` applied, `detail.steps` from the plan) and its 409s: `held` still answers `page_open_in_editor`, every other refusal `proposal_stale` as before.

## Where are the tests?
- `tests/designer_ai_preview_test.php`: the same tree as the apply, the details before and after, nothing changes, each refusal of both paths, and (in the source) that Apply uses only the plan and the preview's path writes no row or file.

Related: docs/memory/designer/designer-assistant-overview.md, docs/memory/api/design-proposal-apply.md, docs/memory/designer/designer-compare-look-tab.md
