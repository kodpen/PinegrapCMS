---
name: keeper-watch-permission
description: The yellow line beside the Site keeper's watch duties (site_keeper_lacking.php): what the chosen assistant's application lacks, "Give the permission" and who may press it
---

## What if a watch duty may not read something?
- "Watch the site" and "Watch security" read with the application of the keeper's assistant: Pinegrap AI's, or a model assistant's own. It is made without `system:read` and `site_log:read` (`api_assistant_scopes_left_out()`), so once the duty is picked a line names what the chosen assistant cannot read and the permission by its label (`site_keeper_lacking.php`). Symptom before: the line told of Pinegrap AI's application whichever assistant was chosen.
- "Give the permission" on that line gives it after a confirm, through `pg_assistant_permission_give()` (`assistant-permission-card.md`), to a person who may give it; anybody else reads who does. The permissions are the duty's (`ws_keeper_ready_scopes()`), never the request's. The line says that the application keeps them outside the duty too.
- `ws_keeper_lacking_plan_html()` draws the same lines for a plan, above the duties of the step "Permission" (`ws_keeper_allow_html()`).
- `ws_keeper_ready_tokens()` (`site_keeper_ready.php`): a row a duty, the least a run of it is reckoned with (`site-keeper-ceilings.md`).
- `ws_keeper_ready_watches()` holds which kinds of `ws_watch_kinds()` each duty looks at: a kind added to a duty's text is added there.

Tests: `tests/site_keeper_screen_test.php`, `tests/assistant_permission_card_test.php`.

Related: docs/memory/workspace/keeper-setup-screen.md, docs/memory/workspace/assistant-permission-card.md, docs/memory/workspace/keeper-security-duty.md
