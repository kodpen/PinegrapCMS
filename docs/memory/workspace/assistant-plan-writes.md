---
name: assistant-plan-writes
description: Pinegrap AI proposes a plan item changed or deleted, and the asker's own status and quiet hours only in their own talk (PP5g plans part); checks, permissions, what is left out
---

## What can Pinegrap AI write here?
- Through `propose_change`, as kinds of `ws_change_types()` in `includes/workspace/ai_plan_kinds.php` (joined through `ws_ai_wk_kinds()`), applied by the person who asked with the functions the Site API's routes call:
- `plan_item` update and delete (`ws_ai_pk_plan_write()`: `ws_event_save()`, `ws_event_delete()`); its create is in `ai_ws_kinds.php` (`pinegrap-ai-workspace-writes-more.md`).
- `own_status` create: `kind` (a status, or `clear`), `note`, `end`, `until` (stands instead of `end`): `ws_person_status_save()`. `until` is a time in the person's zone; one with an offset or Z is the moment meant, turned into that zone, and the card shows only what will be set (`ws_ai_pk_status_sent()`, #22659).
- `own_quiet_hours` create: `hours` as `22:00-07:00` or `off`, `off_days` (kept as it is when left out): `ws_quiet_hours_save()`.

## How is a plan item changed?
- Its id is one `read_module` plan_items gave (`ws_ai_pk_seen()` marks it). Who may change one: `ws_can_edit_event()` (`leave-corrected-and-told.md`).
- What the change does not name stays (`ws_ai_pk_plan_data()`); it may name the people, scope, department, customer and video call: `assistant-plan-items-for-people.md`. A start moved without an end keeps the length; a time given to a whole-day item gives it times; leave and holidays take no time.
- A change made in the meantime is found, as the days and times are compared (`ws_ai_pk_record_of()`). A new item may be undone now, as the kind has a delete.

## Why are status and quiet hours only in the own talk?
- They are the person's own. `ws_ai_pk_place_refusal()` refuses them for a channel, a note, a task or a flow job, and the assistant says where it is done: the own talk, `/mystatus` or Status in the account menu, Quiet hours in a channel's info.
- They are a create with no id, so no proposal names another person or shows what they have set.
- The writers write only from a card of the person's own talk (`ws_ai_pk_applied_in_talk()` reads the change in hand). No application proposes them (`ws_proposal_closed_change()`), and no flow sets them (`ws_scheduled_change_skipped()`).

## Which are asked every time?
- A plan item's delete. The rest are `may` in `ws_talk_leave_kinds()`: they tell nobody and are set again as easily.

## Which permission does it ask?
- plan_item tasks:read and tasks:write; the own kinds workspace:read and workspace:write (`ws_ai_pk_scopes()`).

## What is left out on purpose?
- The meeting link (the short link and its setting, not a plan item's call) and the delete of a person's own plan: `ws_ai_parity()` names each `left_out:<file>`. A plan of their own is added and changed by the kind `own_plan`: `assistant-own-plan-writes.md`.

## What is checked when it is proposed?
- `ws_change_check()` asks `ws_ai_pk_check()`, and `ws_changes_input()` refuses the own kinds outside the person's own talk, for Claude too. The card names a status, its end and a plan item's kind in their screens' words (`ws_change_enum_label()`). PR #17566.

Related: assistant-own-plan-writes.md, assistant-note-writes.md, pinegrap-ai-parity-writes.md, person-status.md, docs/memory/plans/pinegrap-ai-claude-parity-steps-7.md
