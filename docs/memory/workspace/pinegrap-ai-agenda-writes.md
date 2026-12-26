---
name: pinegrap-ai-agenda-writes
description: PP4c writes: a comment deleted, a form submission made or deleted, kinds calendar and booking (ai_agenda_kinds.php); rights, ids, the leave
---

## What do they add?
- `comment` (assist_upkeep.php) takes delete: the row, its uploaded file when no other comment holds it, its likes, its bell rows and a question's staff answers, as `DELETE /comments/{id}` does.
- `form` (changes.php, a submitted form) takes create and delete, checked and written by `ws_ai_agenda_form_check()` / `ws_ai_agenda_form_write()` in ai_agenda_kinds.php. A new one names `form_id` (the form's page), `answers` (text field name => text), `complete` and `contact_id` (`api/api-submission-for-the-customer.md`); a required field of another kind stops a completed one, and a Record rows field takes no row another record keeps.
- Its card shows the form by its name (`ws_ai_agenda_form_name()`).
- A new submission is written by the screen's `pg_submitted_form_create()` (no notification mail) and announced as `form.submitted`. A delete goes through `pg_submitted_form_delete()` with its files and comment thread.
- `calendar` (create, update, delete), in `includes/workspace/ai_agenda_kinds.php`: a name, unique across calendars; a delete only of an empty one (`pg_calendar_event_count()`), as `DELETE /calendars/{id}` refuses. Events stay the kind `calendar_event`.
- `booking` (create, update): a new one books a free start of the staff agenda (`pg_booking_agenda_free_slots()`) for service_id, staff_id, start_at, name, an e-mail address or a phone, and status, always named: confirmed (mails the customer) or requested; update moves status to confirmed, no_show, done or cancelled (with reason), as `POST /bookings/{id}/status` and `/cancel` offer the move now (`pg_booking_agenda_moves_now()`).
- Its move: `assistant-booking-move.md`; rooms: `assistant-booking-rooms.md`.

## Who may propose and apply them?
- Pinegrap AI while its application holds the kind's read and write permission (`ws_ai_agenda_scopes()` joined to `ws_ai_content_scopes()`): calendars:read and calendars:write, bookings:read and bookings:write. Claude and an application through `workspace.changes.propose`; their direct routes stay `calendars.*` and `bookings.*`.
- Applying a new submission: whoever may edit the form page's folder, with the forms right. A comment deleted: whoever edits its page's folder, as for its other changes.
- Applying: a calendar, the calendars right; a new one only below the user role, a changed one only a calendar the person is given (`ws_change_calendar_access()`). A booking, roles 0 to 2, or a user who is a staff member of the agenda for their own bookings (`pg_booking_agenda_user_scope()`).

## How does Pinegrap AI find their ids?
- calendar and booking are `search_records` / `read_record` kinds (`ws_ai_agenda_read_kinds()`, through `ws_ai_content_read_kinds()`), which mark each id read. A comment and a submitted form were already found that way.

## What does a leave apply at once?
- calendar is classed may (a delete is tier 3). booking is classed asks with ask_always: a confirmed or cancelled booking mails the customer. comment stays asks; form stays may, but a delete is tier 3 and a new submission's form_id is a create-only field, so both are asked.
- A calendar change marks the stored pages old from its writer (`pg_page_cache_mark_dirty()`): `pg_page_cache_ws_change_dirties()` sits in a file another PR held.

## What is left?
- Campaigns, contact groups, event locations: `pinegrap-ai-campaign-writes.md`. PP4f: `pinegrap-ai-translation-writes.md`, a new campaign in the campaign file; the design tools the check names are left. PP4d (store): product attributes, a new offer, cart quotes, commissions, store settings, a gift card delete.
- The parity register (`ai_parity.php`) names propose_change for the calendars family (PP5c).

Related: agenda-file-note-ai-hunt.md, pinegrap-ai-content-writes.md, pinegrap-ai-store-writes.md, workspace-record-changes.md, assistant-job-leave.md, docs/memory/plans/pinegrap-ai-claude-parity.md
