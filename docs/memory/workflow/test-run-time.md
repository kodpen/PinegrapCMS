---
name: test-run-time
description: What makes the full run of tools/test.php slow (tests that start PHP processes, a tree tokenised once per function), how the runner keeps it short, and how a new test stays cheap
---

## Why did the full run grow from 6 to 30 minutes in December 2026?
- The tests that start a PHP process of their own: `tests/helpers/*_run.php` went from 4 (18 December) to 185 (26th) and 295 (28th). Each such process compiled the whole product again (532 files, about 0.4 s of its 0.44 s), so three quarters of the run was the same files being compiled.
