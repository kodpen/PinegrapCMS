---
name: import-users-hunt
description: Bug hunt of Import Users (2026-12-11): long e-mail addresses, contact cells changed without a word, a file without rows, what read clean; a refused file keeps the role, rights and groups
module: user_write
---

## Which area was hunted?
- `import_users.php` (upload, headings, check loop, writing loop, rights, contact groups, "Notify User"), with `includes/forms/user_form.php`, the contact cell readers in `includes/fn/ecommerce.php` and the workbook question of `includes/fn/sheet_import.php`.
- Sandbox: the screen at 1440 and 390 px, light and dark: empty, a refused file (long address, invalid address, taken name, row without address), a file with a row of every kind (spaced address, long user name, 80-letter last name, "maybe", an unreadable date), a file of headings only.

## What did the hunt fix?
- An address over 100 characters passed `validate_email_address()` (no length): a strict server stopped the import halfway at the user INSERT, after earlier rows were written; a lenient one cut it past the in-use check. Now refused by line with the user name's length check (`pg_user_import_row_problems()`).
- Contact cells went through `pg_import_contact_cell()`, which drops the problem and knows no lengths: a long last name was cut to 50, "maybe" stored as no, "31.12.2026" (in a month-first site) as no end, a taken affiliate code emptied, all under a green "N users were imported". Now `pg_user_import_contact_row()` and a 'Line n' warning on View Users, as Import Contacts.
- A file with only headings or blank rows gave a green "0 users were imported"; now refused on the screen with the reason.

## What read clean?
- Role check (`pg_user_form_role()`, a manager's hidden role 3), private folder dates, trimmed address and user name in both loops, rows repeating an earlier row named, the separator and BOM, the workbook sheet question (re-posts every field), the "New Account" mail (set password link, `'secret'`, failed sends named), static contact groups only.

## Does a refused file keep what was chosen?
- Yes (issue #15121). Every way back to the screen in the POST branch calls `$liveform->add_fields_to_session()` first; the GET branch reads the kept fields through `pg_user_import_choices()` (`includes/forms/user_form.php`, pure, tested in `tests/user_form_test.php`): the role card, the folder trees with their expiry dates, page types, item boxes, switches, the rows' gate state (`counts`), both contact group lists, start page, reward points, badge and "Notify User".
- A page type left unticked is drawn unticked: the function gives '0', since `get_page_type_checkboxes_and_labels()` ticks an empty value.
- `get_acl_folder_tree()` takes the typed dates as its last argument (`$expiration_dates`); a folder without one still reads the stored date.
- Before, the role went back to User and every right, group and "Notify User" was reset; a missed one imported every user without it.
- An invalid expiry date still stops on the error page with "Go back" (`pg_user_form_check_expiry_dates()`): the browser keeps the form there.
