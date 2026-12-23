---
name: dashboard-brief-health-advice
description: The dashboard brief beside System Status: the low health advice names and links the worst check the reader may open (#13622), and no line says all is well beside a low score or a failed check (#18981)
---

## What does the advice say and where does it link?
- With System Status under 70 the brief may say "System health is pulled down by {check} first, so I would start there." or "The shortest way back up that score runs through {check}.". {check} is the check's own chip label, linked to the check's own `href`.
- `pg_dashboard_brief_health_advice()` in `includes/dashboard/brief.php` picks it from the cached checks (`data/temp/system_status_cache.json`, shape `v` 6), read with the score; the checks are not recomputed.

## Which check is the worst?
- The first failing or warning check in the System Status card's chip order (`pg_system_status_order()`: fail, warn, then priority). Past the warnings nothing pulls the score down, so an ok or info check is never named.
- A check without an `href` is passed over, and so is one whose screen the reader may not open, through the chips' own gate `pg_system_status_href_for()`: Repair Software, the Backup Manager, Software Update on a hosted site, Mailboxes without the Workspace settings right (#17031, #17032). The next check takes its place.

## When is the advice not offered?
- When no failing or warning check with a screen is left, or the cache is an older shape without `checks`: a sentence with a wrong link is worse than none. The other health lines (the reading "Everything is running, though system health is at N%.") still come.

## When may the brief say that all is well?
- `pg_dashboard_brief_all_well()`: the last System Status cache, whatever its age, has a score of 70 or more and no failed check. A warning alone does not stop it.
- A reader who sees System Status (below the User role) with no cache yet is not told so either: on a first sign-in the gauge is filled after the page. A User has no System Status and keeps the lines.
- Held back by it: "Nothing comes to mind to report…" and "From where I am sitting everything looks fine." (`pg_dashboard_brief_rare()`); "Nothing needs you right now.", "Everything here looks in good order." and "All quiet on this side…" (`pg_dashboard_brief_closers()`, which also wants an empty advice list); "System health is high and the infrastructure side is clear." (`pg_dashboard_brief_health_read()`, which then states the percentage); the last-resort line when there is no reading at all.
- A new line that says all is well goes behind the same function.

## Why does the reading under 70 name no direction?
- The brief holds one score and no earlier one, so "has slipped to" claimed a fall it did not know of, also on a new site (#18981).

## Why did the advice change?
- Architect (2026-12-05): it linked "the security checks" to Site Settings > Security > Passwords and sessions, where no check is listed, while the score was usually low because of backup, update, cron, firewall, server rules or permissions. "usually" left the sentence since the check is now known.
- PR #13668. Tests: `tests/dashboard_brief_health_advice_test.php`, `tests/dashboard_brief_all_well_test.php`.

Related: docs/memory/ui/dashboard-v2-brief.md
