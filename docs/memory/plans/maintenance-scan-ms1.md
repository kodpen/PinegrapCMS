---
name: maintenance-scan-ms1
description: Plan maintenance-scan, step MS1 in detail: the module maintenance_scan, the problem lines built from checks, tools and findings, the joined run, the state row, the tests; no screen
priority: 6
---

## What is built?
- `includes/fn/maintenance_scan.php` (Pinegrap header, gate constant), pure above a "Disk and database" line; `tests/maintenance_scan_test.php`; the topic file `ui/settings-maintenance-scan.md` with `module: maintenance_scan`. No screen, no setting, no schema.

## Which pure functions?
- One builder of a line with the fields of `maintenance-scan-problem-rule.md`; a reader for each source (the checks array, the tools' lines of `pg_maintenance_tools_list()`, the rows of `pg_security_section_rows()`); the merge that joins a check with its tool, groups findings of one kind, sorts worst first then oldest; the fix-kind map; the counts (lines, by severity, checks read, checks clean); the state's shape with defaults.
- Titles and fix sentences are single `lang()` literals (`platform/system-status-check-rules.md`, "a single literal"); Turkish by `tools/tr_add.php`.

## What does the run do?
- `GET_LOCK('pg_maintenance_scan')`; a second caller answers busy.
- Phases in order, each inside the time budget, the phase kept in the state so the next call goes on: checks (`pg_system_status_forget()`, then `get_system_status_checks()`), tools (`pg_maintenance_tools_facts()`), security (`pg_security_scan_run($budget)`, which keeps its own lock and cursor), done.
- At done it writes the lines that are not security findings, the counts, `finished`, and keeps each id's `found_at` from the run before; an id not seen again is dropped.
- It calls no fix, deletes nothing, sends nothing. The alert is MS5's.

## Where is the state?
- The `config_text` row `maintenance_scan` through `pg_config_text()` and `pg_config_text_save()`: `schedule` (default `daily`), `started`, `phase`, `finished`, `counts`, `lines`, `found_at`. Security findings stay in `security_finding` and are read live, never copied into the row.

## What must not be skipped?
- The rule's four "never" lines hold in the model: a healthy check, a tool without its check, `data/temp` alone and a quarantined or ignored finding give no line. Each has a test case.
- The map's completeness test: every check key of `get_system_status_checks()`, every key of `pg_maintenance_tools_list()` and every finding kind has an entry. Read the keys as `tests/system_status_lang_keys_test.php` reads its tokens, or move the check keys into a pure list the function uses.
- `pg_security_quarantinable()` decides whether a finding's fix is Quarantine; `file_server_config` gets Ignore only.
- A role below the fix's own gets the line with `fix.kind` `none` and "who can" in `where`: table scan, cache clear and Clean Up a manager; rules, permissions and the CA bundle an administrator; a finding's actions Manager and above.
- The count is of lines after the merge. A test builds seven key findings and expects one line, count 1.
- One read: the line of a check and its fix come from the same scan result (`pg_server_config_scan()` is memoized a request).

## Tests?
- Red first for the merge and the kinds. Cases: nothing wrong gives no line and count 0; a missing rule gives one `safe` line; an unknown PHP file gives one `asks` line; a proxy warning gives a `none` line with `where`; a role below gets no fix; the state's defaults; a run cut short keeps its phase.
- The run itself needs a database: rerun it twice on a dev database and say so in the PR.

## Done when?
- The tests pass, `php tools/lint.php`, `check_lang.php` and `bash tools/static_analysis.sh` pass, and the PR body lists every key of the map with its kind.
