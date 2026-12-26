---
name: decisions-made-schema-130
description: Decisions made, schema part 130 (2026-12-26, owner's word, architect's column): ws_poll_votes.app_id and its wider primary key, so an agent's vote is the application's own
---

## Where are the rules and the other parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-schema-129.md`.

## Where is an agent's vote kept? (architect, 2026-12-26, for the owner's word in `decisions-made-product-406.md`)
- `ws_poll_votes.app_id INT UNSIGNED NOT NULL DEFAULT 0`: the application that voted, 0 a person's vote; an agent's row has `user_id` 0. The primary key becomes `(poll_id, option_id, user_id, guest_id, app_id)` and `idx_voter` `(poll_id, user_id, app_id)`: since 2026.4.5 the key holds `guest_id`, every guest's row has `user_id` 0, and a key without it would drop a second guest's vote.
- Not chosen: a table of its own for agents' votes (every count would read two tables); the agent's vote stored under its application's owner (it would be that person's vote, which the rule forbids).
- The table came with 2026.4.4, a released version: one step of the open version adds the column, reads the key's columns and changes the key only where `app_id` is missing (as the step of 2026.4.5 does), run twice on a database with guests' votes and a closed anonymous poll.
- No `app_name` column: a gone application's vote reads "Application", as its messages do; keeping the names of gone applications would be one decision for messages, notes and votes together. The step takes the next free number at its merge.
- The owner asked for the feature; the column is the architect's and was told to him the same day.
