---
name: booking-services-offered
description: Which services a visitor may ask the booking widget for: those a booking widget draws on a page the visitor may open; what counts, which doors ask, what the holder keeps
---

## Which services may a visitor ask for?
- Those a booking widget offers on a page that visitor may open. One function answers it, `pg_booking_offered()` (`includes/fn/booking_offered.php`), and every door that takes a service's number from a visitor asks it. Architect (2026-12-28).
- The widget has no setting that chooses services: it offers every bookable one. A design leaves one out by a value condition on the row, and then only the services the widget draws count.
