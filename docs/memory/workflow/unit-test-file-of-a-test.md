---
name: unit-test-file-of-a-test
description: tools/test.php runs a test under the file that declares it, so a test file another one requires (at its top or inside a test) still runs; before #16948 its tests were skipped in the full run
---

## Which file does tools/test.php run a test under?
- The file that declares it (`ReflectionFunction::getFileName()`), each test once, in declaration order. A test file may `require_once` another test file, at its top or inside a test, for its helpers.

## What went wrong before?
- The runner took a file's tests as the functions its own `require_once` declared. A file loaded earlier by another test file (`workspace_flow_templates_hunt_test.php` required `workspace_flow_templates_test.php` inside a test) declared nothing on its own turn, so its tests were skipped whenever the requiring test had run: green in the full run, red under a filter that left the requiring test out (`php tools/test.php forms`, #16948).
- Four stale assertions had hidden that way, written before unusable flow templates stayed listed (`workspace/workspace-flows-template-unusable.md`).

## What does a test file that requires another need?
- Nothing: the required file's tests run under its own name, and the requiring file runs only its own. Never copy a file's tests to make them run.
