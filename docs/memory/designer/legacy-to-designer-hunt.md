---
name: legacy-to-designer-hunt
description: Bug hunt of the bulk move to the visual designer (2026-12-17): a step that never finishes is given up, pages with a tree keep the body classes; what read clean, what was left
module: legacy_to_designer_run
---

## What was read?
- `legacy_to_designer.php` (report, dry run, Convert, the run's short requests), `includes/fn/legacy_to_designer.php` (report), `legacy_to_designer_plan.php` (dry run), `legacy_to_designer_run.php` (cursor, lock, steps), the job tick in `job.php`, and in `classic_style_design.php` the open, the folder pages, the flip and the refusal.

## What happens to a step that dies every time?
- Each start of a step is written to the cursor first (`pg_ltd_state_attempt()`, `attempt` = index:step and a count) and cleared when it finishes. After `PG_LTD_STEP_TRIES` (3) starts that never finished, `pg_ltd_state_give_up()` skips the style (the set, for `set_design`) with a failed line naming the error log.
- A throw inside a step is caught in `pg_ltd_run()`, written to the error log and counted; the lock is released at once.
- Symptom before: a fatal, a timeout or a throw in one step was retried by every screen request and job tick for ever; the run never ended, and no move to the designer or to a trial design could start ("A move is already under way").

## Which pages get the design-wide body classes?
- The `design` step folds them onto every page of the style: the converted ones as before, and now a page that already had a tree of its own when its root lacks one of them (`pg_ltd_body_classes_missing()`), as the editor's Save folds them onto every tab.
- The column is cleared only when every page took them; a held page or a failed save leaves them on the design, and the editor's next Save folds and clears them.
- Symptom before: a page with its own tree kept the classes only in its stored code, written from the column; the column was cleared, so its next save (or the tree code sweep) dropped them.

## What read clean?
- Role gate (roles 0-1 on the screen, the short requests and `pg_ltd_run_start()`, the starter's role read again each run) and the form token on Convert and on the short requests; names on the report and the kept runs escaped with `h()`.
- A resume: frame parts, common and designer region components and widgets are found again (`pg_ltd_widget_row_where()`, the category markers), a page with a tree is not converted twice, a set's origins are written before each page moves, its design found again by name and time.
- Recycle Bin pages left out everywhere (`pg_designer_not_binned_sql()`); a deleted style or one already a design skipped with its line; the dry run's order and the cursor's (sets first, then the styles alone) agree.

## What was left, and why?
- The lock name `pg_ltd` is per MySQL server, as most of the project's named locks: two sites on one server wait for each other's move. No project rule names locks per database yet.
- Lines and counts of pages saved in a `design` step cut off before its end are lost (the cursor is written after the step); writing it per page would repeat the importer's warnings on the resume.
- A page held during the move stays without a tree while its style becomes a design (`classic-style-to-design.md`), as the editor's Save does.
