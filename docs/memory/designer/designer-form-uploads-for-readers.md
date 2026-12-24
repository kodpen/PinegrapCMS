---
name: designer-form-uploads-for-readers
description: Designed-form uploads open for visitors when a public designed record view or list shows the record and prints the field, and for the sender of the record (get_file.php, includes/record_files.php)
---

## What was wrong?
- `get_file.php` opened a form upload (`files.attachment = 1`) only with folder edit access, Manage Forms, or a classic layout printing `^^field^^`; designed widgets were never asked.

## When does the file open now?
- After the classic checks refuse it, `pg_record_file_designed_access($form_page, $record, $field)` (`includes/record_files.php`) grants it when one `form_item_view` or `form_list_view` widget (older list names too) of the record's form:
  - is public (`pg_sw_form_widget_public()`: public access; a list without viewer filter),
  - prints the field: a text/html/src/alt/href/value/poster binding or `^^token^^` by name, name without hyphens, or label (not a slugified label), or an attachments list ([[widget-lists]]) naming it, or naming none when the field is not office use only; a list only inside its main `loop_area` (`pg_record_file_widget_binds()`: its surround is drawn once with no record), a record view or a list without one anywhere,
  - sits on a page (its own tree, else its style's) outside the recycle bin and the Drafts folder that the visitor may view (`check_view_access()`, as the classic branch),
  - lets the record through its filters: a record view its own, strictly (`record-view-complete-only.md`); a list its detail page's first record view of the form first, then with its own, address filters left out, only `forms.complete = 1`.
- Decision: `pg_record_file_view_grants()` over gathered facts. Order: widgets, bindings, pages (the lists' detail pages and home by id, then one tree scan for the rest). Filters are asked only for a widget on an open page, so refusal time never tells whether a record on a closed page passes.
- Sent `Cache-Control: private`: it depends on the visitor and the record.

## What keeps it closed?
- Filtered-out records, incomplete ones under a list or a public view, a closed filter set (missing field, unknown operator, 51st row, address filter on a record view), a private widget, a viewer filtered list, a binned, draft or unviewable page, a field the widget does not print (a list's surround only).
- Filters only `functions.php` builds: a standard field, the viewer or their e-mail, a date in the site's format, a reference field "is (not) equal to" a value.
- A widget inside another shared component is not found.
- A private upload folder stays closed (its check runs first) to all but the sender (below).
- Comment attachments: out of scope.

## When does the sender of a record open its files?
- `pg_record_file_own_access($file, $user)` (#17755), asked only where a signed-in visitor would get 403 (private folder or attachment). `forms.user_id` is the visitor (no e-mail match); the field is not office use only; the form's page is not binned or a draft.
- A widget prints the field (RSS media must be bound too) on an open page they may view, its filters pass; `submitter_only`, `logged_in` and a viewer filtered list (submitters on) count (`pg_record_file_widget_own()`).

## Why a separate file and not widgets.php?
- `get_file.php` never loads `functions.php` (own `db()`, `output_error()`). So `includes/record_files.php` (gate `PG_FUNCTIONS_DIR` or `PG_GET_FILE`) carries copies of the widget helpers it needs; its header lists them and the functions it may call. Queries via `pg_record_file_rows()` (a failed query keeps it closed).
- `get_file.php` loads it only on the refusal path of a submitted-form attachment.
- A filter the copy cannot build closes, never opens. Change an original and its copy together: the tests compare them.

## Is it the same as the page?
- As in the classic rule, the file opens by name while the page needs `?r=`: a public record view of a private form opens its uploads to anyone knowing the name; keep them in a private folder.

## Where are the tests?
- `tests/record_files_test.php`.
