---
name: application-access-row-state
description: The state an Application Access row shows (Active, Disabled, Expired, Not in use, Owner unavailable): api_app_state(), its order, the Summary, a key's owner
---

## Which states can a row show?
- `api_app_state($app, $now, $served_id)` (`includes/api/app_access.php`, pure, tests/api_app_access_test.php) gives one of: `expired`, `off`, `unused`, `owner`, `on`, checked in that order.
- The list's pill, the window's head pill, its General tab's "Status" card and the Summary counts all read it (`$state_faces` in `api_settings.php`): Active, Disabled, Expired, Not in use, Owner unavailable.
- Summary shows "Owner unavailable" (like "Not in use") only when at least one row has it.

## When is a row "Owner unavailable"?
- An active, unexpired key (`kind` server) whose owner account is disabled (`user_disabled_at`) or deleted (the LEFT JOIN gives a NULL username).
- `auth.php` refuses every call of such a key: a disabled owner answers 401 like a wrong key, a deleted one 403 `owner_unavailable`. Before #14548 the screen listed it as Active and counted it so; the operator saw only failing calls.
- A team devices or OAuth application calls as the person who signs in, so its owner is never looked at.
- A switched-off or expired row keeps saying Disabled or Expired; the owner is the last reason.

## What goes out to a row that is "Owner unavailable"?
- Nothing, as to a switched-off application (architect 2026-12-23): no event is queued, a queued one is dropped at send time, and it is left out of mentions, the app commands and the @ picker. `api_app_hooks_blocked()` gives the reason (`gone`, `expired`, `off`, `owner`) from `api_app_state()`, so the screen and the webhook engine cannot disagree; every query that asks it reads the columns of `api_app_state_columns()`.
- Nothing is replayed: with the account enabled again, the next event goes out.
- The window says it under General and on each subscription of the Events tab; Send again and Send a sample are refused with the reason.

## Does the state change who may edit the row?
- No: `api_app_row_locked()` still reads the owner's role (`application-access-keys.md`); a disabled administrator's key stays locked for a Manager.

Related: docs/memory/api/application-access-keys.md, docs/memory/api/external-api-authorization.md
