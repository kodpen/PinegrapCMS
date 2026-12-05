---
name: bug-hunt-areas-new-site-design-choice
description: The bug hunt of the new site's design choice and install steps (ND2-ND10), 2026-12-03, #13101: one fault fixed in the run's percentage; what read clean and what was left
---

## What was the area?
- Given on 2026-12-03: the new site's design choice and the install steps built by ND2-ND10 (#12621, #12678, #12732, #12876, #12907, #12953, #12980, #12994, #13004).
- Files: `includes/fn/style_usage.php`, `includes/explorer/handle_recycle.php`, `recycle_bin.php`, `recycle_names.php`, the delete paths of `edit_page.php`, `edit_pages.php`, `edit_custom_style.php`, `includes/install/*.php`, `install/index.php`, `assets/js/pg_install.js`, `includes/fn/design_later.php`, `maintenance_mode.php`, `install_first_day.php`, `install_owed.php`, `feature_pages.php`, `my_account.php`, `install_starter_leftovers.php`, `includes/install_design_template.php`.
- The continued run of a half-finished install was hunted on 2026-12-01 (`bug-hunt-areas-installer-continued-run.md`) and left out; `launch_journey.php` was left to #13090.

## What did it fix? (#13101, tests/installer_run_test.php)
- The installer's progress read "%42" in English too: the run area (`includes/install/run.php`), the host screen's script and the streamed page wrote the sign first by hand. Now `pg_install_ui_percent()` gives "{var:1}%" through `lang()`, so English reads "42%" and Turkish keeps "%42" by its translation; the scripts fill the same text.

## What read clean?
- ND2: the submitted-forms refusal on every page delete path (Edit Page, Pages, the explorer's check, the bin's hard delete), a half-deleted folder reported as partial with its count and the Open Forms action, the style holders (folders first, five names and "N more", binned names unparked, the same rule on the screen and the post).
- ND8: the "being set up" page is maintenance mode's 503 with Retry-After; the starter dumps carry no Page Design Studio style, so a "later" site stays closed until a real design; the row is deleted only when the owner switches the mode on, and nothing else switches it on.
- ND9: the feature pages written once into the first save, undone on any failure, drafts with a draft design; `my_account.php` without an account page.
- ND10: menu items by id and `{path}` address (the starter dumps use only those, `#` columns and the bare `{path}` home link), regions through used regions, folders by every integer `folder`/`*_folder`/`*folder_id` column (all of the starter schema's match).
- ND6/ND7: run rows and their twin in the script, the fault and result blocks, the backup rows and the dump version reader, the lock, upgrade and roll-back states.

## What was left?
- A person who chose "later", then a backup as the source and the starter again, ends on the classic sample site: the switch to a backup sets the design to "standard" and the way back does not restore "later". The Summary shows the change, so it was not taken as a fault.
- After a partly refused hard delete of the folder being viewed, the explorer opens its parent although the folder is still there.

Related: docs/memory/platform/install-design-later.md, docs/memory/platform/install-starter-leftovers.md, docs/memory/platform/install-five-steps.md
