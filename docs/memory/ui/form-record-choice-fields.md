---
name: form-record-choice-fields
description: Add / Edit Submitted Form's pick lists, radio and check box groups: the hidden field before a group, every option of a shared label, the default radio button
---
## Which choice groups get a hidden field first?
- `pg_submitted_form_group_hidden_field($field, $existing)`: a check box group on both screens, and on a new form also a radio group and a multiple pick list. It comes before the group, so a checked value of the same name replaces its empty one.
- Edit: the save replaces only fields found in the post. Add: a group left empty posts nothing, so after an error elsewhere it had no liveform entry and drew its default again; an unticked default box came back ticked and was saved so (bug hunt of 2026-12-05). Radio and pick list stay without it on edit, whose required checks read only posted fields.

## How are pick list options and default radio buttons drawn?
- `pg_submitted_form_pick_list_options()` keys each option by its place and passes `'label' => h(label)`: keyed by the label, two records or options of one name showed as one (bug hunt of 2026-12-05).
- `pg_submitted_form_radio_checked($option, $start)`: the option holding the start value, else the option marked default (`default_selected`, how a designed form stores its checked radio). Tests: `tests/submitted_form_choice_fields_test.php`.

Related: ui/submitted-form-shared-form.md, ui/form-option-values.md
