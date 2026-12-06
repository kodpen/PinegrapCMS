---
name: bug-hunt-areas-form-list-view-screen
description: Second bug hunt of the Edit Form List View screen (2026-12-06): the page id its save writes to, the Day(s) Ago count, the filter count; what read clean and what was left
module: forms
---

## Which area was hunted?
- `edit_form_list_view.php` and the `pg_form_list_view_*` helpers it calls in `includes/fn/forms.php`, after the first hunt of the same day (`bug-hunt-areas-form-list-view-editor.md`): access checks, the save's rows, escaping.

## Which page does the screen read and write?
- Only `$page['id']`, the page whose folder rights it checked. Before, the access check read `$_REQUEST['page_id']` while the filters, browse fields, page timestamp and redirect took `$_POST['page_id']` and the screen's filter and browse reads took `$_GET['page_id']`. Where `$_REQUEST` takes a cookie after POST (PHP without a php.ini: `variables_order` EGPCS) a user rewrote another page's filters. Guard: `tests/form_list_view_save_page_test.php`.

## What does a Day(s) Ago count accept?
- A whole number from 0, empty is 0 (today): `pg_form_list_view_days_ago()`, `tests/form_list_view_days_ago_test.php`. Anything else shows an error and nothing is saved; the unsigned column used to store `-3` as 0 and round `1.5` to 2. The order and visitor reports refuse the same (`pg_order_report_days_ago_valid()`).

## Why is the filter count read once?
- The check loop cast `last_filter_number` to int, the write loop compared it raw: on PHP 8 `10 <= "3x"` is a text comparison and true, so rows 4 to 39 were written with field ids the check never read, of any form. Both loops now run to one `$last_filter_number`.

## What read clean?
- The page type check (only a `form list view` page), both folder checks, the CSRF token, the order-by and filter field checks against the form's own fields, the escaping of field names, labels, filter values and the JavaScript arrays (operator and dynamic value are ENUMs, the attribute an INT), the collection B write, the `send_to` redirect.

## What was left, and why?
- A crafted post can tick a browse box, or name an order-by field, of a field the screen does not offer (a rich-text area, an information field, a blank label); the list shows that field and nothing breaks.
- A User (role 3) is refused a view whose custom form page was deleted: the form's folder is empty and `check_edit_access()` finds no rights; a Manager opens it. Behaviour, not changed.
