---
name: dashboard-brief-health-advice
description: The brief's low system health advice (score under 70) names and links the worst System Status check the reader may open, or is not offered (#13622)
---

## What does the advice say and where does it link?
- With System Status under 70 the brief may say "System health is pulled down by {check} first, so I would start there." or "The shortest way back up that score runs through {check}.". {check} is the check's own chip label, linked to the check's own `href`.
- `pg_dashboard_brief_health_advice()` in `includes/dashboard/brief.php` picks it from the cached checks (`data/temp/system_status_cache.json`, shape `v` 6), read with the score; the checks are not recomputed.

## Which check is the worst?
- The first failing or warning check in the System Status card's chip order (`pg_system_status_order()`: fail, warn, then priority). Past the warnings nothing pulls the score down, so an ok or info check is never named.
- A check without an `href` is passed over, and so is one whose screen the reader may not open, as the chips drop it: Repair Software (`software_repair.php`) only for an administrator on a site that is not hosted (`pg_software_repair_open_to()`). The next check takes its place.

## When is the advice not offered?
- When no failing or warning check with a screen is left, or the cache is an older shape without `checks`: a sentence with a wrong link is worse than none. The other health lines (the reading "system health has slipped to N%") still come.

## Why did it change?
- Architect (2026-12-05): it linked "the security checks" to Site Settings > Security > Passwords and sessions, where no check is listed, while the score was usually low because of backup, update, cron, firewall, server rules or permissions. "usually" left the sentence since the check is now known.
- PR #13668. Tests: `tests/dashboard_brief_health_advice_test.php`.

Related: docs/memory/ui/dashboard-v2-brief.md, docs/memory/workflow/bug-hunt-areas-dashboard-brief.md
