---
name: unit-test-file-of-a-test
description: tools/test.php loads each test file in a scope of its own and runs a test under the file that declares it, also when another file required it; a file without a test makes the run red
---

## Which file does tools/test.php run a test under?
- The file that declares it (`ReflectionFunction::getFileName()`), each test once, in declaration order. A test file may `require_once` another test file, at its top or inside a test, for its helpers.

## What went wrong before?
- The runner took a file's tests as the functions its own `require_once` declared. A file loaded earlier by another test file (`workspace_flow_templates_hunt_test.php` required `workspace_flow_templates_test.php` inside a test) declared nothing on its own turn, so its tests were skipped whenever the requiring test had run: green in the full run, red under a filter that left the requiring test out (`php tools/test.php forms`, #16948).
- Four stale assertions had hidden that way, written before unusable flow templates stayed listed (`workspace/workspace-flows-template-unusable.md`).

## What does a test file that requires another need?
- Nothing: the required file's tests run under its own name, and the requiring file runs only its own. Never copy a file's tests to make them run.

## Can a test file's own variables change the run?
- No: `pg_test_file_load()` loads each file inside a function, so a variable at its top is the file's own. A value its tests read as a global is written at the top as `$GLOBALS['x']`; a tool a test loads asks `isset($argv[0])` before it reads `$argv` (`tools/build_address_order.php`).
- Symptom fixed: `foreach (array(…) as $file)` at the top of a test file changed the runner's `$file`; none of its 15 tests was counted and the run, and CI, stayed green.

## What happens to a test file that declares no test?
- The run is red and prints "STOPPED: <file> declares no test.", with a filter that matches the file's name and with `--parts` too (`pg_test_parts_total()`).
