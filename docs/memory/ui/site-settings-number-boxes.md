---
name: site-settings-number-boxes
description: A number box of Site Settings past its limit is refused at the field, not cut to it: the shared check for Accounting and Updates and maintenance, what an empty box means
module: settings_fields
---

## What does a save do with a figure past its limit?
- Refuses it at the field before anything is written: `pg_settings_figure_refusals($_POST, $rules)` in `includes/fn/settings_fields.php`, one rule a box with its label and limits. The save file loads that file itself: the panel does not.
- Accounting: default payment term, reminder threshold, the two smallest amounts, days before a quote expires. Updates and maintenance: backups to keep and the four alert thresholds.
- Why: 9999 days was stored as 3650 and reported as saved.
- The limits in the SQL lines after it stay as a second guard. A new number box gets a rule, not only a limit.

## And an empty box, or a fraction?
- Empty: Updates and maintenance keeps the stored value, Accounting stores 0; the days before a quote expires are refused empty while that notice is on, as they would become 1.
- The two amounts are kept in whole units: a typed fraction is rounded.
- The Site API and the assistant's setting card do not write these boxes (2026-12-28).
