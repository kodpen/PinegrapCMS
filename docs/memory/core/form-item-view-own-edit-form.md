---
name: form-item-view-own-edit-form
description: An edit form written by hand on a form item view page counts as offering its fields; a field a save refuses is named in the Site Log
---

## Does an edit form written by hand on a form item view page offer its fields?
- Yes: a form drawn on the page that posts to `edit_submitted_form.php` offers each field it prints by the field's id, and its values are saved.
- A field a save refuses is named in the Site Log.

Related: docs/memory/core/form-item-view-offered-fields.md
