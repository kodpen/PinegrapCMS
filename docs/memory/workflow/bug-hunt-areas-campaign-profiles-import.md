---
name: bug-hunt-areas-campaign-profiles-import
description: Bug hunt of Import Campaign Profiles (import_email_campaign_profiles.php, 2026-12-06): three faults fixed, #14067 opened, what read clean
---

## Which area did this hunt read?
- `import_email_campaign_profiles.php`: columns read, the row checks (`pg_email_campaign_profile_values_problem()`, `…_text_problems()`, `…_access_problem()`, `…_follow_problem()`), duplicates and existing profiles, converted profiles, the result counts and warnings, large files and the time limit, rights; against the export in `view_email_campaign_profiles.php`.

## What did it fix?
- An unquoted cell over 100,000 bytes (a long plain text body) was cut by `fgetcsv($handle, 100000, …)` and the rest of its line read as a row of its own. Header and rows are now read with length 0, as Import Submitted Forms does.
- A row with values but an empty name cell was skipped like a blank line and never named. It is now "Line n: Name is required"; a blank line (`pg_csv_row_blank()`) is still passed over.
- The export writes an HTML profile's body and a plain text profile's page empty; re-importing an unchanged export wiped the stored body, so a profile turned back to plain text had no text. An empty cell of that column is left out of the update (`pg_email_campaign_profile_import_blanked_cells()`, `includes/forms/email_campaign_profile_form.php`).
- Tests: `tests/campaign_profiles_import_hunt_test.php`.

## What was left, and why?
- A text cell ending in a backslash (`C:\dir\`) is exported as `"C:\dir\"`; the import's backslash escape (`csv-escape-argument.md`) reads the quote as text and runs into the next row. Export side and escape choice: issue #14067, not this file.
- Two rows of one file with the same new name count as one imported and one updated; harmless, left.

## What read clean?
- Rights (`validate_email_access()`, the token, a basic user's rows of another user's profile skipped and counted), the converted-profile refusal, follow rings across rows (the follow map kept current), period and base forced to "after action" outside calendar events, midnight stored as `00:01:00`, the export-only columns skipped, the 9999 s time limit, the line numbers of multi-line cells.
- Not run: the loop needs a database; source checks and the pure function pin the fixes.

Related: docs/memory/ui/email-campaign-profile-row-rules.md, docs/memory/workflow/bug-hunt-areas-csv-import-export.md
