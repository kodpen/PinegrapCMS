---
name: design-template-booking-mail
description: The confirmation e-mail's campaign profile a design template with the booking widget brings at Publish: when it is made, what it holds, when a site keeps its own
module: design_template_booking
---

## Which e-mail does Publish make?
- Set-up 'booking_mail', after 'booking': a template that places the widget (`pg_design_template_places_booking()`, all 27) brings one `booking_confirmed` campaign profile, "Booking Confirmed": on, transactional, plain text, from the site's name and address, with the link that changes the booking (`pg_design_template_booking_mail_profile()`, #17785). Without it the customer got no e-mail.
- Only while the site has no profile of that action; one switched off counts, as the site chose to send none. It does not depend on the services: a site with its own services gets it too.
- The pages "Describe it" adds (site kit, capabilities) are no template and bring none.

## Tested?
- `tests/design_template_booking_test.php`: the profile's columns, the filled mail with and without its optional lines, made once. Beauty Salon published on a sandbox: the profile was there, a booking queued its mail, and its link opened and cancelled the booking.

Related: docs/memory/designer/design-template-booking.md, docs/memory/commerce/booking-messages.md, docs/memory/designer/booking-widget-confirm.md
