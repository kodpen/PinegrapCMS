---
name: unit-test-copied-functions
description: A test runs product functions beside stand-ins without a list of names: tests/helpers/function_text.php takes the file whole; which kind a new test uses
---

## Why did a test break in a merge train while the product was right?
- It cut functions out of a product file by a list of names. Another PR added a function to that file and called it from a copied one: each PR was green alone, together the copy called a name nobody had copied.
- On 2026-12-26: `workspace_tasks_read_together_test.php` (`ws_thread()` began to call `ws_thread_rows()`) and `workspace_request_steps_test.php` (`ws_flow_publish_check()` began to call `ws_step_person_check()`). A train stopped by it costs about 50 minutes.

## Which kind does a new test use?
- The file only defines functions and none needs a stand-in: load the real file with `require_once`.
- One function must be replaced: `tests/helpers/function_text.php` takes every function of the file and leaves out the ones the test plays itself. Never a list of the functions to copy.
- An `eval()` of a stand-in class or a small literal is fine.

Related: docs/memory/workflow/unit-test-runner.md, docs/memory/workflow/unit-test-module-constants.md
