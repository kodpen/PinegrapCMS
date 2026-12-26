---
name: unit-test-copied-functions
description: A test runs product functions beside stand-ins: tests/helpers/function_text.php follows their calls, so no list of copied names breaks in a merge train; which kind a new test uses
---

## Why did a test break in a merge train while the product was right?
- It cut functions out of a product file by a list of names. Another PR made one of them call a function nobody had copied: each PR was green alone, together the copy called an unknown name. It costs a train of about 50 minutes.
- On 2026-12-26 twice: `workspace_tasks_read_together_test.php` (`ws_thread()` began to call `ws_thread_rows()` of the same file) and `workspace_request_steps_test.php` (`ws_step_person_check()` of `steps.php` and three readers of a flow run).

## Which kind does a new test use?
- The file only defines functions and none needs a stand-in: load the real file with `require_once`.
- A called function must be replaced: name only what the test itself calls. `pg_test_functions_followed()` gives those and every function of the same files they call, without the ones the test answers; `pg_test_functions_define()` runs them in a script of its own, beside the functions declared by then.
- An `eval()` of a stand-in class or a small literal is fine.

## What does following the calls not solve?
- A new call into a file the test does not name: name the file too (`'includes/…' => array()` brings only what is called), or add the stand-in.
- A new call that needs a new stand-in, such as another query: the test has to answer it.
- In the runner the product is loaded. A copy then takes the place of the loaded function in its namespace, and may read other settings: `outside_mail_language_test.php` failed that way and keeps its list.

## How are `require_once` and `__DIR__` in a copied function treated?
- `__FILE__` and `__DIR__` become the product file's own path. A `require_once` stays; the third argument of `pg_test_functions_define()` changes the code, to drop it or to replace `mysqli_query(`.

## How many tests still copy by a list of names?
- Counted by a script on 2026-12-26 over the 371 files under `tests/` with an `eval(`: 188 went through a list of names, 179 took a whole file, one function or a piece of a screen, 4 held only their own text. 42 test files now follow the calls.
- The rest are changed when a task opens them, not in bulk.
- `tools/check_pr.php` warns, and never fails, when a new file under `tests/` copies functions by a list of names.

Related: docs/memory/workflow/unit-test-runner.md, docs/memory/workflow/unit-test-module-constants.md
