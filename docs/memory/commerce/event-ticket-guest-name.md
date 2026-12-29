---
name: event-ticket-guest-name
description: Whose name a ticket, the check-in list and its file show when one buyer orders for many: which product form fields are read as first, last or whole name, by their Field Name
module: event_tickets_page, event_check_in_list
---

## Which fields give the guest's name?
- Each unit's own product form, by the field's variable name ("Field Name"): `pg_event_ticket_name_part()` answers `first`, `last`, `whole` or nothing. "Connect to Contact" is offered on site forms only, so no product form made in the panel has a mapped field; a mapped one still wins.
- First: `first_name`, `given_name`, `vorname`, `prenom`, `nombre`, `ad`. Last: `last_name`, `surname`, `nachname`, `nom`, `apellidos`, `soyad`. Both are joined, first name first, in whatever order the form asks them.
- Whole: `name`, `full_name`, `guest`, `attendee`, `participant`, `candidate`, `pupil`, `examinee`, `learner`, `aday` (alone or numbered; `student` alone is not one: it is a yes or no of a discount), and one field for both (`ad_soyad`, `name_surname`, `nombre_y_apellidos`). It wins over a lone first or last name.
- Never: a name with `company`, `firm`, `organisation`, `event`, `product`, `emergency`, `table`, `friend`, `teacher`, `maiden`, `former`, `birth`… in it or their Turkish words (a dinner's table and a maiden name stood on the ticket before #20588); with `school`, `exam`, `course`, `okul`, `sinav`, `ecole`… unless a person's word follows (`exam_candidate_name`), and `attendee_email` or `guest_diet`. No field found: the buyer's name.
- Capitals, spaces and hyphens in the variable name do not matter; `é`, `ı`, `ş`, `ğ`, `ö`, `ü` read as plain letters.

## What was wrong before (#20271)?
- `first_name` and `last_name` unmapped gave the first name alone: ten colleagues on the door's list and on their tickets without a surname. `company_name` asked first put the firm in the name's place.

## What was wrong before (#23228)?
- A school's order asked `school` and `candidate`: every one of its 25 tickets and the door's list showed the payer. `okul_adi` or `sinav_adi` gave the school or the examination as the first name.

## What must a change keep?
- A form for a child asks for other people too: the name of a parent, a doctor or a contact (`PG_EVENT_TICKET_RELATION_NAME_PATTERN`) is read only when the form names nobody else, so an adult's own form with such a field alone still gives its name.
- `PG_EVENT_TICKET_GUEST_FIELD_PATTERN` is the search's twin in SQL: it holds the three patterns, so whatever the name is read from is found at the door. It is wider (it finds a firm's name too). The patterns are read by PHP and MySQL alike: no `\b`, no look-ahead.

Tests: `tests/event_tickets_page_test.php`, `tests/event_check_in_test.php`.

Related: docs/memory/commerce/event-tickets-page.md, docs/memory/commerce/event-check-in-list.md
