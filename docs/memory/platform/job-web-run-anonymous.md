---
name: job-web-run-anonymous
description: A web run of the general job (job.php, opened by hand) signs nobody in: role read from the session, session closed before any work, dispatched passes render as a visitor (#14610)
---

## What does a web run of job.php do?
- Opened in a browser (not the command line), `job.php` defines `PG_ANONYMOUS_RENDER` before `init.php`, so `initialize_user()` loads no user (`pg_auth_anonymous_run()`), as `audit_run.php` and a web run of `seo_analyze_job.php` do.
- The gate reads the role from the session's account: `pg_user_row_runs_manager_tools(pg_session_manager_row($_SESSION['sessionuserid']))`, managers and up and never a disabled account; otherwise Access denied.
- Then `session_write_close()` and an empty `$_SESSION`, before the first sweep and before the dispatched script.
- The crontab (CLI) run is unchanged: no gate, no session.

## Why?
- The dispatcher may pick a page-rendering pass (`seo_analyze_job`, `seo_a11y_job`, the record pass of the structure job). Before #14610 `job.php` called `validate_user()`, so those passes drew every page with `USER_LOGGED_IN` true and the manager's session (cart, signed-in membership view): the findings depended on who opened it, and the manager's session lock was held for the whole tick (up to 120 s), so their other panel tabs waited.
- With no user, the sweeps write `USER_ID` as empty, as the crontab run always did.

Test: `tests/job_web_run_anonymous_test.php`.
