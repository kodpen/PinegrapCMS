---
name: assistant-old-address-redirect
description: How an assistant sends an old address of the 404 log on to a page (report not_found searched by address, kind redirect), and which tool finds a kind search_records does not
---

## "Send the old address on to this page" is answered with "it cannot be done"?
- The kind `redirect` takes the id of an address of the report `not_found` (action update, field page). Nothing said so, `search_records` and `propose_change` sent the model to each other, and the report did not mark its rows as read, so the right id was refused as a guess too (#22389, PR #22390).
- Now the kind's `hint` and `guide`, the report's line and the tool group `report` say it, and `ws_report_ai_read()` marks each address as `redirect:<id>` (`ws_ai_seen_record()`).

## How is one address found in the 404 log?
- `read_report` with `not_found` and `search`: a part of the address, with or without a leading slash, or a full address. It is the route's `q` (`GET /seo/not-found`), read as the 404 log screen reads its search (`pg_not_found_log_condition()`).
- With `search` and no period the whole log is read (90 days); a period given is kept, and the answer says from which day it read.
- The answer lists 30 addresses and says when there are more, and to search for more of the address.
- None found: the note says to tell the person that it is not in the log, and to name the 404 log screen; never that no redirect can be made.

## Which tool finds a kind that search_records does not read?
- One table, `ws_ai_kind_finders()` (`ai_everyday_words.php`), a row a kind without a tag; a kind with a tag is found under its tag. The refusal of a guessed id and of `search_records`, `read_record` name it.
- It is told only to who may change the kind (`ws_change_allowed()`): anyone else gets the plain refusal.
- A new kind without a tag that no search finds is added there, or `tests/workspace_ai_kind_finders_test.php` fails.
- The tool it names must note the ids it gives (`ws_ai_seen_record()`; for `read_module` in `ws_ai_pk_seen()`), or the right id is refused as a guess. The same test holds each kind to what notes it, and fails for one that names nothing.

## In a flow's job?
- The same kind, report, marks and refusals: `ws_assist_reading_run()` runs `ws_report_ai_read()`, and the job's search and proposal go through `ws_ai_tool_run()` and `ws_ai_propose_refusal()`. The box needs the area Redirects.

Related: docs/memory/workspace/workspace-ai-read-report.md, docs/memory/workspace/workspace-flows-assist-upkeep.md, docs/memory/platform/not-found-log-screen.md
