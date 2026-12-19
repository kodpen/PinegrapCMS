---
name: security-scan-accounts-hunt
description: Security Scan account and settings rules bug hunt (2026-12-19) - what was fixed, what read clean, what is left
module: security_scan_accounts
---

## What was read?
- `includes/fn/security_scan_accounts.php` and `tests/security_scan_accounts_test.php`; the merge and close in `security_scan.php` and `security_scan_section.php`; `pg_php2shell_status()`.
