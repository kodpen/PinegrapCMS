---
name: workspace-flows-access-ending-start
description: Flow start "Bought access ends soon" (access.ending): the box's days before the last day, the job pass that announces it, its key, the e-mail box's access fields, when its mail is not due
module: access_ending_mails
---

## How many days before does the start fire?
- The start box has "Days before the last day" (`days_before`, 1 to 90, a new box 7), kept in its settings and in its anchor's rule. A box starts only on its own number, so two live flows with 7 and 30 days each start once for one access.
- A send time is a Wait box after the start.
