---
name: settings-modal-autofill-lock
description: Settings autofill prevention, dialog and settings_<key>.php pages: readonly latch of text fields in cards and drawers, the stamp over cards and $pg_settings_modals, no fake password field.
---

## Why do text fields arrive locked?
- `pgSettingsFill.latch()` / `unlatch()` (`assets/js/backend.src.js`) put `readonly` + `data-pgro` on every text `input`/`textarea` of the form's `form.elements`: a card's, a drawer's, a sheet's (drawer fields join by `form=`). The first trusted `pointerdown` / `keydown` (document, CAPTURE phase) unlocks, and so does a `focusin` within 1200 ms of one, since masks and the time picker bind on focus.
- Both the Settings dialog (`pgSettingsModal`) and the page screens (`#pg_settings_page_form`, the guard after `pgSettingsRestore` in backend.src.js) latch. Before #13020 the page screens latched nothing: a drawer fill there was saved with the next Save.
- A led focus follows a key (Tab) or a press on that field, its label or a widget that is no form control. A script's `focus()` raises a trusted `focusin` too, so a focus nobody led leaves the field shut (#9086).
- The lock comes from the script, not the server: if the script fails the field types as usual.
- Checkbox / radio / select ignore `readonly`, so they are skipped. A field the screen locked itself carries no mark and stays locked.
- Bootstrap paints `[readonly]` grey, so `[data-pgro]` takes the colour back.

## What does `pg_settings_stamp_autocomplete()` do?
- Lives in `includes/settings/drawer.php` (loaded by `settings_pane.php` and `screen.php`). Runs over the cards AND `$pg_settings_modals` in `fragment.php` and `screen.php`, so a field added to a drawer later is covered. Before #13020 the drawers went out unstamped: the system e-mail drawer's Hostname, Username and Password read as a sign-in form and a manager wrote "admin" into Hostname and Username.
- Stamps `autocomplete="pg-no-autofill"` (`"off"` is not enough) unless the control names a token (the SMTP user names keep `new-password`, `smtp-settings-keyboards.md`), and the vendor opt-outs `data-lpignore`, `data-1p-ignore`, `data-bwignore`, `data-form-type`, once. `<script>` blocks are skipped: a double-quoted attribute would end a JS string.
- The polite half of the defence; the restore (`settings-modal-autofill-restore.md`) does the job.

## Why is there no fake password field?
- A hidden `type="password"` input tells a password manager "this is a login form": Kaspersky typed the saved username into the support e-mail field ("admin"). Removing it stopped the filling. Do NOT put it back, in the dialog or on the page (`screen.php` keeps only the text decoy).

Tests: `tests/settings_drawer_autofill_test.php`, `tests/settings_modal_autofill_test.php`.
Related: settings-modal-autofill-restore.md
