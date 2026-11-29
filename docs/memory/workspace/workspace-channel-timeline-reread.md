---
name: workspace-channel-timeline-reread
description: The conversation timeline read again: the message shown kept by id (timelineKeep()), the read token, the total without the reader's hidden messages (bug hunt channel-customer)
---

## Which message does the strip show after a read?
- The same message. A strip keeps its place (`view.at`, the keyboard's step and the card's message) as an index into the read's items; each read carries it over by message id with the pure `timelineKeep()`: the same id, else the nearest message before it, else the first.
- Why: a conversation over 600 messages keeps only its newest (`WS_CONVERSATION_TIMELINE_MAX`), so every new message cut the oldest off and moved each index down; a deleted message moved the ones after it. The card open on a message jumped to the next one on the live read, and the arrows stepped from the wrong place (bug hunt channel-customer, 2026-11-29).

## Can an old read overwrite a newer one?
- No. Each `read()` takes a token (`cache.token`); its answer or failure changes nothing once another read started (another channel) or `forget()` ran (Clear conversation). Before, a failed read of the channel left behind cleared the newer read's promise, and a read on its way when the conversation was cleared drew the old conversation.
- Switching channel also drops a pending "read once more" (`cache.again`) of the channel left.

## When does Channel info say "The newest N of M messages"?
- Only when the strip is really cut. `total` leaves out the messages the reader deleted for themselves among those read (`ws_conversation_timeline_total()`, pure, never under the messages drawn).
- Why: a short conversation with one such message counted it in `total` and read as cut ("The newest 8 of 10 messages") with every message on the strip.

## How is it tested?
- `tests/workspace_conversation_timeline_test.php`: `test_workspace_conversation_timeline_js_keep` (node) and `test_workspace_conversation_timeline_total_without_hidden`.

Related: docs/memory/workspace/workspace-channel-timeline.md, docs/memory/workspace/workspace-channel-timeline-card.md
