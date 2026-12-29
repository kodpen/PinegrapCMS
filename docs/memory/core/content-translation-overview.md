---
name: content-translation-overview
description: Start file of the site translation's store and updates: what it is, the decisions that bind it, which memory file holds which part, how a new kind of record text is added
module: translate
---

## What is it?
- A site's texts in its other languages: they are read into `translation_strings`, each place that draws one is a row of `translation_uses`, an engine or a person writes `translations`, and the page is swapped as it goes out. Screen: Translations (`translations.php`); code: `includes/translate/`, the helpers other code calls in `includes/fn/translate.php`.

## Which decisions bind it?
- Every text a translated page draws can be translated, only of records a visitor sees: `decisions-made-product-284.md`.
- "Translate on save" opens a job only from a save by someone who may edit the record, never from a visitor: `decisions-made-product-38.md`.

## Which file holds which part?
- Owner types, who rewrites them, what a deleted page's texts do: [[content-translation-uses]].
- Services, shipping methods, mailing lists: [[content-translation-named-rows]]; calendar events: [[content-translation-calendar-events]]; automatic e-mails: [[translation-automatic-mails]]; a product's texts in answers after the page is drawn: [[content-translation-product-answers]].
- A product group's name and Short Description, and which of the two each place prints: [[content-translation-group-name]].
- Stored HTML cut into texts: [[content-translation-html-pieces]].
- Jobs opened by a save: [[content-translation-owner-save-jobs]] (one record), [[content-translation-record-save-jobs]] (form records); no second job, no text sent twice: [[content-translation-jobs-duplicates]].
- Engines failing: [[content-translation-fallback-engine]], [[content-translation-google-lasting-error]]; a refused or suspicious answer: [[content-translation-result-check]]; an answer that is the neighbour's: [[content-translation-neighbour-answer]].
- The line "Powered by Google Translate" on a page: [[content-translation-attribution]].
- Designer nodes and form records in widgets: `designer/designer-content-translation.md`; the screen: `ui/translations-screen-*.md`.

## How is a new kind of record text added?
- An owner type and its group in `pg_tr_owner_groups()`, its read in `pg_tr_extract_group()` and the list in `pg_tr_extract_all()`, its name in `screen.php`, `context.php` and `activity.php`, the group in the API's enums (`api.php`) and in `ai_content_more_kinds.php`.
- A save scope: `pg_tr_saved_owner_types()`, `pg_tr_extract_owner()`, and the call in each save path of the panel and the API.
- Where the text stands in one line with another, `pg_tr_data_text()` before they are joined.

## How are several answers of one field translated?
- A pick list, check box group or radio group is stored option by option on Translations; a widget and the classic lists print a record's answers as one text joined with ", " (`pg_sw_index_form_data()`). `pg_tr_db_text()` finds no translation of that text and asks `pg_tr_joined_text()`: each part by its own, only when every part has one, so a sentence with commas is never half translated. Until #19239 a dish with two diet tags or more kept them all in the site's language.
