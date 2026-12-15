---
name: chat-last-seen-for-members
description: Who the chat gives a person's last seen time: a signed-in member (role 3) never a staff member's; presence stays; pg_chat_last_seen_shown() in chat.php
---

## Who is given a person's last seen time in the chat?
- Everyone but a signed-in member (role 3) looking at a staff account (role 0, 1 or 2). For that pair `last_seen` and `last_seen_exact` are sent empty; `presence` (online, away, offline) is still sent.
- Owner decision: `workflow/decisions-made-product-232.md` ("What does the site chat tell a member about staff?").

## Where is it applied?
- `pg_chat_last_seen_shown($viewer_role, $peer_role)` in `chat.php` (pure) gates both places that send a last seen: `pg_chat_user_brief()` (the online list, a conversation's peer, a new talk's peer) and the peer built in the conversation list.
- The panel chat (`chat_backend.src.js`) already draws nothing for an empty `last_seen`, so no script changed.
- Test: `tests/chat_staff_last_seen_test.php` (the rule, and that no `last_seen` is handed out without the gate).
