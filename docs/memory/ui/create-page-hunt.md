---
name: create-page-hunt
description: The bug hunt of the Create Page screen (add_page.php, 2026-12-18, #16295): three faults fixed, what read clean, the binned short link name fixed after
---

## What was fixed?
- A basic user (role 3) whose chosen folder was deleted or binned while the form was open got the "Access denied" error page and lost what was typed; a posted array as folder stopped the request (`escape()` of an array). The folder check (`pg_page_form_folder_errors()`) now runs before `check_edit_access()`, so the form comes back with the folder message and the typed values.
- A basic user's custom form contact group or private folder, or a form list / item view's custom form, out of their reach was quietly emptied and the page created anyway (only the activity log said so). The save is now refused with what was typed: `pg_page_type_create_reach_errors()` in `includes/fn/page_type_pane.php` (pure, rights as callables). Edit Page still keeps the stored value and says so (`pg_page_type_properties_for_save()`).
- A type the user may not set was turned into Standard only at the insert, while the name, custom form and number checks read the posted type (a `/` refused for a catalog page that would be saved as Standard). The type is now made Standard right after it is read.
- Test: `tests/page_type_pane_test.php` (`test_page_type_create_reach_errors_…`).

## What read clean?
- Create pages right (`create_pages`) for role 3, the CSRF token, the type list a basic user is offered and redrawn (`pg_page_type_user_may_set()`), the name rules (`pg_page_form_clean_name()`, shared with Edit Page).
- Name in use (`check_name_availability()`; binned pages are renamed `pgbin_…` and free their name), the style checks, the noindex / nofollow / canonical / noarchive / max-snippet columns and their redraw, the site map flag of types never in the site map, the regions of a page without a style.

## What was fixed after the hunt?
- A page with no page style of its own, none up its folders and no Studio layout is an empty page with a 200 to visitors; on a site designed in the Page Design Studio every page made here is one. Create Page now ends on Edit Page, which marks it "Empty page" under the style pickers (`pg_page_form_design_missing()`); the page itself says it to whoever may edit it (`page-no-design-sentence.md`).
- A name held by a short link in the Recycle Bin got the plain "already in use" on Create Page and Edit Page. Both now give the short link form's message, which names the bin: `pg_page_form_name_taken_error()` in `includes/forms/page_form.php` asks `pg_short_link_form_name_binned()` (#16337). Test: `tests/page_form_name_taken_test.php`.
