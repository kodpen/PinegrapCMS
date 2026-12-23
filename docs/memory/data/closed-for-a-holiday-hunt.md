---
name: closed-for-a-holiday-hunt
description: Bug hunt of a shop closed for a holiday (30 December to 3 January and one day in the middle of a week): which places know a closed day and which of them read another one
---

## Where is a closed day kept, and who reads it?
- Three places, none of which reads another: a shipping method's excluded dates (`excluded_transit_dates`, by method), a Workspace holiday (`ws_events`, `kind` holiday, company or department, "Every year"), and a staff member's days off and special hours (`booking_staff.exceptions`).
- Workspace dates ask `ws_day_off()` and `ws_next_workday()` (`includes/workspace/workdays.php`); delivery dates are worked out in `pinegrap/shipping.php`.

Related: docs/memory/workspace/working-calendar-hunt.md, docs/memory/commerce/arrival-dates-hunt.md
