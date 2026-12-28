---
name: install-five-steps
description: The installer in five steps (#12678): Language with a new site or a backup, Database, Administrator, Design, Summary; a backup skips Design; no starter folder shown
module: install_first_day
---

## Which steps does the installer have?
- Language, Database, Administrator, Design, Summary (`install/index.php`, panels and rail `data-step` 1 to 5). Owner (2026-12-01, message 170): "Evet, bu akış".
- Before: six steps, Source, Software Language, Site Design, Database, Administrator, Installation, with one card per starter site naming its folder.

## What does the Language step ask?
- The language (`default_software_language`): the panel's language and the new site's words, region and template content. Not chosen yet, it is the language the screen is shown in.
- Under it the country of a new site (`install-country-field.md`).
- Then "A new site or a backup": the card "A new site", "A backup on the server" and, on an unlocked screen, "Upload a backup from my computer"; the unfinished restore notice stays there.
- The new-site card carries the classic sample site's folder (`english_default`) and the chosen language; a template or "later" loads the baseline instead (`install-baseline-path.md`). No folder name is shown.

## What does a backup skip?
- The Design step: `pg_install_steps()` gives [1, 2, 3, 5], Continue and Back step over 4, the step line hides `#pg_rail_design`, the phone line reads "Step x of 4" (`pg_install_show_count()`).

## What does the Summary name?
- Language, country with its currency and time zone, database, administrator and design; for a backup "Restored backup" with its folder instead of the design.
- Under the rows a new site is asked for the problem report (`problem-report-at-install.md`).

## What else changed?
- The screen's frame and its steps since ND4: `install-screen-frame.md`.
- The side card "What is new in this version" is not drawn on a new installation (`get_install_changelog()` removed); the upgrade screen keeps its own card (`$output_upgrade_changelog`).
- A server error opens its step: language and source 1, database 2, administrator 3, design 4, the reinstall question 5.
- Unchanged: the command line installation posts its own `install_from_folder` (`install-command-line.md`), the continued run and the owed-steps result (`install-owed-steps.md`).
- The Database step's server field is "Database server" in its label, its "Database server is required." and the READMEs; the READMEs name the five steps as the rail does (#19028).
- Test: `tests/installer_five_steps_test.php`, `tests/install_first_day_test.php`.

Related: docs/memory/platform/install-overview.md, docs/memory/platform/install-design-step.md, docs/memory/ui/installer-wizard-a11y.md
