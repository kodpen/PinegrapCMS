---
name: visitor-chat-week-hunt
description: Bug hunt of a shop's visitor chat over a week (2026-12-28): a colleague's name, an answer closed unseen, later messages told, the reader's language; what read clean, what was left
module: chat_requests
---

## Whose name stands over an answer in a site chat?
- The person's who wrote it. On the staff side `pg_chat_messages_payload()` (`chat.php`) gives a colleague's line `sender_name`; `lineAuthor()` in `chat_backend.src.js` draws it. A signed-in customer is given no staff names there.
- Before, when an administrator answered in the operator's place, the operator read that answer under the visitor's name.

## What if staff answer and close before the visitor looks?
- The chat stays the visitor's until they open the window: `pg_chat_site_closed_answer()` keeps it for the bubble's count, the bootstrap and the page; opening shows the answer, the closing line and "Start New Chat", and marks it read. The closing line alone keeps nothing.
- Before, the next page forgot the chat, and on an open page the count stayed empty: the answer was never seen.

## When is the operator told of a message written while they are away?
- The first line of a chat, and a later one when the staff had read everything before it (`pg_chat_site_alert_due()`): the thread's offline line, the bell line and the "Email the operator…" mail. A visitor who writes on and on rings once. A file or picture counts as a line.
- Before, only the first line of a chat rang; a customer who came back the next day to the same open chat told nobody.
- A signed-in member's talk (`channel` backend) sends no such mail, only the device notice: Site Settings says members write from their own list.

## In which language are the chat's own lines?
- "Conversation closed." and the offline sentence are stored in English and read in the reader's language (`pg_chat_own_line()`). Lines stored before stay in the language of who caused them.

## What else was fixed?
- The dashboard's Site chat card called a message left while offline "Answered": it now reads the last line a person wrote (`pg_dashboard_v2_chat_lasts()`).
- A signed-in member read the closing twice, once above the whole talk; an answer for a talk left on a slow line was drawn into the next one (`memberPoll()`).
- A person's erasure and the "Site chats" rule left the bell line that quotes the visitor (`_pg_privacy_erase_apply_chat_conversations()`).

## What read clean?
- Limits per session and address, the firewall's allowance for polling, the visitor's page and address on the panel's head, "Make a support request", export and erasure of the talks and their files, a talk taken over by the account that signs in.

## What was left?
- No assistant answers visitors: `plans/visitor-ai-assistant.md`. No opening hours, away or holiday setting: "online" is the operator's panel being open.
- The staff side has one read cursor: an administrator who opens a chat marks it read for the operator too.
- A visitor on another device, or after the browser's session ended, starts a new chat; an answer is not mailed to the address they left ("Make a support request" is the way).
- A file is 5 MB at most, a phone's picture included.

Tests: `tests/visitor_chat_week_test.php`.

Related: docs/memory/workspace/chat-requests-hunt.md, docs/memory/ui/site-chat-operator-gone.md, docs/memory/ui/dashboard-v2-chats-card.md
