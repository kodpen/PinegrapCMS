---
name: email-campaign-profile-import-rows
description: Import Campaign Profiles: rows read with no length cap, a row without a name named, the cells the export blanks kept on an update
---

## How long may a row be?
- Header and rows are read with `fgetcsv($handle, 0, …)`: no cap. With 100,000 an unquoted body cell longer than that was cut and the rest of its line read as a row of its own.

## What happens to a row without a name?
- A blank line (`pg_csv_row_blank()`) is passed over. A row with values but an empty name cell is listed "Line n: Name is required"; before, it was dropped without a word.

## Which cells keep the stored value?
- On an update, an empty `body` cell of an HTML profile and an empty `page_id` cell of a plain text one are left out of the write (`pg_email_campaign_profile_import_blanked_cells()`, `includes/forms/email_campaign_profile_form.php`). The export writes them empty; re-importing it wiped the stored body, so a profile turned back to plain text had no text.
- Tests: `tests/campaign_profiles_import_hunt_test.php`. The other row checks: [[email-campaign-profile-row-rules]].
