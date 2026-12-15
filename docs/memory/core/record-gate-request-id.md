---
name: record-gate-request-id
description: A record screen's access gate checks the id its handlers read ($_POST on a submit, $_GET on the form), never $_REQUEST
---

## Which id does a screen's role or folder gate check?
- The one its handlers act on: `$requested_<record>_id = $_POST ? ($_POST['id'] ?? '') : ($_GET['id'] ?? '');`, then `$id = is_scalar(...) ? (int) ... : 0;` and the "Record not found." gate on `$id`.
- Screens that do it: `edit_page.php` (folder access), `edit_user.php` (role ceiling), `edit_contact.php` (a role 3 user's contact-group access; its form, delete, save and "Allow again" all read that `$id`), `edit_contact_group.php` (a role 3 user's group access; its form, member count, delete with its xref rows, name check, save and redirects read that `$id`), `edit_menu_item.php` (a role 3 user's menu access; its form, position, delete, save, reorder and redirects read that `$id`).
- The same one source on `edit_field.php`, `edit_arrival_date.php`, `edit_calendar.php` (its calendar access check too), `edit_calendar_event_location.php`, `edit_currency.php`, `edit_custom_style.php`, `edit_designer_region.php`, `edit_dynamic_region.php`, `edit_login_region.php`, `edit_menu.php`, `edit_product_group.php`, `theme_designer.php` and `view_order.php`: every query, liveform index, session key, hidden field and redirect reads `$id`.
- `theme_designer.php` passes it to `prepare_theme_designer_post_data()`; `view_order.php`'s POST actions read it, not `$liveform->get('id')`.

## Why not `$_REQUEST['id']`?
- The gate checks the variable the handler reads, because `$_REQUEST` can be filled from another source.

## Which test holds it?
- `tests/panel_id_gate_test.php`: `test_panel_id_gate_edit_user_checks_handler_id` (no `$_REQUEST['id']` left in `edit_user.php`); the `$_GET['id']` cast scan accepts the `$requested_<record>_id` gate; `test_panel_id_gate_edit_contact_checks_handler_id` (one `$_POST['id']`, in the gate); `test_panel_id_gate_edit_contact_group_checks_handler_id` (one `$_POST['id']` and one `$_GET['id']`, both in the gate).
- `tests/panel_id_gate_test.php`: `test_panel_id_gate_record_screens_read_one_id` (the thirteen screens above: the gate on `$requested_<record>_id`, one `$_POST['id']` and one `$_GET['id']`, no `$_REQUEST['id']`).
- `tests/menu_item_form_test.php`: `test_menu_item_form_edit_screen_acts_on_checked_id` (one `$_POST['id']` and one `$_GET['id']`, both in the gate; no `$_REQUEST['id']`).
