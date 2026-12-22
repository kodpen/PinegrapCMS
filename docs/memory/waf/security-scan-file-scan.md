---
name: security-scan-file-scan
description: Security Scan file scan - the six file rules, what each reads, the release reference, the resumable walk, the server-config baseline, the job and its state row.
module: security_scan_files
---

## Which rules does the file scan have?
- `file_php_unknown` (high): a PHP file the release does not carry. Root files and `includes/` are judged by the integrity reference; elsewhere only `security-scan-known-php-files.md` pass; unpacked update: `security-scan-update-stage.md`.
- `file_php_retired` (medium): such a file at a place on the Cleanup tool's list (`security-scan-retired-files.md`).
- `file_upload_executable` (critical): a PHP extension in any segment of a name under `data/files/` (`shell.php.jpg` counts), or in `data/layouts/` other than `<page id>.php` and `<page id>.bak.php`.
- `file_picture_php` (high): `<?php` followed by a space or the end inside a picture in the upload folders. `<?=` is not looked for: it turns up by chance in large compressed pictures.
- `file_server_config` (medium, high in the upload folders): a `.htaccess` / `.user.ini` new or changed against the baseline; detail `new` or `changed`. An `.htaccess` that only denies is never one (`pg_security_config_denies_only()`).
- `file_shell_mark` (critical): `pg_security_shell_marks()` (`eval(base64_decode(`, `assert($_`, ...) in a PHP file outside the reference only (a retired one included).

## Which reference does it judge by?
- `pg_security_files_reference()` reads only what the integrity check keeps (`core/file-integrity-check.md`): the dev reference stamped for this host and version, else the cached GitHub tree of the installed build (`pg_integrity_reference_current()`, never another beta build of the same version). It never fetches. Build changes: `security-scan-build-reference.md`.
- No reference: root and `includes/` PHP files are not judged; `file_php_unknown`, `file_php_retired`, `file_shell_mark` close only when the file is gone (`security-scan-no-reference.md`).

## How does the walk run and resume?
- Roots in order: the software folder, `FILE_DIRECTORY_PATH` as `data/files`, `LAYOUT_DIRECTORY_PATH` as `data/layouts` (`pg_security_files_roots()`; `pg_security_place_disk_path()` maps a place back to disk).
- Skipped: `.git`, `data/backups`, `data/temp/restore_<id>`, `data/quarantine` (`security-scan-section.md`), the upload folders inside the software folder (walked as their own roots); symbolic links are not followed.
- `pg_security_files_advance()` walks on from the root and cursor, sorted; `pg_security_files_check()` checks one file. The cursor is the last place done, compared segment by segment (`pg_security_place_compare()`, `pg_security_folder_done()`).
- No job of its own: the maintenance scan's job (`maintenance_scan_job`, heavy lane, lock 600 s, budget `SEO_ANALYZE_TIME_BUDGET` capped by `pg_cron_time_left()`) runs the joined scan on the maintenance scan's schedule (`ui/settings-maintenance-scan-schedule.md`); `security_scan_job.php` only runs that script. A web request needs a Manager.
- Read in 64 KB chunks (`PG_SECURITY_FILES_READ_CHUNK`, #12101), 512-byte carry, at most 32 MB a file.

## Where is the run kept, and what does a finished run do?
- One `config_text` row `security_scan_files` (JSON): started, root, cursor, counts, reference, baseline, the run's config digests, unread, last_finished, last_files, last_reference.
- Every sighting is merged with `pg_security_finding_merge()` and stamps `last_seen`; at the end, rows of the judged kinds still open or ignored with `last_seen` before the run's start become gone, and gone rows past 90 days are deleted.
- A folder there but not listable goes into the state's `unread` and its findings are not marked gone (`pg_security_place_unread()`). A file with a finding is hashed into its detail.

## How does the server-config baseline work?
- The first finished run takes every `.htaccess` / `.user.ini` as it is. Later runs only drop files that disappeared: a new or changed file stays reported until ignored.

Exceptions and tests: `security-scan-test-round.md`.
