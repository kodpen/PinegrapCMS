---
name: workspace-app-record-names
description: An application reads a record's name in any Workspace text (tags, decisions, search, briefs, webhooks) with the scope that reads the record: ws_viewer_scoped(), ws_rows_as_read()
---

## What is the rule?
- Architect (2026-12-25, `workflow/decisions-made-product-372.md`): everything that gives an application a name asks the one list, `ws_change_named_kinds()` (`workspace-change-scopes.md`). Without the scope it gets kind and number ("Contact #12"), no detail, state or address. A tag in `body` stays as written.
- The Workspace's own things (people, channels, messages, notes) are read with workspace:read. A task is read with tasks:read, in a tag as everywhere (`workspace-api-tasks-scope.md`).

## How does a text follow it?
- The reader carries the scopes: `ws_viewer_scoped($viewer, $scopes)` puts `record_scopes` on it, and `ws_refs_resolve()` ends by them, so every text made with that reader follows. A person's reader has no such key and nothing changes for them.
- `ws_api_viewer()` is such a reader. A person an API route reads for (the asker of a request, a channel's asker) goes through `ws_api_reader()`; an agent's brief through the key's scopes; a webhook (`workspace.app.mentioned`, `workspace.app.command`) and an agent's answered question through `ws_viewer_of_app()`.
- A new API read uses `ws_api_viewer()` or `ws_api_reader()`, never `ws_viewer()` alone.

## And a decision, which holds names as words?
- Rows of messages are given through `ws_rows_as_read($viewer, $rows)` (refs.php) right after they are read, before their tags are resolved. It writes the locked decision of a change again without name or value; the stored text is never touched.
- A proposal's decision is found by its change (`ws_change_told_by()`), others by `ws_change_told_beside()`: a scheduled action's by its run (`ws_scheduled_runs.message_id`, only while the action was not edited since), the record drawer's by its row in `ws_ai_changes` (request 0, same channel, writer and record, in the minute before).
- One that cannot be traced says "A record was changed." when it holds quotation marks or a second line; a sentence of tags and counts stays. An approval's result and a talk with an assistant stay.

## What does a search match?
- The words the answer gives: `ws_timeline()` and `ws_message_readable_rows()` keep a row found by its stored words only if `ws_change_scoped_found()` finds them in the given ones, and read on until the page is full.

## What stays on a person's side?
- An edit made by an application moves the highlights by the text the team reads (`ws_highlights_remap()`). A highlight whose quote is not in the application's text is left out of its answer.

## Tests?
- `tests/workspace_app_record_names_test.php`: every tag kind, both kinds of decision, the searches, the readers.

Related: workspace-change-scopes.md, tags-neutral-in-shared-texts.md, workspace-api-overview.md
