---
name: settings-lines-to-homes
description: The one-line links from a settings card to a setting's home: the Period lock, the cost rates, Allowed browser origins, and from five lists of days off to the Working calendar
module: settings_home_lines
---

## What are these lines?
- Owner (2026-12-25): scattered settings are gathered; the architect decided that these stay where they are kept and get a way there. Nothing moved: same column, right and save.

## Which card leads where?
- Accounting › Fiscal year to the Period lock (ERP › Accountant › Settings). Accounting › Web orders to "Cost rates and target margin" (ERP › Profitability).
- Integrations › Application API to "Allowed browser origins" (Application Access).
- Five lists of days off to Team and working hours › Working calendar: Days off and special hours of a staff member (Bookings) and of a queue place, Excluded Dates of a shipping method, Closed periods of Rhythm settings, Delivery problem settings.

## Who sees the link?
- Only who may open the place it leads to; anyone else gets no line at all. `pg_settings_home_open()` decides, and the place led to checks again. The two accounting lines also go while the ERP is off.
- In Bookings the words "Holidays are kept in Team and working hours" stay without the link: they say something on their own.

## Do the five lists read the Working calendar?
- Only a booking staff member's days do. The other four do not, and their line says so: a holiday is added there too. They are not merged.

## How does a link open a folded row on an ERP screen?
- `erp_accountant.php?tab=settings&row=lock`: the server opens the row. The script that opens a row by its anchor (`initSettingsAnchors()`) knows only `#pgset-` ids, so `#lock_date` alone landed on a closed row (PR #21302).

## Where is the code?
- `includes/fn/settings_home_lines.php`, loaded by the cards that draw a line, never by every load. For the calendar it loads `includes/workspace/workdays.php` after the right is checked; without it the line was shown to nobody on screens outside the Workspace.
