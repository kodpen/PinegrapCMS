---
name: import-campaign-profiles-hunt
description: Bug hunt of Import Campaign Profiles (import_email_campaign_profiles.php, 2026-12-19, #17034): name matches, missing trigger items, blank lines before the headings; what read clean, what was left
---

## What did the hunt read?
- `import_email_campaign_profiles.php`, the checks it calls in `includes/forms/email_campaign_profile_form.php` (values, text, access, follow, blanked cells, schedule time), the CSV helpers in `includes/fn/core.php` (`pg_csv_open()`, separator, line count, problem list), the profiles export in `view_email_campaign_profiles.php`, `tests/campaign_profiles_import_hunt_test.php`.

## What was fixed? (#17034)
- Two rows of one file with one name (as the column's collation compares it, so "welcome" and "Welcome"): the second wrote over what the first had just written, and the summary said "1 imported, 1 updated" for one profile. Now the second row is listed "Line n: The same name is on line m; only that row was used." (`pg_email_campaign_profile_import_match()`, the screen's `$written`).
- Two stored profiles with one name (made before the form and the API refused a taken name): the row wrote over whichever the database returned first, and a basic user's row was skipped as another user's though one was theirs. The name is now read with `LIMIT 2` and such a row is listed "Two or more campaign profiles have this name; rename one of them first."
- A calendar event, product or custom form that does not exist was saved for roles 0-2 (the access checks pass any id there), and a custom form id could be any page: the profile never sent. `pg_email_campaign_profile_access_problem()` now looks each up first, as the API's `pg_email_campaign_profile_owner_access_problem()` does: "The calendar event does not exist.", "The custom form does not exist.", "The product does not exist."
- A file with blank lines before the headings read the blank line as the header: a PHP 8.1 deprecation (`trim(null)`) and "could not find any valid column names". Blank lines before the headings are passed over; rows keep their file line numbers.

## What read clean?
- The gate: `validate_email_access()`, `validate_token_field()`, `pg_upload_refuse_discarded_body()` and `pg_upload_file_refusal()` with the site's limit; a workbook through `pg_sheet_import_upload()`.
- A UTF-8 byte order mark, a semicolon or tab file, CRLF and CR-only line ends, a Windows-1254 file; headings by `pg_import_heading()` (case, spaces, dashes); an empty file and a file of only headings (no warning, "No campaign profile have been imported or updated.").
- Each row checked whole before any write (values, text lengths, access, the follow ring); a blank enabled, action, format, unit or purpose cell is refused, not stored; the cells the export blanks keep what is stored; every reason and unknown heading escaped with `h()`.
- Line numbers count line breaks inside quoted cells (`pg_csv_row_lines()`).

## What was left?
- A UTF-16 file (Excel's "Unicode Text") is read as bytes with NULs: "could not find any valid column names". The cause is `pg_csv_open()`, shared by six importers: issue #17037.
- A row skipped because the profile is another user's is counted, not listed by line.
