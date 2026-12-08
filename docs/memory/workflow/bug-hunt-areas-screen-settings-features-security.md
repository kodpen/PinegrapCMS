---
name: bug-hunt-areas-screen-settings-features-security
description: Screen hunt of the Settings panes Features to Bookings (2026-12-08, #14323): two boxes refused instead of clamped, what read clean
---

## What did the hunt read and open?
- `includes/settings/features.php`, `privacy.php`, `security.php`, `firewall.php`, `api.php`, `appearance.php`, `bookings.php` with their `.save.php` modules, the fold helpers in `includes/fn/*_settings_fold.php` and `features_fold.php`, the folded rows and Modules board script in `backend.src.js`; `tests/settings_whole_numbers_test.php`.
- On a sandbox at 1440 light and 390 dark: each pane, every folded row opened in turn; each pane saved unchanged and read again (no field changed); the Modules board's thirteen switches turned (line and count follow).

## What did it fix?
- Accounts and sign-in › Devices, "Max devices per account": an emptied or lettered box was read as 0 and saved as 1, so with the limit on every member kept one remembered device and the dialog said "saved". Now refused, 1 to 1000, before anything is written (`security.save.php`).
- Features › Images: "Product Image Size Limit", "Resize Files Down To" and "Offer To Resize Files Above" emptied were clamped to 200 px; "Shrink Pictures On Upload Above" and the Artifact Canvas MB box emptied went off. Now refused with the box's own label before the screen's first write (`features.save.php`). Ranges: 200-20000, 0-20000 for the smallest product image and the upload cap, 0 to the MB ceiling.
- Both follow `ui/settings-refused-not-clamped.md`; test: `tests/settings_whole_numbers_test.php`.

## What read clean?
- Every pane's unchanged save round-trips; no PHP notice, script error, overflow or English text on any row at either width. The firewall's own-address and country guards, Secure Mode's HTTPS check, the API Log Retention box, the privacy retention boxes and the booking rule boxes already refuse a bad entry. The page cache lifetime keeps the stored value on a bad entry.
- Left as taste: at 390 px the Firewall's Countries "Restriction" segmented control wraps its third choice onto a second line inside its box.
- No `search` pane exists in the dialog: `includes/settings/search.php` is the settings search index.
