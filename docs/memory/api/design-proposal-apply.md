---
name: design-proposal-apply
description: POST /design/proposals/{id}/apply: an application applies its own words-only proposal; which ones, the 409 codes, the dry run, the activity line, taking it back
---

## What is it for?
- Plan agent-page-words, step PW3; owner poll 20 (`workflow/decisions-made-product-139.md`): a connected agent may finish its own change of a page's words. Every other proposal still waits for a designer.
- Route `design.proposals.apply`, scope `design:write`, dry run, answers `DesignProposal` (status `applied`, `applied_to` page).

## Which proposals may an application apply?
- `pg_design_ai_app_apply_refusal($row, $app_id, $owner_id)` in `includes/designer_ai.php`, '' when it may: the row's `app_id` is the caller's, `agent` is `app`, no `request_id` (a proposal of a request's set, `pg_design_ai_proposal_in_set()`, belongs to the person who asked; `designer/designer-assistant-site-set.md`), `requested_by` is the owner, `status` pending, and `pg_design_ai_ops_words_only()` holds.
- Words only: every operation is `replace_text`, or `update` whose keys are only `op`, `node` and `text`. Any other key (even an empty `classes`), and every other operation, is a layout change.
- And against the page as it is now, `pg_design_ai_ops_keep_markup()`: an update's text on a content element keeps the element's tags with their attributes, in order, as `pg_design_ai_clean_inline()` keeps them. A new or changed link, class or style, or a link taken away, is 409 `proposal_not_words` (#13135; before, a words-only update could put `<a href>`, `class` or `style` on the live page with no designer).
- The owner must still be a full designer (`api_design_designer_or_fail()`, 403 `forbidden`).

## What does it answer when it refuses?
- 404 for an unknown proposal and for one the caller does not read (`design-proposals-reader.md`). 409 `proposal_not_yours`, `proposal_not_words`, `proposal_closed`, `proposal_stale` (the operations no longer find their words on the page as it is now; the real call, not the dry run, marks the row stale through `pg_design_ai_mark_stale()`: before #13135 it stayed pending), `page_open_in_editor` (`api_design_page_free_or_fail()`).
- All 409s, so none is in `api_error_catalogue()` (`check_api_schema.php` exempts 409); the route's description names them.

## What does the dry run show?
- After every check: `would` applied, `detail.id`, `detail.page_id` and `detail.steps`, the operations' step lines against the page as it is now.
- The check is `pg_design_ai_apply_plan()`, the one a designer's Apply and its preview read (#15369, `designer/designer-assistant-apply-preview.md`): `held` answers `page_open_in_editor`, every other refusal `proposal_stale`.

## How is it written?
- Through `pg_design_ai_apply_to_page()` with the owner as the user, the session's username set to the owner's for the design save's log lines: one publish with revision source `ai`, `before_tree` and `after_hash` kept, `decided_by` the owner.
- Then an activity line "Page (…) had its words changed through the API by the application … (key …)." in the owner's name, and `page.updated` announced.

## How is it taken back?
- As any change applied to a page: the editor's History or `design.revisions.restore` puts the revision before back; `pg_design_ai_revert()` works for the owner while nobody has saved over it.

## Where are the tests?
- `tests/designer_ai_app_apply_test.php`: the words-only rule, the markup rule and each refusal. The route needs a database: the stale marking is checked in its source.

Related: docs/memory/api/design-replace-text.md, docs/memory/api/agent-guide-hints.md, docs/memory/workflow/decisions-made-product-139.md
