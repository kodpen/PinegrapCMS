---
name: bug-hunt-areas-volunteer-self-view
description: Bug hunt of a volunteer's own shifts page (2026-12-10): volunteer_page_view.php and the actions it posts to; four faults fixed, what read clean
module: volunteer_page_view
---

## What was the area?
- `includes/fn/volunteer_page_view.php` (`pg_volunteer_page_html()`: each programme with "My next shifts", "Shifts for you", "My documents", "Shift calls", Pause and Leave), `pg_volunteer_self_view()` and `pg_volunteer_self_act()` in `volunteer_signup.php`, and `volunteer.php` that takes the posts.
- Earlier hunts of the volunteer code: `bug-hunt-areas-volunteers.md`, `bug-hunt-areas-volunteer-shifts-tab.md`, `bug-hunt-areas-volunteer-hours.md`, `bug-hunt-areas-volunteer-documents-events.md`.

## What did it fix?
- A shift's note (Add shift's note, e.g. what to bring) showed under "Shifts for you" and vanished from "My next shifts" once the volunteer signed up. `pg_volunteer_self_view()` reads `volunteer_shifts.note AS shift_note` (`volunteer_signups.note` is the hours note) and the row shows it.
- A request to take an offered place ("Waiting for approval") had the button "Leave the waitlist", though the volunteer was on no waitlist. It reads "Withdraw my request", in the designer's twin too.
- "Leave the waitlist" and "Withdraw my request" answered "Your place was cancelled." `pg_volunteer_self_act()` answers `waitlist_left`: "You are no longer waiting for this shift."
- An expired document read "Valid until" a past day, with nothing saying it no longer counts for a role. `pg_volunteer_document_date_text()` gives "Expired on …" in the danger colour (class key `expired` in both looks).
- Tests: `tests/volunteer_self_view_test.php`.

## What read clean?
- Escaping of programme, role, place, note, document kind and file link; each button its own POST form with the form token; the confirm of Cancel, Pause and Leave without a script.
- The actions shown match `pg_volunteer_signup_actions()` and the write checks them again under the shift lock; sign-up checks the volunteer is active (`pg_volunteer_fit_reasons()`).
- `volunteer.php`: throttle before anything, token checked before a write, a member acts on their own profiles only, a left volunteer gets the answer on a card.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/core/volunteer-signup.md
