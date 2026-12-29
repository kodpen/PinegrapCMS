---
name: update-check-errors
description: How the software update check reports a failed answer (HTTP status, cURL, invalid), the checks-off state, its single Site Log line, and the one "update available" bell row.
---

## What does a failed update check say, and where?
- `pg_update_check_error_text($details)` (`includes/fn/update.php`, pure, tested in `tests/update_test.php`) gives the one sentence for `curl_missing`, `curl_error`, `http_error`, `invalid_response` and `checks_off`. The Site Log and the settings screen show the same sentence; each starts with a capital letter and none says "daily".
- `software_update_check()` writes the one Site Log line of a failed check; `software_update.php` only shows it (`mark_error('update', …)` on the Updates and maintenance pane). Before #6013 the screen logged the same event a second time, and the function called a manual check "daily".

- An unreachable server (cURL 6, 7, 28) adds what to ask the host for: outgoing HTTPS to api.kodpen.com (`pg_update_check_host_hint()`).
- `software_update.php` returns to `settings_maintenance.php` with no card named: with `pgset-channel` the pane scrolled the answer out of view (#22989).

## How is an error page told apart from a bad answer?
- Since P9 (#12212) only the Kodpen API is asked: `pg_vendor_release_read()` reads the status and problem code. An unusable answer is named by `pg_update_server_error($status, $errno)`: `curl_error` when none came, `http_error` with `http_status` for an error page (500, 503, a 404 without `release_not_found`), `invalid_response` for a 200 that holds no release. `pg_vendor_release_check()` returns the kept answer's `status` for it.
- The update steps' check shows the same sentence. Before, an error page read as `invalid_response` in the Site Log and "No response from the update server." on the Software Updater.

## What happens with SOFTWARE_UPDATE_CHECK false?
- `software_update_check()` returns the `checks_off` error before any request; the manual "Check for Updates" screen says checks are off in data/config.php instead of "There is no update available." Repair Software refuses with `pg_update_repair_checks_off_message()`.
- The update steps' `check` (`pg_panel_software_update()`, `includes/panel/software.php`) asks nothing either and answers "There is no update available." Before #6991 the old api2 path posted to kodpen.com first.

## How many "update available" bell rows does a check leave?
- At most one, settled by `pg_update_notice_set($offered)` (`includes/fn/update.php`, `vendor-api-update.md`): while an update is offered the newest row stays with its read marks and only extras go; one is written only when none is there; an answer offering nothing, or a failed check, takes them all. Rows go through `pg_notification_delete()`, so their read marks go too. The plan is pure: `pg_update_notice_plan()`.
- Before #11438 each answer deleted the row and wrote a new one, so every check and every opening of the Software Updater made it unread again for everyone.
- Before #6121 every check, and every opening of `software_update.php`, added another row while an update waited, and an answer offering nothing left the old one. Test: `tests/software_update_check_notification_test.php`.
