---
name: bug-hunt-areas-visitor-chat
description: Bug hunt of the site visitor chat (2026-12-01): the bubble and the panel's chat page with two browsers on a sandbox; the five faults fixed, what was read clean, what was left
---

## Which area was hunted?
- The site bubble (`chat_site.src.js` and its hand-kept `chat_site.min.js`, the site half of `chat.php`: send, poll, attach, identity, render) and the panel's chat page for visitors (`assets/js/chat_backend.src.js`, `pg_chat_conversation_list()`, `pg_chat_send()`, `pg_chat_poll()`, `pg_chat_close()`).
- Direct messages between team members were left out (moved to the Workspace by CD1-CD5).

## What did the hunt's PR fix?
- A message written by the other side between a poll and a send was never shown: the send's answer moved the poll cursor past it, and the sender saw it ticked as seen. A send or upload answer now draws its line without moving the cursor; the poll skips a drawn id and puts a late line in id order (both scripts, `tests/chat_late_message_test.php`).
- A closed talk showed two notes in the open bubble ("Conversation closed." and "This conversation is closed."); the poll that drew the server's line now asks for the button only.
- The offline notice showed twice after the first message (yellow strip and the thread's line); the strip gives way while the thread shows it (`tests/chat_site_notes_test.php`).
- The operator's offline e-mail linked `welcome.php`; it links `conversations.php?chat=N` (`tests/chat_offline_mail_test.php`).
- The talk's back arrow showed at 1440 px: the later `.pg-chat-head-btn` rule outweighed its hide (`tests/chat_page_back_test.php`).

## Where is chat_site.min.js patched, and what trap is in it?
- By hand, as `core/important-files-and-js-twins.md` says. Inside the minified appendMessages (`Se`) the strings' short name `i` is the row and `a` the message: reach the strings another way (the offline strip `C` holds the same words).

## What was read clean?
- Ownership of a visitor's talk (session id, member id), the token check, the rate limit, the captcha gate, attachment limits, the identity save, the adopt-on-sign-in, the badge count with the window shut, push recipients, close and delete rights.
- On the sandbox, two browsers at 1440 and 390 px, light and dark: open, send, answer, image upload, identity, offline, close, new chat, reload.

## What was left?
- A list row keeps its unread dot until the 15 s refresh after the talk is opened; the talk marks read only while the tab has focus. A lag, not changed.
- Typing the name and then the e-mail fast: the name's save answer can fold the identity row while the e-mail field is still in use; both are saved.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/ui/chat-page.md
