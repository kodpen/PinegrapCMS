---
name: bug-hunt-areas-api-small-routes-activity
description: The bug hunt in the API's Mark all as read, Remove preview and GET /workspace/agent-instructions, and the Activity tab's repository part (2026-12-08): read clean, nothing fixed
---

## Which area was it?
- Area `api-small-routes-activity`: `includes/workspace/api_read_all.php`, `api_link_preview.php`, `api_agent_instructions.php`, `channel_activity_repo.php` and their tests.
- Read beside them, not changed: `ws_read_all()` and `ws_read_all_marks()` (`channels.php`), `ws_link_preview_can_remove()` / `ws_link_preview_remove()` (`link_preview.php`), `ws_api_own_words_only()` and `ws_api_message_or_404()` (`api_resources.php`).
- Also read: `ws_api_agent_caller()`, `agent_instructions.php`, `pg_github_line()`, `pg_github_line_read()`, `pg_github_day_counts()` (`includes/fn/github_links.php`), `drawRepository()` in `workspace_channel_activity.js`, and the router's path match (`api_route_pattern()`).

## What was fixed?
- Nothing: no fault a user meets was found.

## What was checked and read clean?
- Mark all as read: refused with 403 for an application key and an OAuth connection before the dry run; `marked` counts only channels that pass `ws_can_read_channel()`; `read-all` cannot be taken for a channel id, since `{id}` matches digits only.
- Remove preview: 404 for a deleted or unreadable message, 422 in an earlier version, 403 for anyone but the writer, and for every message while Link previews is switched off, the same rule as `link_preview.can_remove`. The answer shows `link_preview` null after the removal.
- Agent instructions: only an active application agent with its own key; a paused one is told where it is paused; the answer's fields match `WorkspaceAgentInstructions` (`php tools/check_api_schema.php` OK).
- Repository part: only the GitHub application's messages count, not deleted ones, since local midnight (`init.php` sets the site's time zone for the API too), within the newest 5,000. Every line shape `pg_github_line()` writes reads back, including a missing branch or commit and a label named `ci` or `pr`. With more than one link no line links to a guessed pull request. Links out take `https://` only.
- Tests run: `read_all`, `link_preview`, `agent_instructions`, `channel_activity`, `github_links`: all pass.

## What was left, and why?
- Lines written before a conversation was cleared today still count in today's numbers. That is no fault: the pull requests and checks still happened today.
- Mark all as read leaves the notices of an archived channel unread, as `workspace-menu-unread.md` describes.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/workspace/workspace-api-own-marks.md, docs/memory/workspace/channel-activity-tab.md, docs/memory/api/api-github-channel-lines-read.md
