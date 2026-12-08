---
name: bug-hunt-areas-settings-folds
description: Bug hunt of the Site Settings folded rows' modules (*_settings_fold.php, 2026-12-08): Maintenance times in the site's date order, two singulars; what read clean
module: maintenance_settings_fold, security_settings_fold
---

## What was looked at?
- `includes/fn/*_settings_fold.php` but Languages and Accounting (#14343, #14347): General, Appearance, Communication, Integrations, SEO, Commerce, Fediverse, Firewall, Maintenance, Privacy, Security; the facts their panes in `includes/settings/` hand them; the row drawer `includes/settings/fold.php`. Tests: `tests/settings_*_fold_test.php`.
- Commerce and Firewall had their own hunts (`bug-hunt-areas-ecommerce-settings-rows.md`, `bug-hunt-areas-firewall-settings-fold.md`) and were only read again.

## What was fixed?
- Updates and maintenance: the rows Maintenance mode ("On until …"), Scheduled jobs ("last ran …"), Backups ("last backup …") and Sales watch ("Paused until …") printed `d.m.Y H:i` whatever the site's date order and clock: a month-first, 12-hour site read "16.01.2026 09:30". `pg_maintenance_fold_time()` takes `pg_time_format_code()` and `get_date_format_code()` (with the year), as `ui/stored-times-site-order.md`; the pane passes them.
- Problem report: "1 PHP errors in the last day". Now singular for one.
- Sign-in attempts: "1 failures in 1 minutes lock out for 1 minutes". Each count now has its own plural, and one failure "locks" out.

## What read clean?
- Every row's order, face and pill; the escaping of lines and pills in `pg_settings_fold_row()` (`lang()` does not escape vars).
- Communication: a deleted chat operator ("#5 (deleted)" label) reaches its own line; SMS counts only the messages the card shows.
- SEO: "Training not allowed" holds with robots rules off (the firewall turns training crawlers away). Integrations: a deleted upload folder reads "No upload folder chosen", as the card says where files go.
- Fediverse: chosen folders not public are not counted; follower links are the verified https actor ids. Privacy, General, Appearance lines against their facts.

## What was left?
- Fediverse followers' "Show all N" counts the 200 listed, not every follower; the drawer's foot says only the newest are listed.
- Two-step verification says "passkey sign-in on" while the device cannot offer passkeys; the card warns beside the switch.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/ui/settings-maintenance.md
