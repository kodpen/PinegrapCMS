---
name: decisions-made-product-152
description: Decisions made, product part 152 (2026-12-02): System Status chip rows wrap inside the card; the Alerts chip records what was sent, Still open or Resolved where the site can tell
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. An earlier part: `decisions-made-product-151.md`.

## How do an opened System Status chip's rows and the Alerts chip read? (owner, 2026-12-02, said to the architect)
- Before: an opened chip's rows were as wide as their sentence and ran out of the card; the Alerts chip drew every alert of the week as a problem of now ("Problem · 12 hours ago", a warning chip) after the problem was gone.
- Owner, with a picture of the new dashboard: "sistem durumu altındaki uyarılar, genişletince ekranın dışına taşıyor" and "alanda yazan bulguyu düzelttim, php sürümünü 8.6 yaptım ve önbelleği sildim yinede bu uyarı kritik olara kburda. gerekirse o alanı bir tur daha modernleştirelim".
- Decided: an opened chip's rows stay inside the card and wrap; a row of the Alerts chip is a record of what was sent (when, a link to its place), and says Still open or Resolved only where the site can tell; the chip warns only while a row is still open.
- Architect (2026-12-02): which alerts can tell, the words Sent / Still open / Resolved, and that a resolved alert stays listed for the week are the architect's; no larger redraw of the card now.
- Running sites: nothing stored changes.
- Reviewed places: `pg_system_status_detail_row()` and `pg_system_status_chips()` (`includes/fn/health_gauge.php`), "Operations alerts" in `includes/fn/system_status.php`, `pg_ops_alert_codes()` `holds` (`includes/fn/ops_alerts.php`), widget 2 and the new dashboard's System Status card.
- Where it is written: `platform/ops-alerts-status-chip.md`, `ui/dashboard-system-status-gauge.md`.

Related: docs/memory/workflow/decisions-made-product-151.md, docs/memory/platform/ops-alerts-status-chip.md, docs/memory/ui/dashboard-system-status-gauge.md, docs/memory/ui/dashboard-v2-status-card-look.md
