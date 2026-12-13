---
name: designer-assistant-site-set
description: The set of a site request to the designer Assistant (SW2): one proposal a page, 20 pages, pg_design_ai_set / set_apply / set_revert answering per page, the open page, the guard against self-apply
---

## What is a set?
- The proposals one request made (`design_proposals.request_id`), one a page or shared component (`designer-assistant-site-component.md`); no column of its own. `pg_design_ai_proposal_in_set()` is `request_id > 0`.
- A site request's page tools take `page_id`; `pg_design_ai_tool_run()` adds each call to its page's entry in the conversation state, so the calls of one page add up to one proposal.
- `pg_design_ai_store_proposals()` groups them for a site request (`pg_design_ai_group_pages()`, order of first change) and runs `pg_design_ai_proposal_create()` once a page. A page that no longer fits is left out and named at the end of the answer; the others are kept.

## How many pages?
- `PG_DESIGN_AI_SITE_PAGES` 20 pages changed a request. A 21st page is refused by `pg_design_ai_site_change_limit()` in words ending "Say in your answer …"; a page already changed may take more calls.

## What about a page somebody has open?
- It is proposed all the same; the tool answer carries a `note`. Applying it waits: `pg_design_ai_write_page()` answers `code` `held` and the proposal stays pending.

## How is a set reviewed and applied?
- `pg_design_ai_set($request_id, $viewer)`: each proposal presented, plus `changes` (count of operations) and `held` (pending on a page open now).
- `pg_design_ai_set_apply()` runs `pg_design_ai_apply_to_page()` on each pending proposal; `pg_design_ai_set_revert()` runs `pg_design_ai_revert()` on each applied to the page, newest first (`pg_design_ai_set_order()`). Each page answers `outcome`: applied / reverted, held, stale (no longer fits), changed (saved since, revert), refused, failed, unchanged (not in a state the action takes). Never all or nothing: `pg_design_ai_set_run()`.
- Apply and revert answer a `code` beside `error` for this.
- The editor's door: `designer` sub_actions `ai_set`, `ai_set_apply`, `ai_set_revert` with `request_id` (`pg_design_ai_panel()`). The panel draws it in SW3.

## Who applies?
- The person who asked, as with one proposal. An application never applies a proposal of a set itself: `pg_design_ai_app_apply_refusal()` answers `proposal_not_yours` (`api/design-proposal-apply.md`).

## Where are the tests?
- `tests/designer_ai_set_test.php`: grouping, the limit, the per-page answers with a stand-in runner, `held`, the guard.
