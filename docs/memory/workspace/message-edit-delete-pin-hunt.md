---
name: message-edit-delete-pin-hunt
description: Bug hunt of a Workspace message's edit, delete and the channel's pinned message (pins.php, messages.php, the panel actions, the API): the six faults fixed in PR #15344 and what read clean
---

## What was fixed (PR #15344)?
- Panel pin actions: pinning the pinned message wrote a second "pinned a message" line; Take the pin off and the pin bar's cross acted on whatever was pinned now, so a newer pin the screen had not drawn was taken off or closed unseen. `ws_pin_change_due()` / `ws_pin_close_due()` (pure); `ws_pin` takes `shown`, `ws_pin_hide` takes `message_id`, as the API's routes already behaved.
- An edit that takes a mention out deletes the unread `mention` lines of the people it dropped (`ws_message_mention_people()`, `ws_message_mentions_dropped()`, pure; a person, a department's people, @herkes the room's members). A read line stays.
- A delete for everyone takes every inbox line about the message (`ws_message_deleted_inbox_where()`: all kinds but `mail_held`), not the mention lines alone: a read receipt's reminder stayed counted.
- `ws_inbox_delete()` takes the lines' bell rows (`pg_notification_delete()`): a bell row whose line was gone was drawn from its kept title, unread. Rows orphaned before the fix stay until the person deletes them.
- `ws_message_edit_check()` refuses a message of an earlier version and a copy of a discussion's decision (`ws_thread_copies_map()`); `ws_message_delete_check()` refuses an earlier version and a message deleted already (a second delete moved `deleted_at` and so its trace). The panel's actions reached them; the API's `ws_api_message_or_404()` already refused the first and last.
- A channel template read the bare `pinned_message_id`: with the pinned message deleted it said the pin was kept and wrote none. It reads `ws_channel_pinned_message()`.

## What read clean?
- Who may: edit only one's own (`ws_message_is_own()`, an agent's application its own), delete one's own, staff (role under 3) anyone's person or guest message, a locked decision only staff; pin whoever may post, not in a discussion or an archived channel. No time limit on either.
- An edit keeps highlights (`ws_highlights_remap()`), checklist ticks, refs, the link preview, the agents' hold (`agent-edit-hold.md`); tells only the newly mentioned, by person and not by tag (`ws_message_mentions_told()`, #24276); a saved unchanged text writes nothing.
- The pin follows edits and deletes on other screens through the sync's JSON compare; a deleted pinned message shows no pin (`ws_channel_pinned_message()`); a new version of the conversation clears the pin (`eras.php`).
- The API routes (`PATCH`/`DELETE messages/{id}`, `POST …/pin`, `…/pin/close`): dry runs, refusals, no line for what already is.
- Screen at 1440 and 390 px, light and dark: pin bar with the longest unbroken word cut with "…", edited mark, system lines; no console error.

## What is not there?
- No edit history: a message carries only `edited_at` ("edited" and its time). Adding one is a feature, not a fault.
