---
name: site-run-booking-words
description: The booking pages a "Describe it" run or add_capability cuts from the salon template: neutral words, the form's answers, one source for the opening hours and the sample staff's, the tests
module: site_capability
---

## Whose words do the booking pages speak?
- No trade's (#17583, PR "TF6, forum push and newsletter page, neutral booking words"). The pages are cut from the salon template; `pg_site_capability_words('booking')` lists each of its texts that names the trade with the neutral one in its place: "Treatment" is "Requested service", "Stylist" is "Staff member" (Turkish "İstenen hizmet", "Personel"; the shared `Service` is "Servis").
- An empty text takes out what says it, with the icon left beside it: the notes on the patch test and on hair for colour. "Please let us know 24 hours ahead" stays.
- Symptom before: a car garage's booking form asked for a "Stylist" and a "Treatment", offered haircuts and named the salon's team.
- One builder, `pg_site_capability_template()`, so a "Describe it" run and the Studio Assistant's `add_capability` get the same. A site made before keeps what it has.

## What does the form offer?
- The three sample services Publish makes ("Short appointment", "Standard appointment", "Long appointment"); "No preference", "Staff member 1", "Staff member 2" (`_pg_site_capability_booking_answers()`).
- The field `stylist` is `staff_member`, also in the lists, the booking's page, the e-mails and `?staff_member=`. No code reads the name; `service` and `preferred_date` stay, as the e-mail subject names them.
- The times of day are the salon's; each lies inside the opening hours, the evening on Tuesday to Friday (`test_site_capability_booking_times_of_day_are_staffed`).

## Which opening hours do the pages print, and which can be booked?
- The same (#17632). `pg_site_capability_booking_hours()` is the one place: Monday closed, Tuesday to Friday 10:00–20:00, Saturday 09:00–19:00, Sunday 11:00–17:00. The pages' lists are written from it (`_pg_site_capability_print_hours()`), and the sample staff member's weekly hours are read from it. Change hours there only, and the form's evening answer with them.
- Symptom before: the page called Monday closed and the weekend open, while the sample staff worked Monday to Friday 09:00 to 17:00.
- Only the sample made at Publish: staff with hours of their own and a site with a booking service keep theirs (`design-template-booking.md`), so there the printed hours are the person's to correct.

## What when the salon template changes?
- A text is met by the whole of it. A salon text that changes leaves its line behind: `test_site_capability_booking_words_are_the_salons` fails.
- A new salon word on a page that is cut: `test_site_capability_booking_words_name_no_trade` fails; add its line to the list.
- The salon template opened as a template keeps its own words (`design-template-salon-words.md`).

Related: docs/memory/designer/site-run-capabilities.md, docs/memory/designer/assistant-add-capability.md, docs/memory/designer/design-template-salon-words.md
