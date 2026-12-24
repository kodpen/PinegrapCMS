---
name: chat-select-many
description: Panel chat's "Select" mode (#19141): several conversations picked, then closed or deleted together; who is left out and named, the time limit of a request, the chat page and the Workspace list
---

## How are many chats cleared at once?
- "Select conversations" in the head of the chat page's list and of the Workspace list's "Site visitors" turns the rows into ticks, with "Select all shown", the number picked, Close, Delete and Done. Nothing closes by itself (Architect, 2026-12-24). Before, sixty junk chats were opened and deleted one by one.
- "Select all shown" takes the rows the search leaves; a row the person may not manage has its tick off. In the Workspace list the bar has its own search field and the rows show time and last words, which its usual rows do not.
- One question with the number, what cannot be undone, and how many are talks with people who have an account.

## What is left out, and how is it said?
- Reasons (`pg_chat_many()` in `chat.php`): `new` (a line that is not a system line after the one the row showed when it was ticked), `present` (somebody is there), `denied`, `closed`, `gone`. The first three are named, ten at most, then "and 4 more"; the others are counted. A left-out one loses its tick: ticking it again is the answer "this one too".
- `present` = `pg_chat_in_use()`: the other side's `*_last_seen` within 60 seconds, a typing mark, or a colleague in a site chat. The staff side has one mark for everybody, so `pg_chat_poll()` keeps the viewer's own last opening in the session (`chat_open_at`). A colleague who only reads while the viewer has the same chat open too cannot be told apart; their typing and their answer are seen.
- A single Close or Delete from the open talk asks nothing of this: the person is looking at it.

## How does a run end on a slow server?
- `chat_close_many` / `chat_delete_many` take `items: [{id, seen}]`, 500 at most (the list's own limit), and work for 10 seconds (`PG_CHAT_MANY_SECONDS`); what was not reached comes back as `rest` and the script sends it again. The session is let go first, so the open talk goes on.
- Each conversation goes through `pg_chat_close()` / `pg_chat_delete()`, in its own transaction on its locked row; whatever one learns to do, many do too. In a delete the files go before the commit: a run cut there leaves the chat listed and a second Delete finishes it.
- A lost answer keeps the ticks and says to press again; those done already are then counted as "No longer there".

## What follows a run?
- The list, the menu row's count and the bell are asked at once; the window event `pg-chat-many` (`{kind, ids}`) empties or closes the open talk. Other panels follow with their own 15 s (list) and 60 s (count).
- `workspace_side.js` draws its list anew when a count moves: the chat's box is moved, so its focus is read before and given back after.

## What stays open?
- No filter for "open", "without an answer" or a day: junk and a waiting customer are both open and unanswered, so none tells them apart; the search by words does. The list holds the 50 newest and every unread one: after a run the next ones come in.

Tests: `tests/chat_select_many_test.php`. Related: docs/memory/ui/chat-page.md, docs/memory/ui/chat-window-close-delete-ai.md, docs/memory/ui/many-rows-one-action-hunt.md, docs/memory/waf/day-of-bots-hunt.md
