---
name: erp-opening-lines-day
description: The day an account's opening balance in lines is booked on is corrected for all lines at once (Opening balances, "In lines", "Opening day"; API opening_date): refusals, the rate, the log, reminders
module: erp_opening_lines_day
---

## How is a wrong opening day of lines corrected?
- Accounts, "Opening balances", "In lines" at the account: the card of its lines has the box "Opening day" with "Change the day". It moves the day of every line in one record (#23898).
- Architect (2026-12-31): in one place and for all lines together; the writer is `erp_opening_change()`, no counter movement is written, and a line's own date, due date and amount stay.
- Before, the day stood in no form: a first save dated 31/12/2025 for 31/12/2026 stayed for good, as every further line takes the day of the first.
