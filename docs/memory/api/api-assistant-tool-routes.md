---
name: api-assistant-tool-routes
description: The routes that give an application what only Pinegrap AI could do: records searched by words, a panel screen found, a post's homes and a draft, its own message changed, deleted or pinned
---

## Which routes give an application Pinegrap AI's own tools?
- `includes/workspace/api_assistant_tools.php`, each an MCP tool: `GET /workspace/records` (`workspace.records.search`, search_records), `GET /workspace/screens` (`workspace.screens.find`, find_screen), `GET /workspace/post-homes` (`workspace.post_homes.list`, find_post_homes), `POST /workspace/post-drafts` (`workspace.post_drafts.create`, draft_post).
- One engine: the route runs the tool's own function. `ws_api_as_tool_caller()` sets `ws_ai_tool_caller()` for that run: the reader is `ws_api_viewer()` and the scopes are the request's, where the tool reads Pinegrap AI's application (`ws_ai_tool_app()`).

## Which records does a search answer?
- A kind only with the permission that reads it (`ws_api_records_scope()`), else 403 before anything is looked up. A new kind without one fails `tests/workspace_api_assistant_tools_test.php`.
- A kind whose lines name or are found by another kind's records asks for that one too (`ws_api_records_beside_scopes()`): a subscription `products:read`, a cart quote `customers:read`, a receipt `erp:read`, a gift card `gift_cards:read` (Pinegrap AI reads it with the write permission).
- `type=all` looks only among the kinds read (`$only` of `ws_ref_search()`), so another kind takes no place. A field of `details` that names a record of another kind goes without its permission (`ws_change_named_fields()`). A contact filtered by orders or money needs `orders:read`.
- A task, a channel, a note or a table row reached through a channel closed to the assistants is left out for every application (`ws_api_record_reached()`); a private channel is closed until its people open it. Claude's own application also needs the channel open to Claude.

## How is a post drafted?
- A home of a form needs `forms:write`, one of article pages `pages:write`; its number is below 0, so `home` is a body field, never a part of the address (a path takes digits alone).
- Symptom met: a rehearsal run inside a real call made that call answer as a dry run, since `api_dry_run_requested()` is read once a request. `ws_ai_posts_check()` therefore runs the form route only in a request that is a dry run; a real call meets the same refusals in `ws_ai_posts_save()`.

## Which messages may an application change, delete or pin?
- Only those it wrote (`ws_api_message_written_by()`): a key its application's, an OAuth connection those the same OAuth client wrote for the same person (`via_client_id`). The person's own words, another application's and another person's: 403.
- The keys of Claude and Pinegrap AI are refused: they act through the request that asked (`ws_ai_channel_act()`). A locked decision is deleted by no application.
- The channel's line names who pinned: a connection "… asked by <person>", a key by its name alone (`ws_api_writer_shown()`; a client names itself, so tag and Markdown signs go).
- A person who edited a connection's message in the panel leaves no mark of who edited, so the connection may still change it.
- A note is deleted by a tool too (`workspace.notes.delete`): its owner's alone, a dry run first, `destructiveHint`.

Related: docs/memory/workspace/pinegrap-ai-parity-two-way.md, docs/memory/api/api-mcp-no-tool-routes.md, docs/memory/workspace/workspace-api-callers.md
