---
name: chat-window-send-and-unread
description: Panel chat send rules (body check before the row, 2000-character limit), header button names and sizes, close confirmation, closed tag, the unread count beside a talk
---

## When is a panel conversation row written?
- `pg_chat_send()` runs `pg_chat_check_body()` and `pg_chat_rate_limited()` first, and only then creates the `chat_conversations` row of a draft (`conversation_id = 0`). A refused first message (empty, too long, too fast) used to leave an empty row in both people's lists until `pg_chat_cleanup_empty()` removed it five minutes later (#5960).
- `pg_chat_check_body()` treats anything but a string or a number as empty, so an array body is refused instead of printing a PHP warning and saving "Array". `pg_chat_site_send()` uses the same check.
- `pg_chat_conversation_list()` lists only rows with `last_message_id > 0`.

## Where is the 2000-character limit?
- `pg_chat_max_length()` in `chat.php`; the chat page's config carries it as `max_length`, the composer sets it as `textarea.maxLength` and shows "Characters left" in the last 100 characters. The error text names the limit (#5965).

## How are the header icon buttons drawn?
- Back, contact/user edit links, close and delete carry `.pg-chat-head-btn`: at least 24x24 px, 32x32 px on a phone, and an `aria-label`; the list head's bell and "+" are look A's `pg-icon-button`. The bell has `aria-pressed` for its state; the unread count is the main menu's row, "Chat" or the Workspace's (`chat-page.md`). Emoji tabs take their names from `STR.emoji_groups`, in the order of `EMOJI` (#5961, #5962).

## What happens on a closed conversation?
- Closing asks first (`confirmClose()`, like `confirmDelete()`): it cannot be undone. A closed conversation has no close button and carries a "Closed" chip in the list. List rows carry `peer.username`, so the header shows `@username` wherever the conversation is opened from (#5962, #5963).

## Does the count move while a conversation is open?
- Yes. The list beside the talk refreshes every `POLL.list` (15) seconds and hands its `unread` to `window.pgChatUnread()` (backend.src.js), which redraws the menu row's count, the title's "(n)" and the phone's menu dot (#5964, page since #12558).

## What happens when a reply or a file gets no answer?
- It is asked for once more by itself, and the person is told when there is still none; before #22872 nothing was said. The text stays in the box; for a file or a recording "Try again?" is asked, as a recording cannot be picked again.
- Sent again it is the same message (`sentOnce()` in `chat_backend.src.js`, `workspace/panel-write-sent-again.md`): before, a reply whose answer alone was lost reached the customer twice.
