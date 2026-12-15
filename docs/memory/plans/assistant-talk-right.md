---
name: assistant-talk-right
description: Plan assistant-talk, step AT10 in detail: the right "May use assistants" on the user screens, the one function every place asks, what a person with it off meets in each place
priority: 6
---

## What is the right?
- Sheet 4, boards C and D (`assistant-talk-drawing.md`). Owner (2026-12-14): one switch a person, on by default, no daily limit for a person (`workflow/decisions-made-product-234.md`). Its column is AT1's (`workflow/decisions-made-schema-67.md`).
- One function answers for every place: `ws_user_may_use_assistants($user_id)`, built by AT1 (`includes/workspace/access.php`). This step checks what it says before the migration step has run and keeps the sign-in query from naming the column (`core/permission-columns.md`).
- It runs beside AT4a: in the panel it changes `pg_panel_ask_shown()` alone. The docked column, the Workspace's group and the talk there ask the same function in the steps that build them; the screen check covers the places that stand when this step runs.
- It is not a right that lets somebody into the panel: the role-3 ladder files are not touched.

## Where is it drawn?
- On Add User, Edit User and Import Users, through `pg_user_permission_ui()` (`ui/user-permission-rows.md`): a row "May use assistants" with the sentence "Ask the site's assistants in the panel, the Studio, the Artifact Canvas and the Workspace."
- It stands apart from the role's rights, so it is drawn for every role, an Administrator's too: a role that holds every right can still have the assistants switched off.
- A new person gets it on. Import Users reads a column for it and takes an empty cell as on.
- Whoever may edit the person may change it; AT11's table changes the same value.

## What does a person with it off meet?
- Board D. The panel: no button in the top bar, no item in the account menu, no docked column; the dashboard's Assistant card keeps the digest and draws no field.
- The Workspace: no group "Assistants". A message that names an assistant is sent as written; under it a quiet line only they see says "Assistants are switched off for your account, so Pinegrap AI was not asked." No request is queued.
- The Studio's Assistant tab and the Artifact Canvas's: the tab stays, and a note stands in place of the writing box: "Assistants are switched off for your account. An administrator can switch them on." Earlier lines are not listed.
- The talk's gates (AT1) refuse read and post, so no other road shows or feeds the talk.
- Not gated by it: what runs without the person asking (a flow's "Complete with an assistant" box, a repeating task) and an application's key.

## What must not be skipped?
- Search first: every place that draws or answers an assistant for a person: `pg_panel_ask_shown()`, the talk's gates, `ws_message_ask_assistants()`, `pg_design_ai_ask()` and the tab's state, the dashboard card, the Workspace's list read. Each asks the one function.
- Switched off while a request of theirs runs: it finishes; the next line is refused.
- The three screens' POST handlers compare the switch's exact value (`core/permission-columns.md`).
- If the Site API's user resource lists rights (`tools/check_api_schema.php`), it gains this one, read only for a key that may read users.
- `tests/assistant_right_test.php`: yes before the migration; each place's refusal; the import's empty cell; an Administrator switched off.
- `core/assistant-right.md` is written; `core/permission-columns.md` gains its line.

## Screen check?
- Light and dark at 1440 and 390 px: the row on Edit User, on and off, for a Manager and an Administrator; then signed in as the person with it off: the top bar, the dashboard card, the Workspace's list, a channel naming's quiet line, the Studio tab's note.
