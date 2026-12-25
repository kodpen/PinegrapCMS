---
name: workspace-flows-channel-select
description: A flow box's channel select with no channel to choose says why; a page that shows a record beside its list is not offered to "Read the records of a list" (#20047)
---

## What does a channel select say with no channel to choose?
- `channelChoice()`: the reason in the place of the select where the box needs a channel (post, check-in, approval, mention, the question of an MCP or a change box), under it where the box goes on without one (task, summary, task e-mail), nothing where "any channel" is an answer (event, join, condition). An assistant's job has it by `channelNone()`.
- The Problems list says it for post, check-in, approval, mention and a channel's task e-mail; not for a post of a flow somebody starts by joining a channel (`ws_flow_node_choice()`). What is wrong with a chosen channel each box says itself.

## Why is a page with a list not offered to "Read the records of a list"?
- It shows a single record too: `pg_sw_page_form_feed_widget()` gives the record view's feed first, so publishing refused the page although it was offered (#20047). `ws_flow_records_pages_beside()` finds such pages; a chosen one keeps its name with the reason. A record view of a form without an RSS field leaves the feed to the list, and that page is offered.

Tests: `tests/workspace_flow_box_lists_test.php`.

Related: docs/memory/workspace/workspace-flows-box-lists.md, docs/memory/workspace/workspace-flows-records-window.md
