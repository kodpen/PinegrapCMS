---
name: design-template-booking-mail
description: The four booking e-mails' campaign profiles a design template with the booking widget brings at Publish: when they are made, what they hold, when a site keeps its own
module: design_template_booking
---

## Which e-mails does Publish make?
- Set-up 'booking_mail', after 'booking': a template that places the widget (`pg_design_template_places_booking()`, all 27) brings the campaign profiles "Booking Confirmed", "Booking Reminder", "Booking Rescheduled" and "Booking Cancelled" (`pg_design_template_booking_mail_run()`, #17785, #20197): on, transactional, plain text, from the site's name and address, with the link that changes the booking. The making is `commerce/booking-mail-profiles.md`.
- Each only while the site has no profile of its action and never had one; one switched off or deleted is the site's choice. It does not depend on the services: a site with its own services gets it too.
- The pages "Describe it" adds (site kit, capabilities) are no template and bring none.

## Tested?
- `tests/design_template_booking_test.php`: the profile's columns, the filled mail with and without its optional lines, made once.

Related: docs/memory/commerce/booking-mail-profiles.md, docs/memory/designer/design-template-booking.md, docs/memory/commerce/booking-messages.md, docs/memory/designer/booking-widget-confirm.md
