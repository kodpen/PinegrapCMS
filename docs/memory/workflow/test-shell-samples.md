---
name: test-shell-samples
description: No file under tests/ or tools/ holds a web shell line (Windows Defender, OneDrive flagged one); samples are joined with pg_test_join(), a guard test keeps it so
---

## What happened?
- Owner (2026-11-30): Windows marked `tests/security_scan_files_test.php` as a virus, VS Code could not show it, OneDrive refused to download it.
- An antivirus reads the bytes, not the PHP: quoted test samples were the whole text of a one-line web shell (`assert` or `eval` on a request variable after a PHP tag). ClamAV 1.5.4 flagged nothing that day, so the mark was Microsoft's (Defender on the computer, OneDrive in the cloud).
- No site gets these files (neither release ZIP holds `tests/`, `release/release-packages.md`); the cost is a checkout that loses the file, a synced folder that refuses it, and "virus" beside the product's name.

## Which rule holds?
- No file under `tests/` or `tools/` holds a text that `pg_security_text_shell_mark()` (the Security Scan's shell marks) finds, not even a mark's name like the eval-of-base64 one.
- A test builds such a sample with `pg_test_join('<?php assert', '($_', 'POST["c"]);')` (defined in `tools/test.php`): the function's name apart from its bracket, `$_` apart from the request variable's name. The detector, the firewall rule or the content filter gets the same text byte for byte.
- `tests/test_files_shell_lines_test.php` reads every file under both folders with the detector and names the file and the mark it finds.

## What must it never do?
- Hide a sample by encoding it (base64, rot13, hex): that is what a shell does and scanners flag it sooner. Plain parts joined only.
- Change the product: the marks, their names (stored in a finding's detail) and the firewall's rules stay; `includes/fn/security_scan_files.php` holds patterns and names, no shell line.
- Memory tells such a line in words (`core/php-regions-eval-and-content.md`).

## What was not verified?
- Windows Defender cannot run in a cloud session; the owner's Windows shows the result after the change lands.
