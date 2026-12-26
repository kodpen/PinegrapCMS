---
name: api-booking-resources
description: Rooms and devices over the Site API and MCP: the resources, what a service needs, what a booking took, whose rights count, how the assistants read and propose them
---

## Which code do they share with the screens?
- The readers of `includes/fn/booking_resources.php`; a booking made, moved, confirmed or cancelled over the API takes and frees its rooms through the agenda's own functions (`commerce/booking-resources-taken.md`).

Related: docs/memory/api/api-bookings.md, docs/memory/commerce/booking-resources-model.md
