---
name: form-option-renamed
description: An option of a form field given another value keeps its earlier answers (rules.earlier): the writers, a rename told from a new option, a swap, the readers, what the save says
module: form_option_names
---

## What happens to the earlier answers when an option is renamed?
- They stay the option's (#19863). A submission stores the option's value of its day, so the save keeps the values an option had in `form_fields.rules.earlier` = `[{"is": today, "was": [latest, …]}]`, at most 20 an option (`pg_cf_earlier_max()`, "Other" too), all of them within 40,000 bytes, the oldest leaving first. No column, no stored answer rewritten.
- Symptom before: a bar of its own in the Summary, "(not in the list)" on Edit Submitted Form, a filter that missed them.

## Who writes them?
- `pg_cf_save_option_names()` (`includes/fn/form_option_names.php`), called before the stored options are deleted by the two writers: `pg_cf_write_field_options()` (the designer, a new page, a release bundle, an experiment, a restored page) and `pg_field_form_save_options()` (Create Field, Edit Field). The copiers take whole rows, `rules` with them.
- The API and MCP write no options of their own: they change the design, and its save is the writer.
- `tests/form_option_names_test.php` lists the files that write `form_field_options`; a new one fails it.

## How is a rename told from a new option?
- By the option's element in the design (`_id`), kept for each stored option in `rules.option_keys`; else by what the editor says it was (`choice.from`, `custom-form-choice-mail.md`); else the same value, or the same label once on both sides (`pg_cf_kept_choices()`). Never by its place.
- Edit Field is a text box: `assets/js/pg_option_lines.js` follows its lines and posts what each was (`options_were`). A line whose text changes is itself; one taken out and one typed anew are two.
- No sure pairing (lines pasted over lines, no script): nothing is kept and the save says so.
- Numbers of a rating or a scale, and a new label over the same value, are no rename. A translation is stored elsewhere and touches no option.

## Whose is a text two options had?
- The option's that has it now, alone; it leaves the other's list and the save says so. So a swap (A and B change texts) mixes nothing: each answer counts under the text it was given. One value two options had, both renamed: neither's.

## Who reads them (`pg_cf_option_today()`, `pg_cf_option_earlier()`)?
- The Summary, a question's filter box, the quiz score (the answer and the Correct Answer), the rules asked of a stored record, Edit Submitted Form and the item page's edit form (today's option, sending back the stored text), the e-mail addresses of a choice (`pg_cf_option_answer_sql()`), Import splitting a cell, a kept submission after an erasure.
- `target_options` (options another pick list shows) is written over.
- The export, Excel, the lists and the API's answers give the text of the day: the record of what was answered, which Import reads back. The API's form fields name `earlier_values` beside each option.

## What does the save say (`pg_cf_option_notes()`)?
- Which answers go on counting, which are another option's now, which stay on their own; and what still names the old text (`pg_cf_option_pointers()`): another field's condition, a filter of a list page or widget, a flow, an application programme. A new place that stores an option's value joins that function.
- Shown by the designer and the Fields list; in the Site Log for a release bundle or an experiment.

## What is not kept?
- A rename before this was in place; a ranking's options (stored as one text, no `form_field_options` row); an option taken out, saved and added again.

## How long does it take?
- MariaDB, 200 options each renamed twice, 50,000 answers: the Summary 0.26 to 0.31 s before, 0.29 to 0.38 s after; a filtered list 4 to 6 ms before, 10 to 11 ms after (three texts asked for).

Related: docs/memory/designer/custom-form-other-reworded.md, docs/memory/designer/custom-form-choice-settings.md, docs/memory/ui/submitted-forms-option-filter.md
