---
name: studio-assistant-site-fault
description: A fault of the site while Pinegrap AI's Studio request is carried on ends it with "A system error occurred." and the error record's id, never "could not be reached" (SA7b, after #14983)
---

## What happens on a fault of the site?
- `pg_design_ai_status()` runs `ws_ai_kick()` inside a try; an uncaught Throwable goes to `pg_design_ai_site_fault()`: its line in the error log (`pg_error_write()`), the run's lock `pg_ws_ai_run_<md5 of DATABASE()>` let go, and the request whose step it was (`ws_ai_usage_request()`) ended by `ws_ai_finish_fail()` with `pg_design_ai_fault_sentence()`: "A system error occurred. Error record: <id>" (`pg_error_request_id()`, the id on the log line).
- The sentence is the external API's for a fault (`includes/api/fault.php`), which Claude's calls read the same way.

## Why?
- Symptom (2026-12-11, bug #14983): a missing function killed the status call three times; each poll took the step again (`ai_attempts` counted before the call), and the last read "Pinegrap AI could not be reached or took too long to answer.", a model fault that was none. "Could not be reached or took too long" is the model server's alone.

## What is not covered?
- A fatal error that is no Throwable (memory, time limit) still ends the call; the attempts count gives the request up as before.

Test: `tests/designer_ai_permission_test.php` (the sentence).
