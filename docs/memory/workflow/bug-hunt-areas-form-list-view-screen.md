---
name: bug-hunt-areas-form-list-view-screen
description: Second bug hunt of the Edit Form List View screen (2026-12-06): its access checks, the page id its save writes to, the filter rows; what was fixed and what read clean
---

## Which area was hunted?
- `edit_form_list_view.php` and the `pg_form_list_view_*` helpers it calls in `includes/fn/forms.php`, after the first hunt of the same day (`bug-hunt-areas-form-list-view-editor.md`).
