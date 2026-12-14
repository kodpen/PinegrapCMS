---
name: security-scan-card
description: Security Scan part of the new dashboard Firewall card (last scan, open findings by severity, Scan now) and the ops alert security_finding, told once for a new critical or high finding
module: security_scan_section
---

## Where is it on the dashboard?
- The new dashboard's Firewall card (`cards/firewall.php`, `pg_dashboard_v2_firewall_scan()`) has a `scan` part under "Most blocked"; drawn by `scanPart()` in `assets/js/pg_dash_cards_security.js`, styles `.pg-dash-scan*` in `pg_dash.src.css`. The old dashboard's widgets 21/22 are untouched (owner rule: the old dashboard stays as it is).
- No `scan` part before the upgrade made `security_finding` (`pg_security_finding_ready()`).

## What does it show?
- Title "Security Scan", then a line: "Not scanned yet", "Last scan {relative time}", or the running scan's progress (`pg_security_scan_progress()`). By hand only (`ui/settings-maintenance-scan-schedule.md`) adds " · No scheduled scan".
- The line is drawn with `textContent`, the relative time as plain text (`get_relative_time()` `'format' => 'plain_text'`); the `<time>` element showed raw (#12590).
- One pill per severity with open findings, worst first (`pg_security_card_pills()`, the section's tones); "Nothing open" only after a finished scan.
- Counts come from a `GROUP BY severity` (`pg_security_open_counts()`), not the section's list, which stops at 300.
- In development mode, with open findings, a quiet line "Development mode is on: no alert is sent for these findings." (`quiet` of the part; the Maintenance scan says it under its head too, `platform/development-mode.md`).
- Buttons: "Scan now" and "See the findings" (`settings_maintenance_scan.php#pgset-scan`, the Problems row of Site Settings › Maintenance scan since #15403), both quiet and small.

## How does Scan now run from the card?
- The Security Scan's own `api.php` action, `security_scan_step` (the Maintenance scan pane runs `maintenance_scan_step`) with the page's `software_token`; it asks again until done, every 3 s while busy. The card is staff only (role < 3), the action Manager and above: the same people.
- While it runs, a refresh of the card keeps the button disabled with the last line (module state `scan`); when done the card is loaded again (`pgDash.reload()`). A failure puts the message in the line, in the bad tone.

## When is the operations alert sent?
- Code `security_finding` (error, opens `settings_maintenance_scan.php#pgset-scan`), checked by `pg_ops_alerts_check_security()` in the ops pass.
- Only for an open critical or high finding not told yet; medium and low never alert. The same findings are never told twice, handled or not (owner, `workflow/decisions-made-product-231.md`). Before #15418 it repeated daily for the same files.
- Told set: `config_text` row `security_alert_told` (`PG_SECURITY_ALERT_TOLD`), a JSON list of fingerprints, at most 1,500. Written with all open high/critical fingerprints only after `pg_ops_alert()` answers `sent`; a pass held back by the 24 h rule adds nothing, so the new finding goes out with the next pass that may send.
- Every pass drops from the set the told fingerprints no longer open (gone, quarantined, ignored, below high: `pg_security_alert_told_open()`), so one that comes back is new; a medium one that rose to high was never in it.
- Which are new: the pure `pg_security_alert_new($open, $told, $last_sent)`. With no row yet (first pass after the update) a finding with `first_seen` not later than `pg_ops_alert_last_sent('security_finding')` counts as told; that set is stored at once (`[]` when empty, so this runs once).
- Not checked and nothing written in development mode (`pg_ops_alert_silenced()`) or with alerts off: told once they come back.
- Text (`pg_security_alert_text($counts, $new)`): counts the new ones, and all open high/critical ones when more are open; names "Site Settings > Maintenance scan" (it named Firewall and HTTPS before #15418).

Tests: `tests/security_scan_section_test.php`. Related: `security-scan-section.md`, `platform/ops-alerts.md`.
