---
name: bug-hunt-areas-health-gauge
description: Bug hunt of the dashboard's System Status gauge and check chips (2026-12-05): score band, readout, one chip per check and where it links; what was fixed and what read clean
module: health_gauge
---

## Which area was it?
- The System Status gauge and its check chips in `includes/fn/health_gauge.php`, drawn by dashboard widget 2 and the new dashboard's System Status card (`ui/dashboard-system-status-gauge.md`).
- PR #13707.

## What was fixed?
- A chip with detail rows dropped the link its check carries. Widget 2 draws those checks (jobs) in its own column, but the new card draws every check as a chip, so Payment Mode, Webhooks, Product Feeds, Incoming E-mail, e-Fatura, Object Storage, Storage Engine and a Last Backup with a failed remote copy opened rows and led nowhere. The panel now ends in an "Open it" link (`ui/dashboard-system-status-gauge.md`); tests `tests/system_status_chip_links_test.php`.

## What read clean?
- The score bands (cut under 25, 50, 80, 90, both palettes) and their stops; the score is clamped by `get_system_status_checks()`, so the gauge's own unclamped drawing is never reached out of range.
- The arc geometry at 0, 50, 99 and 100: the gradient span clamp, the cells' angle test across nine o'clock, the groove and its cut, no groove at 100.
- The readout: the % on the side `'{var:1}%'` puts it, the aria label, `data-pg-health-score`.
- Chip order (stable on PHP 7), the generic value hidden on calm chips, unique panel ids across the card's two lists, the alert rows' links by role, the flare only on a failed security check.

## What is left?
- The e-Fatura check's link is chosen by `USER_ROLE` when the shared cache is built (`includes/fn/system_status.php`), not per reader; no path found where a role 3 request builds it, so no issue was opened.
