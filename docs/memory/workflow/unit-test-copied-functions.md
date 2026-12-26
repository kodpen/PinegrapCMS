---
name: unit-test-copied-functions
description: A test runs product functions beside stand-ins: tests/helpers/function_text.php follows their calls, so no list of copied names breaks in a merge train; which kind a new test uses
---

## Why did a test break in a merge train while the product was right?
- It cut functions out of a product file by a list of names. Another PR made one of them call a function nobody had copied: each PR was green alone, together the copy called an unknown name. It costs a train of about 50 minutes.
- On 2026-12-26 two trains stopped at `tests/helpers/change_chain_run.php`: #21616 made `changes.php` call the new `change_fields.php`, #21651 the new `change_twins.php`. It now follows the calls through every `change*.php`, so a new file of changes is there by itself.
- The same day `workspace_tasks_read_together_test.php` and `workspace_request_steps_test.php` were mended by hand for the same reason.

## Which kind does a new test use?
- The file only defines functions and none needs a stand-in: load the real file with `require_once`.
- A called function must be replaced: name only what the test itself calls. `pg_test_functions_followed()` gives those and every function of the same files they call, without the ones the test answers; `pg_test_functions_define()` runs them in a script of its own, beside the functions declared by then, with the plain constants they use.
- An `eval()` of a stand-in class or a small literal is fine.

## What does following the calls not solve?
- A new call into a file the test does not name: name the file too (`'includes/…' => array()` brings only what is called), or add the stand-in.
- A new call that needs a new stand-in, such as a query on a table the test has not made (`ws_change_twins_stored()` of #21651): the test has to answer it.
- Naming every file of `includes/workspace/` instead brought about 5,000 functions and half a second to each process: name the files of one topic.
- In the runner the product is loaded. A copy then takes the place of the loaded function in its namespace, and may read other settings: `outside_mail_language_test.php` failed that way and keeps its list.

## How are `require_once` and `__DIR__` in a copied function treated?
- `__FILE__` and `__DIR__` become the product file's own path. A `require_once` stays; the third argument of `pg_test_functions_define()` changes the code, to drop it or to replace `mysqli_query(`.

## How many tests still copy by a list of names?
- Counted by a script on 2026-12-26 over the 371 files under `tests/` with an `eval(`: 188 went through a list of names, 179 took a whole file, one function or a piece of a screen, 4 held only their own text. 45 test files now follow the calls.
- The rest are changed when a task opens them, not in bulk.
- `tools/check_pr.php` warns, and never fails, when a new file under `tests/` copies functions by a list of names.

Related: docs/memory/workflow/unit-test-runner.md, docs/memory/workflow/unit-test-module-constants.md
