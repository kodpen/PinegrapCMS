---
name: bug-hunt-areas-api-direct
description: Bug hunt of direct messages in the API (2026-12-08): a line deleted for me shown as last_message, fixed; issues #14470 (inbox mark and counts), #14471 (file group unread)
---

## Which area was it?
- Direct messages in the external API: `includes/workspace/api_direct.php` (`GET`/`POST /workspace/directs`, `GET /workspace/directs/people`, `ws_api_direct_inbox_rows()`), read against `direct.php`, `access.php`, `api_sync.php`, `api_inbox.php` (`api/api-workspace-directs.md`).

## What was fixed?
- `GET /workspace/directs` and the sync's `directs` showed as `last_message` the words and file of a line the person had taken away with "Delete for me" in the panel. The line now comes with `deleted` true and no `text` or `file_name` (`ws_api_direct_line()`, pure; `ws_api_direct_lines()` reads `ws_message_hidden_ids()`), as the sync names a line hidden since. Test: `tests/workspace_api_direct_test.php`.

## What became an issue?
- #14470: `POST /workspace/inbox/read` with `all` from an OAuth connection marks the person's direct-message inbox lines read (it passes `ws_api_person_only()`), and `inbox_unread` of the sync and `unread` of that answer count those lines for a key or a connection (`api_inbox.php`, `api_sync.php`, read-only for this hunt).
- #14471: `ws_directs_for()` counts each file of a group as an unread line; channels count a group once (`ws_file_group_counted_sql()`, `direct.php`).

## What was read and found clean?
- The person-only gate of the three routes (a key and an OAuth connection get 403, no MCP tool), `ws_api_direct_reads_open()` per route, the open's checks before the dry run, refusals while off and for a person not of the team, the inbox rows kept per caller (list, `changed_since`, `/{id}`), the sync's `directs` only for the person's own session and a direct `channel_id` `gone` for anybody else, channel lists, timeline, calendar and name checks leaving `direct` out.

## What was left, and why?
- `person.last_seen` is empty in a `GET /workspace/directs` row (`ws_person_brief()` carries no last seen); only `/workspace/directs/people` fills it. The list's description does not promise it and the panel's list shows none: not changed.
