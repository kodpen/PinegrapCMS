---
name: workspace-daily-digest-hunt
description: Bug hunt of the Workspace daily digest (2026-12-19): typed @names pinged, the row read On while none came, held requests ran after a change, an archived channel refused Save
---

## What was fixed?
- A typed `@name` in Pinegrap AI's digest mentioned the person (or woke an agent's application): `ws_message_send()` turns a typed @name into `<@user:N>` / `<@app:N>` after `ws_digest_ai_text()` had cleaned the words. Its @ is now the full-width ＠, as `ws_approval_note_unmentioned()` does; every `<@…>` tag goes.
- The row "Daily digest" read "Every day at 08:00 · Pinegrap AI · #channel" while no digest came: the channel made private or closed to the writer, or the person it is asked for no longer a member (every request failed in `ws_ai_start()`). `ws_digest_problem()` gives `ws_digest_fold()` the reason: "{writer} may not be asked in #channel, so no digest is written." or "The person who switched the digest on is no longer a member: switch it off and on again." (pill "Not ready").
- A digest request held by the licence's daily tokens ran whatever the setting became: switched off, given to Claude or moved, it still posted in the old channel; with the channel archived the run spent its tokens before the answer was refused. `ws_digest_ai_start_refusal()` fails it before any token is spent: switched off or given to Claude, moved to another channel, or a channel nobody may write in (archived, closed to the owner and the asker).
- On in a channel since archived or deleted, the card's select posted "Choose a channel" and the pane's one Save was refused for every card. Posted 0 while on keeps the stored channel.
- Tests: `tests/workspace_digest_hunt_test.php`.

## What read clean?
- `ws_digest_seed()`: only an hour or only a channel gives off with the value kept; hour 0 is on; two first reads write once (`pg_config_text_claim()`); a deleted channel shows in the row's line.
- `ws_digest_normalize()` / `ws_digest_check()`: hour -1, 24, "8.5", empty refused when on; "08" is 8; unknown keys, a string hour, broken JSON fall to the defaults.
- `ws_digest_by()`, `ws_digest_changed()`; the save's administrator gate and token check; the row's and Claude's lines escape the channel name.
- `ws_digest_ai_due()` in the site's zone (`TIMEZONE` in init.php), hour 0, a request at 23:59 and a run at 00:01; Claude's summary and the digest are told apart by `agent`.
- Tools: only `ws_digest_ai_tool_names()` are offered and run; a topic whose tool is gone fails with its sentence. An unknown language is English. `<#channel:N>` of a private channel reads "Private channel" to a reader who may not read it.

## What was left?
- A failed digest is not asked again that day (Claude's summary tries again): a product choice, written in `workspace-daily-digest-ai.md`.
- `by` stays when its administrator was lowered in role (the digest reads with the narrower rights) or left (the row now says so; switching off and on is the way out): whether another administrator's Save should take it over is a product question.
