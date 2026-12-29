---
name: field-name-from-accented-label
description: The name made from an accented label (Prénom is prenom, not pr_nom): which names are stored, which are worked out from the label at reading, how the old spelling is still found
module: widgets
---

## What name does an accented label give?
- `prenom`, `telephone`, `ano`, `strasse`, `grosse`: the letters of `pg_transliterate_to_ascii()`, then `pg_sw_slugify()`. The browser's twin is `_sdPlainLower()` with `_SD_ASCII_LETTERS`; a test tries one list of labels on both.
- Until #23425 only Turkish letters (with "ü", "ö", "ç") were known, so another accent left a hole: `pr_nom`, `t_l_phone`, `a_o`, "Straße" `stra_e`. Turkish names did not change (`yazar_adi`, `aciklama`).
- A capital "Ÿ" or "ẞ" still leaves a hole, on both sides: the letter table has neither.

## Which names are stored, and stay as they are?
- A form control's `name` (`_cfSuggestFieldName()`, a question table's rows): made once in the browser.
- A widget's name (`_swSlug()`, its server twin `pg_ltd_slug()`) and an e-mail design's page name (`pg_email_design_page_name()`).
- Only new ones have the new spelling; nothing rewrites an old one.

## Which names are worked out from the label at reading?
- The values of a record in a designed list, a record view, a related record and the upper list of a tree: `pg_sw_index_form_data()`. A field answers its name, its label, `pg_sw_slugify()` of the label (`pr_nom`) and then the new spelling (`prenom`).
- The renamed options of a field: `pg_cf_option_tokens()`, the same names.
- So `^^pr_nom^^` in a design saved before keeps printing. Never change `pg_sw_slugify()` itself: it is what those designs were written with.

## What if two labels meet in one name?
- The new spelling is `spelled` of a field in `pg_sw_filter_form_fields()`. It is '' when any field of the form already answers that name, or an earlier field has the same spelling. "Pré" beside "Pre": `pre` is "Pre", `pr` is still "Pré".
- A record without an answer in "Pre" prints nothing for `pre`, not the answer of "Pré": the form decides, not the record.
- `submitter_name` and `record_like_count` never yield to a spelling (`submitted-form-system-fields.md`). So `_swFieldKeySlug()`, `pg_record_file_slug()` and `pg_sw_form_field_identifiers()`, which only settle that, know the old spelling alone.

## What does a new query of record values need?
- `form_fields.page_id AS field_page_id` beside `field_name` and `field_label`: without it the rows answer the old names only.

## Are Data table columns named from their label?
- No. A designed page binds a column by its id (`__data_col_<id>`), so an accent changes nothing (`data-view-widget-binding-list.md`).

Tests: `tests/field_name_accented_label_test.php`.
