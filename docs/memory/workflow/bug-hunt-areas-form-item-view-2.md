---
name: bug-hunt-areas-form-item-view-2
description: The second bug hunt of the Edit Form Item View screen and get_form_item_view.php (2026-12-10): the {if} block on empty fields, the Hints operators, what read clean
module: forms
---

## Which area was hunted?
- `edit_form_item_view.php` (layout card, Summary, Available variables, save bar), `includes/forms/form_item_view_form.php`, `get_form_item_view.php`. The first hunt of the area: `bug-hunt-areas-form-item-view.md`.

## What was fixed?
- `{if ^^name^^ !== ''} ... {endif}` printed its first part for a field left empty: such a field has no `form_data` row and compared as null, so `=== ''` never held. The page now asks the pure `pg_form_item_view_if_holds()` (`includes/fn/forms.php`), which reads a missing value as `''`; a block without `{else}` no longer reads a missing match group.
- The Hints dialog offered `<=>`, which the page never compared with: a block written with it was dropped whole. The list now ends at `>=`. Tests: `tests/form_item_view_if_test.php`.

## What read clean?
- The screen's gates (form item view pages only, edit access to the page's and the form's folder), the collection B layout read and save, the Summary rows (escaped), the variable buttons and their insert script (code editor, then the field, then the clipboard), the sticky status column and save bar.
- On the page: the `[[...||...]]` conditional, `%%...%%` formats, the check box pair, the in-place edit form's field list, the Back and Edit links.

## What was left?
- The form list view had the same `{if}` faults and the same `<=>` in its Hints; fixed the same way in #14873 (`get_form_list_view.php`, `edit_form_list_view.php`).

## What was not run?
- No database or sandbox: the rule is a pure function with unit tests; the Hints change is one line of text in a dialog, so no screen was opened.
