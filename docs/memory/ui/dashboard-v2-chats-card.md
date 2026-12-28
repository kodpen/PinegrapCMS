---
name: dashboard-v2-chats-card
description: New dashboard Site chat card (DG9): offered while site chat is on, the person's own chat list, waiting when the visitor wrote last, the wait and its tone, five rows, on the timed refresh list
---

## Where is it?
- Card id `chats`, title "Site chat", `bi-chat-dots`, category Visitors after Not found (404), width S, no period, no compare. Gallery line "Visitors waiting for an answer in the site chat, and for how long", sketch `chat`, NEW. In no preset. Plan step DG9 of `dashboard-card-gallery`.
- `includes/dashboard/v2/cards/chats.php` (`pg_dashboard_v2_card_chats()`, pure `pg_dashboard_v2_chats_view()`, `pg_dashboard_v2_chat_waiting()`, `pg_dashboard_v2_chat_wait()`), loads `chat.php` as `cards/engagement.php` does. Renderer `pgDash.renderers.chats` in `assets/js/pg_dash_cards_visitors.js` on the shop list (`pgDash.tagList`, `.pg-dash-chats`).
- On the timed refresh list (`pg_dashboard_v2_card_timing()['refresh']`): asked for again at the session's refresh time, so waits move on their own.

## Who is offered it?
- Gate `chats`, `pg_dashboard_v2_chats_gate(pg_chat_site_enabled())`: the chat on, its site switch on and an operator who can answer (`site-chat-operator-gone.md`). Site chat off: not offered.
- The chats are the person's own list, `pg_chat_conversation_list()` (its newest 50 and every open one they have not read, the chats addressed to them; role 0 every site chat), so nobody sees a chat the Chat screen does not show them.

## Which chat waits?
- Open site chats only (`channel = 'site'`, `status = 'open'`); a member's own chat started from the site, seen from their side, is left out.
- Waiting: the last line is the visitor's, `sender_kind = 'visitor'` or `'user'` by the member who started the chat (`initiator_user_id`). A staff answer is answered; the chat's own lines (the offline sentence) are passed over. One read joins each listed chat to the last message a person wrote (`pg_dashboard_v2_chat_lasts()`, at most the list's 500 ids).
- The wait counts from that last line: "Just now", "4 min", "2 h", "3 d"; warn tone from two minutes (`PG_DASHBOARD_V2_CHATS_WARN`).

## What does it show?
- Figure: the waiting count, "visitor(s) wait(s) for an answer".
- Five rows (`PG_DASHBOARD_V2_CHATS_ROWS`): waiting first, longest wait first, then answered by their last line. Text "<name or Visitor> on <page path>", under it the last line (120 characters); tag the wait or "Answered" (good). A row opens `conversations.php?chat=<id>`.
- Foot: "N open chat(s)" and "Chat" to `conversations.php`. Empty: "No open chats.".

## Tests?
- `tests/dashboard_v2_bookings_chats_cards_test.php` (entry, gate, refresh list, waiting rule, view and bound, the wait).

Related: docs/memory/ui/dashboard-v2-engagement-card.md, docs/memory/ui/dashboard-v2-bookings-card.md, docs/memory/core/privacy-rule-site-chats.md
