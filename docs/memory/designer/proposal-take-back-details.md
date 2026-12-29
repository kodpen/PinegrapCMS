---
name: proposal-take-back-details
description: Take back of an applied Assistant proposal that wrote page details (title, address, noindex): what is kept in steps, when it is refused because somebody changed a detail since, what older rows do
---

## What is kept for it?
- `pg_design_ai_apply_to_page()` stores the page's details before and after the save in the proposal's `steps.details_before` and `details_after` (`pg_design_ai_details_kept()`, `includes/designer_ai.php`).
- Beside the fields the proposal wrote, it keeps those the save changed with them: `noindex` takes the page out of the sitemap too. Before, Take back left such a page out of the sitemap (#23494).

## When is it refused?
- When the tree or one of the kept details is no longer as Apply left it (`pg_design_ai_as_applied()`): code `changed`, "The page was saved again after this change…". The button is not offered then either (`pg_design_ai_revertible()`), nor does a set's Take back touch that page.
- The tree's fingerprint (`after_hash`) does not hold the details. Before, a title, description or address a person wrote since was written over (#23494).
- A detail the proposal did not write may change: it stays as it is.

## What of a proposal applied before that?
- It has no `details_after`: the values are worked out from its operations over `details_before`. What the sitemap switch was before is not stored, so it stays off.

Test: `tests/designer_ai_details_take_back_test.php`.

Related: docs/memory/designer/studio-assistant-details.md, docs/memory/designer/designer-assistant-apply-preview.md
