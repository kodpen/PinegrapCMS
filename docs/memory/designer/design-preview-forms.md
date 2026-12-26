---
name: design-preview-forms
description: The forms of a template's preview and tour: a press on Send, or Enter in a field, says that nothing is sent; fields for office use only are left out as on the site; what the preview still draws otherwise
module: design_preview_forms
---

## What does a form's button do in a template's preview?
- It says one line in the live region the cart's line uses (`#pg-preview-note`, `role="status"`): "This is a preview of the template: the form is not sent." (#21777, PR #21799). Before, the button was silent and read as broken.
- Enter in a field does the same: custom form, application with files, newsletter, sign in, register, forgotten password, search.
- A search that asks for another page of the template (the header's, a home page's job search) opens that page, in the tour through the tour; on that page itself it says the line.
- `_pg_tpl_preview_foot()` prints it. A form without a `<form>` element (custom form, sign-in pages) is known by `data-pg-preview-form`, set on the widget by `_pg_tpl_preview_tree()`. A new widget kind that draws fields without a `<form>` joins the list there.
- `form{pointer-events:none}` (`#pg-preview-still`) is for a still, which runs no script; the script takes it off elsewhere.

## Which fields does a preview leave out?
- Those marked office use only, with their label, help text and emptied box (#21778). `_pg_tpl_preview_form_tree()` reads the fields as the save does (`_pg_cf_controls()`) and takes them out with `pg_cf_drop_control_nodes()`, the function the site's drawing uses.
- The empty CAPTCHA box, and a field shown only for some answers while its rule does not hold (`data-pg-preview-shown`, `PgFormRules`); a still draws that field.

## What does the site draw that a preview does not?
- The line with a file box's types and size, "not before" and "from today" days, "required for some answers", "Show this group if", the steps of a stepped form, a start value from the address, the payment step, the required-field messages. No shipped template has steps or groups on such a form (2026-12-26).
- Not forms, and still without an answer: the wishlist heart of a buy box, "Notify Me" for browser notifications, a map's search box.

## How is it tested?
- `tests/design_preview_forms_test.php`: every page a preview shows of every shipped template, and the script's answers in Node.

Related: docs/memory/designer/design-tour-samples.md, docs/memory/designer/custom-form-render.md
