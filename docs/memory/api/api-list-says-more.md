---
name: api-list-says-more
description: A cut list of the API and MCP says has_more true (#24332): which lists got a cursor, which go on another way or have no next page; tools_find's cursor, a poll's not_kept, a page's access
---

## What does a list that was cut say?
- Architect (2027-01-01, ruling 14657): no list says it has ended when it was cut. `page.has_more` is true whenever records beyond the answer exist; before, `api_ok_list()` took it from the cursor alone, so a list without one answered `has_more: false` at its limit.
- `next_cursor` is a string when the rest is read on with `cursor`. It is null beside `has_more: true` when the list goes on with another value or has no next page.
- A client loops on `next_cursor`, never on `has_more` alone. With `has_more: true` and no cursor it goes on as the route describes (`since_id`, `before_id`, `next_since_id`) or narrows the filters. The guide (`start`, "Every call"), the console's Paging text and the MCP server's opening instructions say so.

## How is a new list written?
- `includes/api/list_order.php`: `api_list_after_sql($params, $descending, $id_column, $column)` is the condition after the call's cursor, `api_list_page_next($rows, $limit, $descending, $id, $value)` takes off the row read past the page and gives the cursor. Read `LIMIT` + 1. Declare the `cursor` parameter.
- A list that can have no cursor passes `$cut` (the last parameter of `api_ok_list()`), known by one record read past the limit.

## Which lists got a cursor in #24332?
- By id: approvals, channel files (300 a page), share links (400), blocked senders (500), requests waiting for Claude and for an agent (50; a cursor belongs to its status order), translation jobs (50), design proposals (50).
- By a moment or day and the id: discussions, direct messages (200), deleted tasks, deleted table rows (200), task notes (the newest 500, then the 500 before), task time (500), signed-in devices (100). A channel's or the general memory's index by offset (500).
- `GET /workspace/tasks` names its next page on every call; `cursor=first` still works.

## Which say it without a cursor?
- Go on with another value: a channel's messages (`since_id`, `before_id`, `changed_since` with `since_id`), the inbox with `changed_since` (`next_since_id`, `workspace/workspace-api-sync-inbox.md`).
- No next page: `workspace.records.search`, `workspace.search`, `workspace.screens.find`, `workspace.blocks.list`, `workspace.post_homes.list`, scheduled messages, `reports.top_content` (raise `limit`), and at 1,000 rows flows, own plans, people to write to, shared note groups.
- The record search may say `has_more: true` on exactly ten hits of a kind it does not count: "there may be more". A search of every kind reads three of each and takes two (`ws_ref_search()`), so it says so only when a kind has a third or the answer is full.

## Why may a page of messages hold more than limit?
- A group of files comes whole. With `since_id` the page was cut at `limit` before; cut inside a group begun earlier it ended before `since_id`, and a client going on from the last id read it for ever.

## What else answers what it left out?
- `tools_find` (`mcp_compact.php`): `total`, `more` and `next_cursor`; a cursor is good for the same words and area only, else `invalid_cursor` (`mcp-compact-list.md`).
- `POST /workspace/channels/{id}/polls`: `not_kept`, in the 201 answer and the dry run, a list of `field` and `reason` for `anonymous` and `closes_at` sent to an agent question; empty when all was taken.
- `GET /pages`: `access`, the words of the folders' answer, worked out on the folder tree at the read (one query for the list), on a single page too. The filter `access` turns into folder ids in the query (`api_page_access_sql()`), so paging and `include_count` hold.
