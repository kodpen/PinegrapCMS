---
name: booking-group-rules
description: Contact group rules about bookings (Last visit, Came for a service, Has a booking ahead, Did not come): what a visit is, whose contact a booking is, when a rule rests (no booking and no service on)
module: audiences
---

## What are the rules?
- Family Bookings of `pg_audience_conditions()` (`core/audiences-rules.md`):
- `booking_visited` "Last visit" in / not in the last N days, with an optional `service` (left out: any);
- `booking_service` "Came for a service" yes / no; `booking_ahead` "Has a booking ahead" yes / no;
- `booking_missed` "Did not come" in / not in the last N days (status no-show).
- Recall group: "Came for a service: check-up", "Last visit: not in the last 180 days", "Has a booking ahead: no".
- Why: a practice, a garage or a hairdresser could not write to the people who came long ago and booked nothing since.

## What is a visit?
- A confirmed or done booking whose end is past. A no-show, a cancelled, held or requested one is none. The days count back from the run, n times 86,400 s, to the booking's end.
- Ahead: requested, confirmed or done, and not over. A booking under way counts as ahead, also when marked done before its end, or somebody leaving the chair would be asked back.

## Who is "not in the last days" and "no"?
- Everybody the "yes" side does not take, those who never came included, as "Last order". To ask back people who came once, add "Came for a service: yes".

## Whose contact is a booking?
- `pg_audience_sql_booked()`: a booking holds no contact id. It is of every contact with its e-mail address; when no contact has that address, of the contact of the account it was made with (as Edit Booking's customer card); merged: [[merged-contact-bookings]].
- A family that shares an address is one inbox: each of its contacts "came". "No" leaves out every contact of the address ([[audiences-did-not]]).
- One taken by phone, without an address and an account, is of the contact with its number and whole name: `pg_audience_booked_by_phone()` asks the Bookings card's own matcher ([[contact-card-bookings]]) and hands the ids to the query. The number or the name alone matches nobody. Before #23013 a customer who gave only a number counted as one who never came.

## When does a rule rest?
- Only on a site with no booking at all, a cancelled one counting as one, and no service switched on (`pg_audience_bookings_on()`, `pg_audience_bookings_on_sql()`). Calendars off does not stop the rules.
- Resting: the editor offers the four only to a row that has one, marked "(bookings off)"; a save or an API call that adds one is refused; the condition matches nobody, "no" and "not in" alike, and the card says why. Another condition of an "any" group still counts.
- Why not "no service is on": a salon that switches its services off for a holiday would empty its groups at the next recompute, and the flows on "joined" and "left" would read that as people leaving and coming back. Services switched off change no group; the days go on counting.

## Which services can be picked?
- All by name, a switched-off one too: its past bookings count. No screen deletes a service; the id of a row that is gone reads "#12" and its bookings still count, as a deleted product's.

## Who may use it, and what does it tell?
- Managers and above, as every rule (`ui/contact-group-rules.md`). The API and MCP take the same keys (`api/api-contact-group-rules.md`); no assistant writes rules.
- A rule by service can say something about a person's health where the service is a treatment: name such a group with care. The privacy export and the erasure cover bookings ([[booking-retention]]).

## How fast is it?
- 50,000 bookings and 50,000 contacts, MariaDB 10.11: a rule 0.1-0.3 s, the recall group 0.4 s; 0.3-0.6 s more for whose the phone bookings are, once a run. No index is missing.
- A contact without an address is kept out of the address look-up: each read all bookings without one, 17 s a rule.

Test: `tests/audiences_bookings_test.php`.

Related: docs/memory/core/audiences-rules.md, docs/memory/commerce/bookings-model.md
