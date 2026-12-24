---
name: mail-away-hunt
description: Bug hunt of "I am away" (mail_away.php): what was fixed (stand-in chain, disabled stand-in, two plans), what read clean, what is left open
---

## What was fixed?
- A stand-in who is away too got the conversation, and nobody answered it. Now `ws_mail_away_chain()` passes it along to the first stand-in who is not away (at most 10 steps).
- When the chain reaches nobody who is not away (every stand-in away, the last one's account disabled or off the team, a loop A↔B, more than 10 steps), the conversation stays with the person it was given to. Before, it went to the last away person the chain reached: A away → B away → C disabled gave it to B.
- Architect (2026-12-19, agent channel note 39): when the chain reaches nobody, the person it was given to (A) keeps it; it never goes to an away person in the middle of the chain. Giving by hand and the API (`ws_mail_conversation_check()`) and the "Give it to" rule read the one function `ws_mail_away_stand_in()`; no second copy of the rule. Built by #16902.
- Step `ws_mail_away_stand_in_next()`: 0 the person is not away (holds it), the usable stand-in, or -1 away with none usable.
- A stand-in whose account was disabled still got conversations: `ws_rights()` reads only the role and `excluded`, so a disabled account stays a "member". `ws_mail_away_stand_in_next()` asks `ws_is_team_member()` as well.
- Two saves at once (the drawer twice, the drawer and the API) could both read no plan and both make one, leaving two "Away" plans on My calendar. `ws_mail_away_write()` now holds a per-person `GET_LOCK` named `pg_ws_mail_away_<md5 of DATABASE():user id>` (#16775). The database is in the name since #16809: GET_LOCK names are server-wide, so before it user 1 of two sites on one MySQL server waited on each other up to 5 s and then saved without the lock.
- Tests: `tests/workspace_mail_away_hunt_test.php`.

## What read clean?
- Days: first after last, a past range, the last day inclusive in the person's zone, a person with no zone (the site's), an old zone name, 2026-02-30, the 366-day limit.
- The answer: once per sender (`from_email` is lowercased at ingest and kept as `to_list`), never to a forged sender; lists, automatic mail, no-reply and bounce addresses stop at the loop gate or `ws_mail_auto_reply_allowed()`; a mail of another of the site's boxes carries the site mark and `Auto-Submitted`. The memory resets at the new range's first day; the text goes through `ws_mail_reply_body()` and is threaded with `ws_mail_reply_headers()`.
- Save: `_save_check` refusals are `lang()`; clearing ends a running range's plan yesterday (`mail-away-stand-in-told.md`); the person edits only their own range (drawer and team devices API session).

## What is left open?
- A plain sender address with İ/ı is refused by `FILTER_VALIDATE_EMAIL` and gets no answer at all (no wrong answer).
- Giving a conversation by hand to a disabled account directly is refused nowhere in `ws_mail_conversation_check()` (mail_status.php, not this area): the same `member` gap.
- The "Away" plan's all-day days use the site's zone (personal_plans.php), not the person's.
