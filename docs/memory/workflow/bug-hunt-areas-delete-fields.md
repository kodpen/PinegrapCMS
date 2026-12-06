---
name: bug-hunt-areas-delete-fields
description: The bug hunt of deleting form fields (delete_fields.php, 2026-12-06): field ids tied to the form named, the variant set template's log, the way back; what read clean, the signature issue left
---

## Which area was hunted?
- `delete_fields.php`: Delete Selected on View Fields for a custom form, a billing or shipping form (Express Order's two), a product form and a variant set's form template. `includes/forms/field_form.php` was read where it is called.

## What was fixed?
- Each posted field id was checked for access alone, never against the form named: a field of another page or product the user may edit was deleted, and a custom form field posted under a product or billing form lost its row while its `form_data` stayed as orphan rows.
- The lookup now carries `pg_field_form_filter()`, the filter View Fields lists the form with; a field of another form is reported ("…because it is not a field of this form.") and kept. A request naming no page, product or variant set is refused with "Record not found.".
- A variant set's form template fell into the page branch: the log said "deleted from page ()" and an UPDATE ran on page_id ''. It is logged as a product form; the owner is touched by `pg_field_form_touch_owner()`, the layout warning by `pg_field_form_layout_warning()`.
- The way back put the posted id into the address raw, read `send_to` without a default and the Express Order form type from `$_REQUEST`; it is built with `urlencode()` and `pg_field_form_express_query()`, the form type from `$_POST`.
- Tests: `tests/delete_fields_test.php`.

## What was read clean?
- The CSRF check, the folder check of a page form, e-commerce access of a product and variant set form, the refusal of a designer form and of a page with no form, the 404 of a deleted product or variant set, the options, target options and product submit rows deleted with the field, a product or billing field's stored values kept (orders keep their answers), a failed `db()` query stopping the request.
- References to a deleted field left elsewhere (a list view's subject field, a browse field, another option's target field) read as empty, the same as after Edit Field's Delete.

## What was left?
- #14099: a classic custom form's Signature field deleted here (and in Edit Field) takes its signed values and drawings while `form_signatures` rows stay; whether to refuse, keep or delete needs the architect.

Related: docs/memory/workflow/bug-hunt-areas-view-fields.md, docs/memory/workflow/bug-hunt.md
