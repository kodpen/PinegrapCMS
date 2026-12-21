---
name: problem-report-faults-errors
description: Plan problem-report-faults, part errors: PF1 the form class loaded by a bare name, PF2 the move run's missing file, PF3 warnings in the page drawer and the form list feed
---

## Where does this part belong?
- `problem-report-faults.md` is the start file: the sorting, the order, the close-out.

## PF1: the sign-in guard loads the form class by a bare name
- Seen: warning "include_once(liveform.class.php): Failed to open stream", `includes/fn/auth.php`, function `validate_user`, 10 times, one site, three builds, the newest among them.
- Cause: `include_once('liveform.class.php')` on the branch for a session with no user. A bare name is found only while the request's working folder is the software folder.
- Do: load it from `PG_FUNCTIONS_DIR`, there and in `includes/settings/screen.php` (the only other file under `includes/` that does it). Root scripts keep theirs: they run in their own folder. Find which door reaches the guard from another folder and say so in the PR.
- Test: one that fails on a bare-name include of a software file under `includes/`. About 30 lines.

## PF2: the move to the Page Design Studio stops at its regions step
- Seen: fatal "Call to undefined function pg_common_region_component()", `includes/fn/legacy_to_designer_run.php`, function `pg_ltd_run_step`, 160 times, and twice as the General job's part `legacy_to_designer`; one site, the build of 2026-12-16.
- Cause as read: the `regions` case calls the converter of `includes/designer_region_import.php` and nothing on that path loads the file; the run's other helpers load it themselves. A run that reached `regions` in a request where no earlier step had loaded it ended there.
- Do: load the file where it is called; read the run's other cases for the same. Check what the run's report shows for a step that ended in a fatal (`designer/legacy-to-designer-run.md`).
- Test: red first, the `regions` step in a process that loaded only the run's file. About 40 lines.

## PF3: warnings while a visitor's page is drawn
- Feed of a form list view (`get_page.php`, where the form item view page is looked up from the layout): with no form item view page set and no `?r=^^reference_code^^` link in the layout, `$matches[2]` is read unset and the page query's row is null. "Undefined array key 2" and "Trying to access array offset on null", 15 times, one site, two builds, the newest among them. Do: no match or no row is "no form item view page"; the feed keeps what it holds today.
- Comments block (`get_page_content.php`, function `get_page_content`): "Trying to access array offset on null" where `$user['role']`, `$user['id']` and `$user['username']` are read, 20 times, one site, the build of 2026-12-16 only (lines 4878-4910 of commit `4cfa3cd`). A session carries a user name whose row was not read. Do: find the lines today; a session without its user row is drawn as a visitor's.
- Tests: red first for the pure parts; say what a test cannot reach. About 80 lines.

Related: docs/memory/plans/problem-report-faults.md, docs/memory/designer/legacy-to-designer-run.md
