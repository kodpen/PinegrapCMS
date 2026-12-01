---
name: test-samples-antivirus
description: Plan (architect 2026-11-30, from the owner's report that Windows and OneDrive flag a test file as a virus): no test file holds a whole web shell line, samples are joined when the test runs; TS1
priority: 5
---

## What is asked?
- Owner (2026-11-30, the architect's window): "security_scan_files_test.php bu dosya windows tarafından virüs olarak işaretlendi ve vs code da da içeriğini göremedim." and "ayrıca onedrive dan da indiremiyorum".
- What the file is: the unit tests of the Security Scan's file scan. It hands the detector sample lines as quoted strings (`pg_security_text_shell_mark('<?php …')`) and checks the mark it names. Nothing runs a sample, and the file exits unless the test runner loads it.
- Why it is flagged: an antivirus reads the bytes, not the PHP. Lines 41 and 42 are the whole text of a one-line web shell (`assert` or `eval` on a request variable after a PHP tag). The architect's reading: Windows Defender cannot be run in a cloud session, and the name it gave is not known.
- Measured that day with ClamAV 1.5.4 and its official signatures (its self-test string was found): nothing under `tests/`, `tools/`, `docs/`, `includes/` or the root PHP files is flagged. So the mark is Microsoft's: Windows Defender on the computer, OneDrive's scan in the cloud.
- No site gets the file: neither release ZIP holds `tests/` (`release/release-packages.md`).
- What it costs anyway: an antivirus takes the file out of a checkout and git shows it deleted, a synced folder refuses it, and whoever downloads the repository reads "virus" beside the product's name.
- The architect proposed the fix below, not an exclusion on each computer. Owner (2026-11-30, the architect's window): "önerin yerinde". A working arrangement of the tests, not an owner decision.
- Priority 5, the architect's: nothing a site meets; the owner's computer and every Windows checkout.

## Which rule holds after it?
- No file under `tests/` or `tools/` holds a line the Security Scan's own marks find (`pg_security_shell_marks()`): a test joins its sample from parts when it runs, so the detector gets the same text and the file on disk holds none.
- A test keeps it so: it reads every file under both folders with `pg_security_text_shell_mark()` and names the file and the mark.
- Memory tells such a line in words (`core/php-regions-eval-and-content.md`, changed 2026-11-30); a mark's name alone (`waf/security-scan-file-scan.md`) is no shell line and stays.

## What must it never do?
- Weaken a test: every sample reaches the detector, the firewall's rule or the content filter as the text it is today, byte for byte.
- Change the product: the marks, their names (stored in a finding's detail) and the firewall's rules stay.
- Hide a sample by encoding it (base64, rot13, hex): that is what a shell does, and scanners flag it sooner. Plain parts joined with `.`.

## Which steps?
- TS1 (S), tests only: a helper that joins a sample from its parts (the function's name apart from its bracket, `$_` apart from the variable's name); the samples and expected mark names of `tests/security_scan_files_test.php` (lines 40 to 44, 176, 180), `security_scan_round_test.php` (113, 371), `waf_rules_corpus_test.php` (172) and `php_tags_in_content_test.php` (50, 54) written with it; the guard test.

- TS1's PR says it was not tried against Windows Defender: the owner's Windows shows the result after it lands. Its close-out, same PR: the rule to `workflow/`, this file deleted.

## What is not covered?
- `includes/fn/security_scan_files.php`: patterns and the marks' names, no shell line; ClamAV leaves it alone and the report does not name it. An antivirus naming it later is a step of its own: the names are stored values.
- The tests' attack samples of other kinds (SQL, script tags, paths): no report names them.

Related: docs/memory/waf/security-scan-file-scan.md, docs/memory/release/release-packages.md, docs/memory/workflow/unit-test-database-exit.md
