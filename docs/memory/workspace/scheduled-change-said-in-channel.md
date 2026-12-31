---
name: scheduled-change-said-in-channel
description: What a change applied at its scheduled time, or by a flow's change box, had to say stands under its line in the channel, each reader by their own right; the bell gets a general line
module: assistant_panel
---

## Where is what a scheduled change had to say read?
- Under its line in the channel, as on a card, each sentence by the reader's own right ([[workspace-change-said-by-right]]). Architect (2026-12-31, channel message 13999): read from the same record by the same function, never put into the message's text; who lacks the right reads one general line.
- Whose rights the change was written with (the action's creator, the flow's owner) reads all of it. In a person's own talk with an assistant it stands under the line there too.
- Before #23980 the Site Log alone had it.

## Where is it kept?
- `includes/workspace/change_said_line.php`, loaded by `ws_scheduled_change()` and by who draws the line. `ws_change_said_line_keep()` writes an applied row of `ws_ai_changes` with no request (`request_id` and `message_id` 0), its `decision_message_id` the line; `snapshot`: `said`, `said_for`, `scheduled` (the action's name). A write that said nothing writes no row.
- `ws_change_said_lines_map()` gives a page of messages its lines (`said` of the payload, one query, only where a locked decision is among them); `besideNode()` in `workspace.js` draws them.
- An account's other ways in are among them, unless the line itself says them (the person's own talk).

## Who is told?
- That person, in the bell: inbox kind `change_said`, "A change you set up was applied", and that the details are under its line; one unread line a channel, read by opening the channel. The bell, the e-mail and the device's notice carry no sentence.

## What do the other doors give?
- Search, export, pins, forwards, notes, the API and MCP read the message's text, where no sentence stands. A shared channel's guest page draws no `said`. `GET /workspace/changes` leaves such a row out, as the record drawer's.
- An application without the scope reads the line in the words of a scheduled action (`ws_change_unnamed_text()` asks `scheduled`); an erasure of the record rewrites the line the same way and empties the row.
- The decision timeline takes such a row for no assistant's proposal (`ws_timeline_claude_changes()`).
- A discussion's decision has its copy in the channel without the sentences; they stand on the decision itself.

## What of a flow's box without a channel?
- Its own result keeps the sentences for who may change the flow. What it hands on, `{{node.<id>.text}}`, `{{result}}` and `{{source_result}}`, leaves them out, so a post, an e-mail or a notice made of it holds none: `own` of `ws_scheduled_change()`, `data.told.own` (characters) in the box's result.

## What was tried? (sandbox, confirmed 1, 2026-12-31)
- A due action that cancelled an order whose buyer stays in a contact group: its creator and a manager read the sentence, a role 3 person the general line, also with the orders and contacts rights, as they read only the contact groups they manage.
- A flow started by hand with a change box and a post of `{{node.c.text}}`.

Tests: `tests/workspace_scheduled_change_said_line_test.php`.

Related: docs/memory/workspace/workspace-change-said-by-right.md, docs/memory/workspace/workspace-channel-told-changes.md, docs/memory/workspace/workspace-flows-outputs.md
