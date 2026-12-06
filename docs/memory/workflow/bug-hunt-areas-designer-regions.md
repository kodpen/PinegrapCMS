---
name: bug-hunt-areas-designer-regions
description: Bug hunt of the designer region screens (2026-12-06, PR #14006): Create, Edit and Duplicate Designer Region; two faults fixed, two issues opened, what read clean
---

## Which area did the hunt read?
- `add_designer_region.php`, `edit_designer_region.php`, `duplicate_designer_region.php`, `includes/forms/designer_region_form.php` and the name checks they share with common regions (`includes/forms/common_region_form.php`), with their tests.

## What did it fix?
- Edit Designer Region's Save on a region made a common region after the screen opened (list type change, Edit Common Region) wrote it back as a designer region over the content written meanwhile. Now nothing is written and Edit Common Region opens with "This region was made a common region after the screen was opened, …", the mirror of `ui/common-region-edit-save-guards.md`.
- Duplicate Designer Region on a common region id (stale link, hand-typed id) made a designer copy; of a converted common region, a copy of the pre-conversion content. It now hands the id to Duplicate Common Region with the session token (`designer/common-region-duplicate.md`).
- Tests: `tests/designer_region_form_test.php`.

## What became an issue?
- #14009: a region name holding `<` is never drawn (`strip_tags()` in `get_page_content.php` cuts it); the shared name refusal also serves dynamic regions and styles, so it needs a decision.
- #14010: Duplicate Common Region made a common copy of a designer region (outside this area); fixed, it hands the id to Duplicate Designer Region (`designer/common-region-duplicate.md`).

## What read clean?
- Designer role gate and token on all three screens; the id gate (not found, arrays); a taken, blank or long name refused on create and rename; the converted region's Delete and Save guards; the grants deleted with a region; the delete log naming the stored name; `send_to` through `pg_safe_redirect_path()`; name and content escaped with `h()` in the form; the copy's unique name fitting the column.
