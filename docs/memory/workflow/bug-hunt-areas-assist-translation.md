---
name: bug-hunt-areas-assist-translation
description: The bug hunt of the assistant box's Translations area (assist_translation.php, 2026-12-08): what was checked, fixed and left
---

## Which area was hunted?
- Translations an assistant job writes: `includes/workspace/assist_translation.php` (proposals, approval, which language and field), its callers in `changes.php`, `assist_jobs.php`, `assist_list.php`, `assist_diff.php`; `assist_card.php` read only.
