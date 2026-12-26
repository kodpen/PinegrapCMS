---
name: submitted-form-import-options
description: Import Submitted Forms and Correct existing records: a cell of a pick list, radio button or check box names an option by value or label, yes and no for a lone box, what is no option is named
module: submitted_form_import
---

## How does a cell name an option?
- `pg_submitted_form_import_choices()`: an item that is an option's value (or one it had before a rename) stays. Else the one option whose value or label it is: written just so, then in another case, then without accents (as a heading is compared, `submitted-form-import-headings.md`). A label two options have names neither.
- A label with a comma is one option too; the longest run of pieces that is a value or a label comes first.
- Reference, product and page fields are looked up as records instead.

## What are yes and no?
- For a check box that is its field's only option a written yes, x or 1 is the tick and a no or 0 an empty box, in the languages `pg_opt_in_answer()` reads. Not for a group or a list: "no" names no option there.

## What of a word that is no option?
- Stored as written, as before, and its line is named in the import's warning (`pg_submitted_form_import_unlisted()`). "Correct existing records" refuses it for a list and a check box.
- An answer of the field's "Other" and an option's earlier value are not named.

## What did it fix (2026-12-25)?
- 300 signatures typed from paper: "no" in the news column stood as a ticked box "no (not in the list)", "yes" was not the option "Yes", and the label as the form shows it was not its value. Nothing was said.

Tests: `tests/petition_campaign_test.php`, `tests/submitted_form_import_test.php`.

Related: docs/memory/ui/submitted-forms-import-hunt.md, docs/memory/ui/form-option-values.md, docs/memory/core/contact-import-opt-in.md
