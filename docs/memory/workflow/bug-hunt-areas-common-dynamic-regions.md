---
name: bug-hunt-areas-common-dynamic-regions
description: Bug hunt of the common and dynamic regions (2026-12-06, PR #13918): the inline region save's refusals, status codes and repeated page region saves fixed; one issue (#13924); what read clean
---

## What was the area?
- `add_common_region.php`, `edit_common_region.php`, `duplicate_common_region.php`, `add_dynamic_region.php`, `edit_dynamic_region.php`, `get_region_content.php`, `save_region_content.php`, `view_regions.php`, the shared forms (`includes/forms/common_region_form.php`, `dynamic_region_form.php`), `includes/fn/common_regions.php`, the list half of `includes/fn/region_list.php`, their tests.

## What did it fix? (`tests/region_content_save_test.php`)
- The access refusals of `save_region_content.php` were English on a Turkish panel: now `lang()`.
- The edit mode's inline editor (`frontend.src.js`) reads only the answer's status. Every refusal answered 200, and so did a signed-out session (`validate_user()` redirects to the login screen) and a stale token: the editor said "saved" and the content was lost. Refusals now answer 403 (a failed query 500); an inline save is checked first by `pg_region_content_inline_refusal()` (`includes/fn/content.php`).
- A page region opened empty is posted with no id, and the inline editor keeps none after its first save: each later save inserted another row of the same order. The page fills regions by position (`ORDER BY pregion_order LIMIT n`), so every later region moved one place down and the last fell off. Now `pg_pregion_slot_id()` finds the stored row and the save updates it. Two regions saved in one go by two parallel requests can still race.

## What became an issue?
- #13924: Duplicate on a common region made a shared component copies the row's pre-conversion content into a plain region; which behaviour is wanted is a decision.

## What was read clean?
- Name checks on create, edit and the list's quick edit (blank, length, taken, trimmed); the designer-type guard on Save; the converted region's delete refusal and hidden type; the delete log names the stored name; the cregion write checks the designer role and the role 3 grants; the list escapes names and previews; dynamic regions stay administrator-only in the list and the screens; `get_region_content.php`'s only opener (`software_open_edit_region_dialog()`) is never called.

Related: docs/memory/ui/common-region-shared-form.md, docs/memory/designer/common-region-to-shared-component.md, docs/memory/workflow/bug-hunt.md
