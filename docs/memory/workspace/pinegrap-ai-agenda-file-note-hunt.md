---
name: pinegrap-ai-agenda-file-note-hunt
description: Bug hunt of Pinegrap AI's calendar, booking, comment, submission, file and note writes (2026-12-22): what was fixed, what read clean, what was left as issues
---

## What was fixed?
- A new booking without a status was confirmed and mailed the customer while the card said nothing of it: status is now required.
- A booking's time inside the hour the clocks skip in spring was booked an hour later than the card showed: refused (`ws_ai_agenda_start()`).
- The card of a booking moved named no booking: it now gives the number, service and time, not the customer (`ws_ai_agenda_booking_label_of()`, through `ws_assist_up_change_label()` / `ws_assist_up_record_label()`).
- A visitor's hold without a name or address could be confirmed; the agenda refuses it (`ws_ai_agenda_booking_customer_refusal()`).
- A new submission could take over rows another record keeps (`ws_ai_agenda_form_rows_refusal()`).
- A user's own calendar older than the newest 25 was not found: the reach is in the query (`ws_ai_agenda_calendar_scope_sql()`).
- A Word file with a note and a text posted the note while the card showed the text: refused (`ws_ai_nk_word_refusal()`).
- A text file's edit wrote UTF-8 over another encoding, could empty the file and replaced a newer version unseen (`ws_ai_wf_text_bytes()`, `ws_ai_wf_text_version_refusal()`).
- PR #17539.

## What was left?
- #17542: `message_file`, `note_keep`, a group's position alone and a flow run cannot be proposed (fields without a column).
- #17543: a booking's card and decision show the customer's data to the channel. #17544: channels, notes and files by number only on cards.
- #17545: a new record taken back answers "The operation failed.". #17546: a user's own folder or menu item among 25 newer ones.
- A booking made or moved here writes the audit trail but no Site Log line, which `edit_booking.php` writes.
- A new submission without `complete` is a completed one, as its guide says; the card does not say so.

## What read clean?
- Calendars: name taken, a delete of an empty one, rights asked again at approval. Bookings: free time, moves offered now, status in the UPDATE, one announcement for a hold confirmed.
- Submissions: folder right, rich text filter, webhook, delete. A comment deleted: file, likes, bell, answers, counters.
- Notes: lock asked at approval whether open or not, move, copy, delete, groups, the edit switch. Files: post right, replace of one's own only, office version, upload checks.
- `ws_ai_nk_check()` and `ws_ai_wf_check()` ask what the screen and API ask.
- Read in the code and unit-tested; not run against a database.

Related: pinegrap-ai-agenda-writes.md, workspace-file-ai-writes.md, assistant-note-writes.md, docs/memory/workflow/bug-hunt.md
