---
name: booking-group-rules
description: Contact group rules about bookings (Last visit, Came for a service, Has a booking ahead, Did not come): what a visit is, whose contact a booking is, a site whose bookings are switched off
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
- `pg_audience_sql_booked()`: a booking holds no contact id. It is of every contact with its e-mail address; when no contact has that address, of the contact of the account it was made with (as Edit Booking's customer card).
- A family that shares an address is one inbox: each of its contacts "came". "No" leaves out every contact of the address ([[audiences-did-not]]).
- A booking with a phone number alone matches nobody, "yes" or "no": such a customer counts as one who never came, so "Last visit: not in the last 180 days" may take a contact who came last week and gave only a number. There is no second matcher here.

## What when bookings are switched off?
- Bookings are on while a bookable service is switched on (`pg_audience_bookings_on()`); there is no other switch, and Calendars off does not stop them. A new booking needs such a service too.
- Off: the editor offers the four only to a row that has one, marked "(bookings off)"; a save or an API call that adds one is refused; the condition matches nobody, "no" and "not in" alike, and the card says why. Another condition of an "any" group still counts.
- The next recompute then takes the rule members out, and puts them back once a service is on: the "joined" flows start again for them.

## Which services can be picked?
- All by name, a switched-off one too: its past bookings count. No screen deletes a service; the id of a row that is gone reads "#12" and its bookings still count, as a deleted product's.

## Who may use it, and what does it tell?
- Managers and above, as every rule (`ui/contact-group-rules.md`). The API and MCP take the same keys (`api/api-contact-group-rules.md`); no assistant writes rules.
- A rule by service can say something about a person's health where the service is a treatment: name such a group with care. The privacy export and the erasure cover bookings ([[booking-retention]]).

## How fast is it?
- 50,000 bookings and 50,000 contacts on MariaDB 10.11: one rule about 0.2 s, the recall group 0.4 s. `bookings` is read whole once a sub-query, `contacts.email_address` and `user`'s key serve the joins; no index is missing.

Test: `tests/audiences_bookings_test.php`.

Related: docs/memory/core/audiences-rules.md, docs/memory/commerce/bookings-model.md
