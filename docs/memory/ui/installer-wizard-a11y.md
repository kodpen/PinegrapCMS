---
name: installer-wizard-a11y
description: Installer wizard (install/index.php) from the keyboard and a screen reader: focus on step change, step status, step line current/Completed, field faults, the announced run, choice cards
---

## Where does focus go when the step changes?
- `pg_install_set_step(step, move_focus)`: Continue, Back and the rail pass `true`, because the panel holding the focused button is hidden. Focus goes to the new step's heading (`h1.pg-install-heading`, `tabindex=-1`; the Design step's `.card-header`); a refused step focuses its first `[aria-invalid]` field, or keeps focus when the refused step is the one already open. The install/upgrade switch calls it without `true`.

## What does the step line say?
- Since ND4 `aria-current="step"` sits on the `li`, as the Step line pattern draws it; only a finished step's `button.pg-install-step` is enabled (a way back), the current and later ones are `disabled`. A finished step's button holds a visually hidden 'Completed' (`.pg-step-done-text`, `hidden` toggled in `pg_install_set_step()`).

## How are the step and its problems announced?
- `#pg_step_status` (visually hidden `role=status`) reads 'Step 2 of 5: title' from the existing keys 'Step' and '{var:1} of {var:2}', counting the steps walked (4 for a backup, `pg_install_show_count()`); the phone's visible line is `aria-hidden`.
- Field faults: the line under the field (`#<field>_error`, named in the field's `aria-describedby`) and `aria-invalid` on the field; a problem without a field is a `.pg-step-problem` `role=alert` line (`platform/install-screen-frame.md`).

## How is the install run announced?
- The run: Install/upgrade start focuses `#pg_run_area` (`pg_install_focus_run()`, the start buttons are hidden); `#pg_run_now` is `role=status`, the bar `aria-hidden` beside its percent; a step row's warning/error icon carries a hidden "Warning"/"Error" in both `pg_install_stream_step()` copies (ND6); every result put into `#pg_run_result` is focused (`pg_install_focus_result()`). `#pg_reinstall_message` is `role=alert` and the reinstall box takes focus.

## How are the choice cards chosen from the keyboard?
- The backups on the Language step's restore way are radio rows (`input.pg-choice-input.radio`, `pg_source_choice`, labelled by the backup's name, described by its date, size and version) in a `role=radiogroup` named "Backups on this server" (`pg_backups_heading`, ND6, `platform/install-run-screen.md`); the new site is a hidden holder chosen by the toggle.
- The design cards each hold a visually hidden `input.pg-choice-input` radio (`pg_design_choice`, labelled by the card title) inside a `role=radiogroup`.
- Tab reaches the chosen card, Space and the arrows choose (`change` clicks the card), Enter is taken over so it does not submit the form.
- `pg_install_select_source()`/`pg_install_select_design()` check the card's radio; a template that cannot be used is a disabled radio, so the arrows skip it. A backup row that cannot be restored is a disabled radio. `#pg_zip_area`, the upload drop area, comes after the rows (`$output_upload_area`).
- A focused card: `.pg-source:has(> .pg-choice-input:focus-visible)` draws a 2px `--pg-primary-ink` outline. A focused palette swatch gets an outline (offset 3px), so the chosen swatch keeps its `--pg-fg-emphasis` ring while the arrows move.

## What pins it?
- Pinned by `tests/installer_wizard_a11y_test.php` (PR "Installer wizard from the keyboard and screen reader", October 2026) and, for the choice cards, `tests/installer_choice_cards_test.php` (October 2026; before it a keyboard user could not pick another starter site, a backup, the upload or a design).
