---
name: application-programs-hunt
description: Code bug hunt of application programmes (2026-12-18): the list, Set-up, Open and Close, the site's period check and entry row; two faults fixed, what read clean, what was left
module: application_programs
---

## Which area was read?
- Forms › Application programmes (`view_application_programs.php`), a programme's Set-up, "Open for entries", Close and Delete (`edit_application_program.php`), `includes/fn/application_programs.php`, and the site side: the period check in `custom_form.php` and `edit_submitted_form.php`, the entry row on completion.

## What was fixed?
- "Open for entries" on a programme whose closing time had passed said "The programme is open for entries.", yet the form refused every entry. Now it refuses with "The closing time has passed. Set a later one first." (`pg_application_program_open_missing()`, code `ended`).
- A Set-up save on an open programme could empty the closing time or leave weights that are not 100. The programme then took entries with no end, or was reviewed on broken criteria, though "Open for entries" requires both. Now the save is refused with "An open programme needs these: Period / Rounds and criteria." A draft or a closed programme saves as before (`pg_application_program_save_missing()`).
- Tests: `tests/application_programs_test.php`.

## What read clean?
- Period state: before `opens_at`, from `closes_at` on (the closing minute itself refuses), opens and closes read and printed in the site's time zone (`date_default_timezone_set(TIMEZONE)` in `init.php`, `strtotime()` and `date()` both follow it).
- One entry per submission (`INSERT IGNORE` on the unique `form_id`); the entry row only for a programme with status 1; a draft finished after the close is refused for the submitter.
- Delete only for a draft with no entries, checked again on the server; entries exist only once a programme has opened.
- CSRF on every post, the folder rule on every programme id, the `view` and `filter` values whitelisted before they are printed, every user-facing text through `lang()`.

## What was left?
- "Add a submission" in the panel (`add_submitted_form.php`) and the import write a completed record without an application entry; only the site form, a finished draft and the list's Status add one. Whether a typed-in paper application should join the programme is a product question.
- A forms manager may complete a draft after the close, but a programme with status 2 (closed with "Close") records no entry for it; only a programme still open whose time has passed does.

Related: docs/memory/core/application-review-programme.md, docs/memory/core/application-review-hunt.md
