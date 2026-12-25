---
name: account-volunteering-open
description: My Account's volunteering section ("My volunteering") opened into elements: a card a programme, its lists in a list, the forms kept; what a deleted or copied piece does
module: widgets_volunteering, volunteer_page_view, widgets_volunteer_hours, widgets_account, widgets_lists_order
---

## What was opened?
- My Account's section `volunteering` (#20379), on the model of [[account-tickets-requests-open-blocks]]: "Convert to design elements" on the section's panel puts a card a programme in its place, with its name, state note, My next shifts, Shifts for you, Hours, My documents and Shift calls.
- Trees: `pg_acct_part('volunteering')` (built by `pg_volunteer_account_part()`) and its twin in `_sdAccountPart()` (`_sdAccountVolunteeringPart()`), compared by a test.
- A saved page keeps its section and the same output; nothing converts by itself. The signed page `volunteer.php` draws with the section's function (`pg_volunteer_page_html()`), not with elements. The part is in no starter.

## Where do the rows come from?
- `account.volunteer_programmes`, one row a programme, by `account_id`. Inside its row, by `__volunteer_id`: `account.volunteer_shifts` (My next shifts), `account.volunteer_offers` (Shifts for you), `account.volunteer_documents` (My documents).
- `account.volunteering` stays the flat list of the next shifts of every programme ([[volunteer-account-list]]).
- Section and lists read one function, `pg_volunteer_programme_values()`: words, dates in the site's order and clock, and the forms. `_pg_my_account_extras()` keeps them in `volunteer_programmes`; `pg_volunteer_account_html()` draws them and `pg_sw_list_account_volunteer_rows()` files them, so nothing is read twice. It reads no table: the queries, this year's approved hours too, are in `pg_volunteer_self_view()`.

## When does a part show?
- The converted box shows by `has_volunteering`, as the section did. Inside a row the parts read yes/no tokens: `__volunteer_has_shifts`, `__volunteer_takes_shifts` (an open programme and an active volunteer), `__volunteer_has_offers`, `__volunteer_is_active` (Hours), `__volunteer_shows_documents`, `__volunteer_has_documents`, `__volunteer_takes_documents` (a role needs one: the upload form), `__volunteer_has_calls`, `__volunteer_has_moves`.
- The state note is one bound line in the site's language, not a text of the page.

## Which pieces stay forms of the server?
- Every button posts with the form token, so it is a value that is markup: `__volunteer_shift_actions_html` (Cancel, Offer my place, Keep my place, Leave the waitlist, Withdraw my request), `__volunteer_offer_actions_html` (Sign up, Join the waitlist, Take this place), `__volunteer_hours_form_html`, `__volunteer_document_form_html`, `__volunteer_calls_form_html`, `__volunteer_moves_html` (Pause, Leave the programme). Each can be moved, wrapped or removed, not taken apart.

## What if a designer deletes or copies a piece?
- A deleted form stays away; no piece comes back by itself. Without the shift's buttons a volunteer can still give up a shift by "Leave the programme" if it is there, on the page behind the coordinator's "Send sign-up link" (`volunteer.php`), or by asking the coordinator.
- A copied form works from both places: `volunteer.php` checks each request again. The list gives each row's ids an ending of its own (`_pgw…`), so a label keeps its box, and a stylesheet or script cannot count on `vo_doc_<id>_file` there.
- A list moved out of the programme's row prints nothing: it is filed by the programme's volunteer.

## How was it checked?
- `tests/account_closed_blocks_test.php`: the section and the signed page against a copy of the code before the change, the opened part against the section (words, classes, links, each form) for five states of a programme, the rows, the twins.
- On a sandbox with the Charity template: converted, undone, redone, published, every form sent from the opened card, in the United States' and Germany's clock and date order.

Related: docs/memory/designer/canvas-closed-blocks-widgets.md, docs/memory/core/volunteer-signup.md, docs/memory/designer/widget-list-flags.md
