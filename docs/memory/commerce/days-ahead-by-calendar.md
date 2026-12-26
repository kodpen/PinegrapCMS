---
name: days-ahead-by-calendar
description: A price notice's days, the exemption check, the booking horizon and a survey follow-up's due date are counted in calendar days, never now + days * 86400
module: subscription_renewal, subscription_exemption, bookings, booking_manage, feedback_followup
---

## How is "N days from now" counted for a renewal's price notice, the exemption check, the booking horizon and a follow-up task?
- In calendar days of the site's zone, at the same time of day. Adding 86400 seconds a day is an hour off across a clock change.
