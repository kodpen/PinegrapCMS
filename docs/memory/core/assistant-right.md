---
name: assistant-right
description: The right "May use assistants" (user.use_assistants): the one function every place asks, its row on the user screens, the import column, what a person with it off meets in each place
---

## What is it?
- Owner (2026-12-14): one switch a person, on by default, no daily limit for a person (`workflow/decisions-made-product-234.md`). Column `user.use_assistants`, TINYINT, default 1, added by step 11.0.323 (`workspace/assistant-talk-server.md`).
- It stands apart from the role's rights: an Administrator can be switched off too. It lets nobody into the panel, so the role-3 ladder files do not ask it (`permission-columns.md`).

## Which function answers?
- `ws_user_may_use_assistants($user)` in `includes/workspace/access.php`, which the panel frame loads without the Workspace module. It takes a user id or a user row. Every place asks it; no place reads the column itself.
- Before the column exists: yes for everybody. A row carrying `use_assistants` (`validate_user()`'s) is read without a query and its answer kept for the id; otherwise one query a person and request. Id 0 is no.
- The sign-in path (`includes/authentication.php`) never names the column.

## Where is it drawn and saved?
- Add User, Edit User, Import Users: `pg_user_permission_ui()` returns the row under `assistants` when the screen passes `'assistants' => <stored value or null>`; `pg_user_form_rights_cards()` prints it in a card of its own, "Assistants", after the rights cards, so it shows for every role (`ui/user-permission-rows.md`).
- The row posts `use_assistants` = `'1'` and the marker `use_assistants_drawn`. `pg_user_create()` and `pg_user_update()` write the column only when the marker came and compare the exact `'1'`; a write without the marker (the Site API) keeps the stored value, a create takes the default, on.
- Site Settings › Assistants and agents › Use by person: the switch beside each team member, saved at once through the same `pg_user_permission_assistants_sql('set', …)` (`workspace/assistant-use-by-person.md`).
- Import Users: a heading `use_assistants` (also "May use assistants", "assistants", "asistanlar") is read for each row and is no contact field. Yes/no words (English, Turkish) decide; an empty cell follows the screen's switch.
- Site API: `permissions.use_assistants` is read for a key that may read users, on before the column exists; a write with it is refused as "not offered".

## What does a person with it off meet?
- Panel: `pg_assistant_panel_offered()` says no, so no top bar button and no account menu row. The docked Assistant column asks the same function first, with the `validate_user()` row (`pg_assistant_panel_shown()`), so a screen asks no query for the right.
- Channels: `ws_message_ask_assistants()` skips Claude and Pinegrap AI (no request queued, no discussion follow); the answer carries `off`, the line "Assistants are switched off for your account, so Pinegrap AI was not asked." for the writer alone. MCP aliases and registry agents are not this switch's.
- Studio Assistant tab: `ai_state` answers `switched_off` with the note "Assistants are switched off for your account. An administrator can switch them on." (`ws_assistants_off_note()`), no requests, marks or "Show earlier"; the tab hides the writing box and the scope row. `ai_ask`, `ai_earlier`, `ai_compress` are refused.
- Dashboard Assistant card: the digest and waiting proposals stay; no talk field, no job box, no "Ask about it"; the job box's place holds the note (`pg_dashboard_v2_ai_switched_off()`).
- The talk: its gates (`ws_talk_can_read()`) refuse read and post.
- Write with AI: `pg_ai_write_user_may()` asks it first, so no button is drawn (alt text and the composer's rewrite included) and `ai_write` refuses with the note, Pinegrap AI and the browser's model alike; no note beside fields; marks stay (#15957).
- Switched off while a request runs: it finishes; the next ask is refused.
- Not gated: what runs without the person asking (a flow's "Complete with an assistant", a repeating task) and an application's key.
