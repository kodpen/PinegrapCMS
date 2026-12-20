---
name: problem-report-faults-checks
description: Plan problem-report-faults, part checks: PF10 integrity and scans failing on beta builds, PF11 requests served while an update replaces files; both read and reported, not changed
---

## Where does this part belong?
- `problem-report-faults.md` is the start file. These two steps find a cause: a report holds the result only. Each ends in a memory file and a line to the architect; a change of behaviour is asked first.

## PF10: integrity and the scans on a beta build
- Seen: the integrity result `missing_or_tampered_files` on three of the six sites (four reports), the alert `integrity` on two (one of them a fourth site), `security_finding` on three (seven times), `maintenance_scan` on two. Every site runs the open version 2026.11.0; three name a beta build and changed it during the week.
- Not known: whether files really differ, or the check compares a just updated site with the reference of the build before, or runs while an update is writing.
- Do: read which reference a beta build's integrity check and the Security Scan use and when each is refreshed after an update (`platform/update-beta-builds.md`, `core/file-integrity-check.md`, `waf/security-scan-build-reference.md`); follow one update from a beta build to the next on a sandbox where it can be reached, else by reading, and name the moment the result turns to `missing_or_tampered_files`.
- A fault in the software (a stale reference, a check inside the update's window) is fixed in the step. A site whose files do differ is no fault of the check.
- Say in the PR what the report would have had to hold to answer this without a sandbox.

## PF11: a request served while an update replaces files
- Seen, once each, on two sites: fatal "Call to undefined function pg_development_mode()" in `init.php`; "Failed opening required" for `includes/workspace/flow_change_events.php` in `includes/workspace/bootstrap.php`; the same for `includes/fn/clean_up_tool.php` in `includes/fn/maintenance_scan_fix.php`.
- What they share: a new file calling a file that was not there yet. `clean_up_tool.php` is not in the build the site still named in that report (commit `7695fdd`), while the file requiring it already was on the disk: the request ran between two writes of an update.
- Do: read how Software Update and a beta build's update replace the files, in which order, and what a visitor's or the panel's request meets meanwhile (`platform/update-backup-rollback.md`, `platform/maintenance-mode-health.md`); reproduce with requests running through an update on a sandbox.
- No change in this step: holding requests during an update is the product's behaviour. The PR is a memory file with the window's length, what was met in it and the ways to close it; the architect takes it to the owner.

Related: docs/memory/plans/problem-report-faults.md, docs/memory/platform/update-beta-builds.md, docs/memory/core/file-integrity-check.md
