---
name: bug-hunt-areas-audit-rules-run
description: Bug hunt of the audit rule registry (includes/fn/audit_rules.php, tools/check_audit_rules.php) and the panel's audit buttons (audit_run.php), 2026-12-09: faults fixed, what read clean
---

## What was the area?
- `includes/fn/audit_rules.php` (one row per concept a page audit judges), its CI check `tools/check_audit_rules.php`, the editor audit panel's concept rows (`_renderAuditConcepts()` in `style_designer.src.js`), and `audit_run.php`: Analyze HTML Structure (Pages list) and Check Pages Now (accessibility report).

## What did it fix?
- Two ticks of one pass ran side by side: a second press, or a press while the dispatched job or Run now on Search and audits ran. Each page's findings are deleted and written again without a transaction, so the same page checked twice at once stored every finding twice (doubled rows on the report and the structure score).
- Fix: `audit_run.php` now takes the pass's job lock (`seo_a11y_job`, `seo_analyze_job`) before the session is closed, answers "Another run of this pass is going. Try again when it has finished." when it is held, and releases it at shutdown.
- A structure pass finished by Analyze HTML Structure was never recorded as the job's run: Search and audits kept the old "Last full run" and the job ran the whole pass again. It now calls `pg_cron_ran('seo_analyze_job')` when nothing remains, as the job and Run now do.
- The editor's audit panel listed an empty link or button (`empty_btn`) under both "link" and "button" rows; it now goes under the concept of the tag the node is drawn as (`platform/audit-rule-registry.md`).
- `check_audit_rules.php` checked only registry → checker: a code `seo_structure.php` emits or a `pg_a11y_rule_<name>()` without a row was silently never reported. Both directions are checked now.

## What read clean?
- Registry rows: every concept names a check, no code in two concepts per scope, every a11y criterion known (`tests/audit_rules_test.php`).
- Who may press: managers and up, a disabled account refused (`pg_user_row_runs_manager_tools()` on the session's account read again); token checked first; the Pages list filter carried back only as a plain name.
- A page that fails: caught by `pg_background_render()`, counted, the place kept after every page; the notices for done, unfinished and an empty queue.

Tests: `tests/audit_rules_test.php`.
