---
name: bug-hunt-areas-appearance-settings-fold
description: Bug hunt of Site Settings › Appearance folded rows (appearance_settings_fold.php, 2026-12-09): the private label switch drawn stale after a save fixed, what read clean, what was left
module: appearance_settings_fold
---

## What was looked at?
- `includes/fn/appearance_settings_fold.php` (order, names, icons, tones, the four lines) against the facts `includes/settings/appearance.php` and `prep.php` hand them, `includes/settings/fold.php` (the open row), `appearance.save.php` for what a save leaves the pane drawn after it. Test: `tests/settings_appearance_fold_test.php`.

## What was fixed?
- Private label branding after a save: the dialog saves and draws the pane in one request, and `PRIVATE_LABEL` (init.php, from the config row) still held the value from before the save. Turning "Use your own branding" on showed the switch off and the row "Off"; the next save of the pane posted it off and removed the logo, stylesheet and footer link defines. Turning it off showed it on with empty fields.
- Now `appearance.save.php` adds `private_label` ('1'/'0') to what it hands `pg_private_label_saved_values()`, and the pane reads `pg_appearance_private_label_on($saved, PRIVATE_LABEL)`, which prefers it. The footer links had the same fix in #11092; the switch was missed.

## What read clean?
- Order Panel look, Dashboard, Rich-text editor, Private label branding; each has a `bi-` icon and a tone; no row asks for attention, so Panel look opens.
- Panel look: acrylic from `advanced_visual_effects`, a blank or whitespace panel CSS is "no panel CSS".
- Dashboard: a stored card style outside the list falls back to the first (`pg_dashboard_appearance()`), so its label always exists; before the upgrade the line is the refresh time alone; a manager has no Dashboard or Private label row.
- Rich-text editor: the count follows the five switches drawn. Every line and name has its Turkish in `includes/local/tr/`.

## What was left, and why?
- If writing `data/config.php` fails, the save has already set `config.private_label`, so the switch and the defines can disagree until the next good save. Rare (the error is shown) and outside the rows; not changed.
