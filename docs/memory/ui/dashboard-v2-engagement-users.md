---
name: dashboard-v2-engagement-users
description: The Users part of the new dashboard's Online Engagement card: who is listed, the one read once a minute, the rows and the count, the Start Chat button
---

## What is asked?
- Owner (2026-11-29, message 15991): the users not online, with their last-seen time, at most 5-6. A part of the card (`dashboard-v2-card-parts.md`), on from the start; switched off in the card's settings under "Parts".
- The last block of the card in both states: the kicker "Users" with "N online" at its end (online or away, in the good tone; "30+ online" when all 30 read were; nothing at zero), then at most 6 rows drawn with Team Pulse's `pgDash.avatar()` and `pgDash.item()`: the face with its presence ring, the name, under it "Online", "Away · 6 minutes ago" or the last seen (`get_relative_time()` plain text; the full date as the note's title). Nobody else ever signed in: "No other user has signed in yet."
- Who: the old widget 4's rule, `user_role >=` the reader's role (a role 2 reader never sees an administrator or a designer), site members too, signed in at least once, the reader left out. Newest `user_online_timestamp` first. Presence is `pg_chat_presence()` (online under 120 s, away under 1,200 s).
- The read: `pg_dashboard_v2_people($user)`, one query joining `user`, `contacts`, `files`, `LIMIT 30` (`PG_DASHBOARD_V2_PEOPLE_READ`), no e-mail address; rows and count by the pure `pg_dashboard_v2_people_pick()`. The column has no index, so the part reads at most once a minute (`every` 60) and never while it is off.
- The block is `.pg-dash-users` (title, count, chat classes `pg-dash-users-*`): `.pg-dash-people` is Team Pulse's row of faces, a flex row that would squeeze the list.
- "Start Chat" (`pg-icon-button`, `bi-chat-dots`, 44 px on a phone) calls `window.pgChatOpenWith(id)`; it is drawn only where `chat` is above zero (`pg_chat_enabled()` and `pg_chat_can_pair()`) and the function exists.

Pinned in `tests/dashboard_v2_people_test.php`. Related: docs/memory/ui/dashboard-v2-card-parts.md, docs/memory/ui/dashboard-v2-engagement-card.md
