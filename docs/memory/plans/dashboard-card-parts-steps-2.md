---
name: dashboard-card-parts-steps-2
description: Plan dashboard-card-parts, DP1 part two: the Users part of the Online Engagement card: who is listed, the one read, the rows, the chat button, where it breaks, tests, screen check
---

## Where is the plan?
- `dashboard-card-parts.md`; board P1 of the drawing. The parts mechanism: `dashboard-card-parts-steps.md`.

## DP1: who is listed?
- The old widget's rule (`includes/dashboard/widgets/widget_4.php` 152): users whose `user_role` is the reader's or below it, site members too, who have signed in at least once. The reader is left out.
- Newest `user_online_timestamp` first, which is online, then away, then offline by last seen. At most 6 rows.
- Presence is `pg_chat_presence()` (`chat.php` 556), the one rule the chat and the old widget use: online under 120 s, away under 1,200 s. No second copy of the two limits.

## DP1: how is it read?
- New `pg_dashboard_v2_people($user, $now)` in `cards/engagement.php`, called only while the part is on: one query, the old widget's join of `user`, `contacts` and `files`, with `user_online_timestamp > 0`, without the reader, `ORDER BY user.user_online_timestamp DESC LIMIT 30`.
- New pure `pg_dashboard_v2_people_pick($rows, $now, $most)`: the first 6 as rows, and the count of the 30 seen in the last 1,200 s ("30+" when all 30 were): the old widget's "Online Users".
- A row: `person` (`pg_dashboard_v2_person()`, `team.php` 28: name, initials, theme, photo, presence), `note` ("Online", "Away · 6 minutes ago", else the last seen from `get_relative_time()` as plain text), `title` (the full date and time) and `chat` (the user's id, or 0).
- `chat` is set only while `pg_chat_enabled()` and `pg_chat_can_pair()` allow the reader and that user. The name is the contact's first and last name, else the username; no e-mail address is sent.
- The table has no index on that column: the read sorts `user`. That is why the part reads once a minute (`every` 60) and why nothing reads it while the part is off.

## DP1: how is it drawn? (board P1)
- `pgDash.renderers.engagement` (`pg_dash_cards_visitors.js` 190), in both states of the card (somebody on the site, nobody), after everything it draws today: a kicker "Users" (`h3.pg-dash-rows-title`) with the count at its end ("3 online", in the look's good tone; nothing at zero), then the rows.
- A row is the dashboard's person row as Team Pulse draws it (`avatar()` and `item()` of `pg_dash_cards_team.js`, shared through `pgDash`, never copied): the face with its presence dot, the name, the note under it, and at the row's end the button "Start Chat" (`bi-chat-dots`) where `chat` is above zero.
- The button calls `window.pgChatOpenWith(id)` and is not drawn when that function is absent. The chat keeps that entry wherever it opens from.
- Nobody else has ever signed in: one quiet line "No other user has signed in yet." (`.pg-dash-item-none`).
- On a phone the button is a 44 px target.

## DP1: where does it break?
- A shop with many members: an administrator's six are the latest to sign in, mostly customers. That is the old widget's list; it is not narrowed to the team.
- A reader of role 2 never sees an administrator or a designer, online or not.
- The card's line in the gallery (`gallery.php`) names the users too.

## DP1: which tests and which check?
- Red first, `tests/dashboard_v2_people_test.php`: the order, six at most, never signed in left out, the count and "30+", the three notes, `chat` 0 for a pair that may not talk.
- Screen check on a sandbox, 1,440 and 390 px, light and dark: six users of three roles with last-seen times from now to a week ago; the part switched off and on in the settings, Save, reload; a role 2 reader; the chat button opens the chat with that user; with the chat off no button.
- Memory in the same PR: `ui/dashboard-v2-engagement-card.md`, `ui/dashboard-v2-edit-mode.md` (the "Parts" group, `parts` in an entry and in a request).

Related: docs/memory/plans/dashboard-card-parts.md, docs/memory/plans/dashboard-card-parts-steps.md, docs/memory/ui/dashboard-v2-engagement-card.md
