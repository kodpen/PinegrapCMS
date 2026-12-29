---
name: dashboard-v2-keeper-strip
description: The Site keeper's strip at the foot of the new dashboard's greeting card: its forms, who sees it, what it reads and what it costs
---

## Where is it drawn, and by what?
- `includes/dashboard/v2/keeper_strip.php`, called once at the end of `pg_dashboard_v2_greeting()`: the last part of the greeting card, under a line. Style: `.pg-dash-keeper*` in `pg_dash.src.css`.
- The file is loaded for role 0 alone. It draws nothing where the workspace is off or the keeper is not offered (`ws_site_keeper_offered()`).
- It reads the keeper's state with the keeper's own functions and writes nothing; its one button leads to `site_keeper.php`, where the acts are.

## What are its forms?
- Running: pill "Running"; the jobs run today, the changes made, what waits for the person, the next wake; the day's use as a bar; "Open it" (Aç).
- Paused: a grey pill "Paused", the sentence of the keeper screen's band, the day's use, "Open it". There is no button that lets it go on: that act has its confirmation on the keeper's screen.
- Not set up: what it does and "Set up the Site keeper". This is a keeper never set up, one that ended, and one whose set-up stopped before anything was allowed (`ws_keeper_permission()['allowed']` is null).
- A day whose share cannot be read (`from` is `unread`) has no bar: an empty or a full one would be a false figure.

## Why is "Open it" the button and not "Open"?
"Open" is translated as the state (Açık). The act is a key of its own, "Open it" (Aç).

## Why does a running keeper show no next wake?
Its assistant may not work (`ws_site_keeper_assistant_refusal()`: off, or its test not passed), its duties are paused, or no wake is set. The reason stands on the keeper's screen.

## What does it cost?
- Measured on a sandbox (12 loads each, PR #23538): not offered 1 query more (the licence row that tells it), not set up 2, paused 5, running with 2 duties 21 and 3 ms, with 20 duties 38 and 10 ms (confirmed 1, 2026-12-29).
- What grows is `ws_site_keeper_next_wakes()`: one query for each live duty, at most 20 (`WS_KEEPER_DUTIES_MAX`).

## What holds it?
`tests/dashboard_v2_keeper_test.php`: nothing asked for the others, the forms, one button, no bar on an unread day, its place in the card.
