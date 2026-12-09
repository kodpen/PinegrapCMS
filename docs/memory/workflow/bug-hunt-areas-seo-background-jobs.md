---
name: bug-hunt-areas-seo-background-jobs
description: Bug hunt in the SEO score and SEO structure jobs (seo_score_job.php, seo_analyze_job.php, 2026-12-09): what was fixed, what read clean, what was left and why
module: seo
---

## Which area was it?
- `seo_score_job.php` and `seo_analyze_job.php`, with what they call: `pg_seo_recalculate()`, `pg_seo_refresh_speed()` (`seo.php`), `pg_seo_analyze_batch()` (`seo_structure.php`), `pg_seo_record_recompose()`, the cron helpers. `get_seo_analysis.php` was held by #14601 and not read.

## What was fixed?
- A web run of `seo_analyze_job.php` (a manager opening the address) rendered every page signed in as that manager, with their session and cart, and held their session lock for the whole budget. It defines `PG_ANONYMOUS_RENDER` before `init.php` now, reads the role from the session's account (`pg_session_manager_row()`), closes and empties the session before the first render, as `audit_run.php` does. Crontab and dispatched runs are unchanged.
- `seo_score_job.php` gave each type 60 s without looking at the process's limit: three types and the context builds outlasted a short runner limit under the general job, so pages were never reached and the run never recorded. Each type's budget is `pg_cron_time_left(60)` now.
- With stale rows left (500 a type a run, or the budget) the score job recorded its run and waited a day: a big catalogue took a night per 500 records after the weekly refresh. It asks `pg_cron_due_again('seo_score_job', 60)` until the queue is empty, as the structure job does.
- A record saved while `pg_seo_recalculate()` worked on its batch got the score of its old text marked current, and the edit went unscored until the weekly refresh. The write matches only the row's time as read (`pg_seo_recalc_write_guard()`, pure, `includes/fn/seo.php`); an edited row stays stale for the next run.
- A web run of the score job closes the session after the gate (no render, no session read).
- A web run of `job.php` dispatched the rendering passes as the signed-in manager; fixed after the hunt in #14610 (`platform/background-render.md`).
- Tests: `tests/seo_background_jobs_test.php`.

## What read clean?
- The gates (`pg_cron_is_background_run()`, a signed-in manager on the web), the schema and DOM bail-outs that still record the run.
- Binned pages: the bin is private (`core/recycle-bin-offline.md`), so the structure pass skips them; the score pass scores them but the lists leave the bin out.
- A page whose render fails: marked attempted before the render and caught by `pg_background_render()` (`platform/background-render.md`).
- Speed queueing converges: `pg_seo_refresh_speed()` and the score pass read the same speed map, so a resumed score job empties its queue.

## What was left, and why?
- Two runs at once: no lock, decided in `platform/job-script-claims.md` (the result is the same when repeated).
- `pg_seo_analyze_batch()` recomposes scores after its budget (up to 30 s a type); not measured against a short runner limit, left.
