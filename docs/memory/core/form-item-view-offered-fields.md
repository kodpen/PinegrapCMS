---
name: form-item-view-offered-fields
description: A visitor's save from a form item view page writes the fields the page offers, and how those are worked out
---

## Which fields does a visitor's save from a form item view page write?
- The fields the page offers, worked out at the save from the page's layout texts (collections a and b) without drawing it: `pg_submitted_form_page_layouts()` and `pg_submitted_form_page_offers()` (`includes/forms/submitted_form_form.php`).
- Offered: a layout text names the field (`^^name^^`, also inside a condition), or an edit form written by hand on the page prints it by its id (docs/memory/core/form-item-view-own-edit-form.md).
- A value the page's hook code sets is saved; the panel's Edit Submitted Form is not asked.
- The form's rules (shown when, required when) read the stored answer of any other field (`$not_offered`, `pg_submitted_form_posted_answers()`).

Tests: `tests/submitted_form_page_offers_test.php`.

Related: docs/memory/core/form-item-view-edit-access.md, docs/memory/ui/submitted-form-page-edit-was.md
