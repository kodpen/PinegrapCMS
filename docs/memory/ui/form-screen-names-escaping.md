---
name: form-screen-names-escaping
description: Form panel screens escape form names, field labels and pick list choice labels; a liveform select takes its labels raw or escaped, option values are passed raw and escaped by liveform
---

## Which form screens escape stored names, and where?
- liveform's `select` escapes an option label (the array key) that comes raw and keeps one that is escaped (#17932), so `$options[h($label)] = $value` and `$options[$label] = $value` both show the name.
- Add/Edit Submitted Form (`includes/forms/submitted_form_form.php`): pick list choice labels. For a collection reference, product or page pick list these are record titles typed by site visitors, product short descriptions or page names; a raw `</select><img onerror>` title broke out of the select on a manager's screen.
- Add Submitted Form and Import Submitted Forms: the custom form list (form_name / page_name).
- Edit Form List View and Edit Form Item View: the form name in the "Displays submitted forms from" line. Edit Form List View also escapes field labels in the "show by default" option and the browse field label.
- Pinned by `tests/form_screen_names_escaping_test.php` (#3491).

## Why is the pick list option value passed raw?
- liveform compares the stored value with the raw option value to mark the selected choice, and escapes the value itself when it prints it (`output-escaping.md`); a pre-escaped value would never match one with an apostrophe or `&` and would show entities.
- Until #13721 the select printed values raw: `12" Pizza` posted `12`, and a stored value outside the list (API, import) reached the panel as markup.

Related: docs/memory/core/output-escaping.md
