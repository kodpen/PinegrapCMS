---
name: software-repair-hunt
description: Bug hunt of Repair Software (software_repair.php) and its shared update steps: what read clean, the fault fixed, what is left
module: update
---

## What was checked?
- Both cards of `software_repair.php`, the gates (administrator, `pg_hosted()`, the 413 guard, `validate_token_field()` on the rerun POST) and the four `software_update` steps with `repair` set (`includes/panel/software.php`).
- `pg_vendor_release_offer()` in repair mode (same version → repair, newer → update, older → refuse), `pg_vendor_release_pick()` across the channels a beta site follows, `pg_vendor_release_message()`, the signature check in `pg_vendor_update_download()` before any file is written.
- Rerun: only a version of `pg_upgrade_rerun_choices()` reaches `config.version`; the count in each option is right; a missing `install/` folder refuses and disables the button. Both cards go to the relative upgrade address.
- The screen on a sandbox at 1440 and 390 px, light and dark: no overflow, no PHP notice, no script error.

## What was fixed?
- The card's first row named the installed version without its beta build, while the Software Updater names it (`pg_update_version_label()`); a beta site now sees the build it repairs.
- Tests: `tests/software_repair_test.php`.
- Not a fault: "Invalid step." and "Crashed." in the update action stay English; the screens only send valid steps (`tests/panel_message_lang_test.php` pins this).

## What is left?
- The replace step picks the Site Log line ("updated" / "repaired") from the request's `repair` flag, not from the pin's `mode`; only a hand-made request can make them differ, and the steps an administrator runs are the same.
- The Repair screen refuses only `SOFTWARE_UPDATE_CHECK === false`, the updater any value but true; `data/config.php` is written with true or false only.
