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
- Architect (2026-12-29): a paused keeper has a form of its own, here and in its settings row, and never reads "Set up the Site keeper"; the pause is the one it already had, nothing new.
- Not set up: what it does and "Set up the Site keeper". This is a keeper never set up, one that ended, and one whose set-up stopped before anything was allowed (`ws_keeper_permission()['allowed']` is null).
- A day whose share cannot be read (`from` is `unread`) has no bar: an empty or a full one would be a false figure.

## Why is "Open it" the button and not "Open"?
"Open" is translated as the state (Açık). The act is a key of its own, "Open it" (Aç).

## What does it say of a keeper that is on, but starts nothing?
- The pill "Running" turns amber and the day's line gives way to the reason the keeper screen's band gives, asked in the band's order: what its assistant lacks (`ws_keeper_running_lack()`), then why no duty starts (`ws_keeper_running_stop()`). The words are those functions' own, so the two screens cannot differ.
- Symptom before: a spent share, a paused assistant or one without its key read a green "Running", with a next wake, while the keeper's screen gave the reason.
- The next wake stands under the reason, as on the band, and is left out where the band leaves it out: an assistant that may not work (`ws_site_keeper_assistant_refusal()`), every duty paused, or no wake set.
- A paused keeper says only that it is paused.

## What does it cost?
- Measured on a sandbox (12 loads each, PR #23538): not offered 1 query more (the licence row that tells it), not set up 2, paused 5, running with 2 duties 21 and 3 ms, with 20 duties 38 and 10 ms (confirmed 1, 2026-12-29).
- The reason adds (PR #23623, 9 loads each, 3 duties): at work 5 queries (139 to 144 for the whole request), a spent share 1, a paused assistant or one without its key 1 fewer, as the day's figures are not read then; the time stayed within the noise. Not set up, and anybody but an administrator: none.
- What grows is `ws_site_keeper_next_wakes()`: one query for each live duty, at most 20 (`WS_KEEPER_DUTIES_MAX`).

## What holds it?
`tests/dashboard_v2_keeper_test.php`: nothing asked for the others, the forms, one button, no bar on an unread day, its place in the card.
