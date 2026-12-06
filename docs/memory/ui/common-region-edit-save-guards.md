---
name: common-region-edit-save-guards
description: Edit Common Region's Save and Delete: a region made a designer region after the screen opened is not saved, and the delete log names the stored region
---

## What does Save do when the region became a designer region meanwhile?
- Nothing is written. `edit_common_region.php` reads the stored type on Save (not for a converted region, which keeps the common type) and, for `'yes'`, opens Edit Designer Region with the error 'This region was made a designer region after the screen was opened, so your changes were not saved. It is edited here.'
- Why: the GET already sends a designer region to its own screen; a form opened before the type changed on the list or another screen saved it with the posted type (Common by default) and its code through the rich text filter, which strips scripts.

## Which name does the Delete log line give?
- The stored one, read before the DELETE, as Edit Designer Region does. Delete skips the browser's form check, so the posted name field could be blank or edited, and the log named that.

Tests: `tests/common_region_form_test.php`.
