---
name: install-owed-design-day
description: A design template an installation still owes is given up after a day, with a warning line, instead of being installed over a site worked on since (bug hunt, installer continued run)
module: install_owed
---

## When is an owed design template given up?
- The owed design keeps when the site was put in place (`design.created`, `pg_install_owed_new()`). After a day, the limit of the template's own note (`includes/install_design_template.php`), the step is written down as done with a warning line, and the note is not written again (`pg_install_owed_design_expired()`).
- A state written without the date is not judged.

## Why?
- The template's request removes every page and page style the site has as the starter's, with their form submissions. A door without a screen (a cron or command-line upgrade) leaves the template owed, and the installer opened again days later installed it over a site that had been worked on.

## What does the screen show?
- The installer opened again lists "The design template was not installed: the installation was started more than a day ago, and the site may have been changed since." with the template's name, marked as a warning.
- Test: `tests/install_owed_test.php`.

Related: docs/memory/platform/install-owed-steps.md
