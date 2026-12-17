---
name: notifications-hunt
description: Bug hunt of Workspace notifications (2026-12-17): an edited direct message kept the other person's line, an agent's edit rang as its owner; what read clean, what was left
---

## What was fixed?
- A direct message whose writer edited out the other person's @tag deleted that person's unread line (bell and banner gone; the row's count stayed). A line of a direct message tells the other person whatever it says (`ws_direct_notice_tokens()`), so `ws_message_edit()` now weighs the old and the new text through it, as `ws_message_send()` does.
- An agent's edit that added a mention (`ws_message_edit(..., $as_app)`, from the API and interact.php) rang with app id 0: the bell said "<owner> mentioned you" for the agent's words, and the application's owner, newly mentioned, was never told. It now passes `$as_app`, as the send does.
- Tests: `tests/workspace_message_edit_mentions_test.php`, red first.

## What read clean?
- `ws_notify()`: one unread line per kind and ids; quiet hours and the chat delay; the push is described when it is sent (`ws_push_pending()`, `ws_inbox_describe()`), so an edited message shows its new words and a deleted one, a lost channel or a disabled account sends nothing (`ws_push_still_relevant()`).
- The bell hides a line its reader can no longer see (`pg_notification_ws_line_open()`); the stored title is not shown.
- Mentions: notify "Never" silences all but @herkes, a guest or a reader who may not read the channel gets nothing, nobody is told of their own words (`ws_mention_line_due()`); task notes and approvals leave the writer out.
- Counts: channel, discussion and direct message counts leave out one's own, deleted and system lines alike; `ws_notice_count()`'s cache is read once per request, after any read.
- Mark as unread: `ws_channel_unread_mark()` moves the mark back; the screen holds it (`heldUnread`) until the channel is opened again or written in.

## What was left?
- A guest's message tells every member of the room whose notify is not "Never", "Only when I am mentioned" too (`ws_guest_send()`); whether that choice should silence it is a product question.
- Mark as unread on one's own last message moves the mark but no count shows it, as one's own lines are never counted.
- There is no e-mail digest of missed Workspace messages; the daily digest is Pinegrap AI's post (`workspace-daily-digest-ai.md`).
