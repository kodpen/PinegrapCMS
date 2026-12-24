---
name: booking-group-rules
description: Contact group rules about bookings (Last visit, Came for a service, Has a booking ahead, Did not come): what a visit is, who is matched, a site whose bookings are switched off
module: audiences
---

## What are the rules?
- Four conditions of the family Bookings in `pg_audience_conditions()`, read by a contact group filled by rules (`core/audiences-rules.md`): "Last visit", "Came for a service", "Has a booking ahead", "Did not come".

## What is a visit?
- A confirmed or done booking whose end is past. A no-show, a cancelled, held or requested one is none.

Related: docs/memory/core/audiences-rules.md, docs/memory/commerce/bookings-model.md
