---
name: channel-table-card-sync
description: How a channel Data table's card keeps in step with its table: ws_wtable_card_touch() on each change, a deleted message, the lock of "Show in the channel", the card line kept on an edit
---

## What touches the card?
- `ws_wtable_card_touch()` touches the card's message on a row added, changed, moved, deleted or restored from the bin, a column change, a rename, a move to another channel or out of it (`ws_wtable_home_set()`), the bin, a restore and the final delete: the next sync draws it again, no message is written.
- A deleted message (`ws_message_delete()`) drops its refs and clears the column (`ws_wtable_card_message_deleted()`); the table stays in Data.

## Can two presses of "Show in the channel" make two cards?
- No. `ws_wtable_card_post()` runs its check and the write under a `GET_LOCK` of the table and reads the table again inside it; the second press gets `card_exists` (409).

## Does an edit of the card message's words lose the card?
- No. `ws_message_edit()` writes the message's `ws_refs` lines again from the new words plus its `wtable_card` line (`ws_wtable_card_edit_tokens()`), so a card whose table is deleted for good still says "This table was deleted.".

Related: docs/memory/workspace/channel-table-card.md, docs/memory/workspace/channel-table-card-hunt.md
