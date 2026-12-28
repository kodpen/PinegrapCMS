---
name: form-option-renamed-lists
description: A designed list, record page and feed after a choice is renamed: address and fixed filters, order, search, conditions, files, what is left
module: form_option_answers
---

## What does a list find after an option is renamed?
- "Is equal to" an option, from the page address or fixed, takes the answers given under every name the option had; "is not equal to" leaves the same ones out (`pg_cf_option_answers()`, `includes/fn/form_option_answers.php`, #20707). An old name asks for the same records as today's.
- Architect (2026-12-25): the old address goes on working, the page prints today's name, the stored answer stays as given; a name given to another option later is that one's alone.
- Before: today's name listed nothing, the old one the old answers, and no address listed the option whole.
- There is no "is one of" operator. "Contains" and the size operators compare the stored text as before.

## Which option does a value name?
- The one written exactly so; else those the collation holds for the same text (case, accents; the dotless ı is a letter of its own). A value that names none is compared as it is: an option taken out keeps its answers under its text.
- An answer written exactly as another option is not counted, whatever the collation says ("Istanbul", "İstanbul").
- Old and today's name are one page: canonical, title and `^^__filter_value^^` carry today's name. On an office use field they stay as asked, so an old name does not tell the new one.

## What else reads the names?
- The printed answer in a list's rows, the record page, a list of the field's values, a referenced record's field, the record's title and description and the feed's category (`pg_cf_option_rows_today()`). A link valued from the record carries today's name.
- The order by the field, also of a place list (`pg_cf_option_today_sql()`); the search box finds the printed name and the old one.
- "Show only when": a condition on the old name reads as today's (`pg_cf_option_tree_today()`), outside the widget too (`pg_page_fact_holds()`), and in the records a tree list reaches.
- `record_files.php` asks the same as the list, so an upload opens for the records the list shows and no others.

## What is left?
- On purpose, not to be reported again (architect, 2026-12-25): the classic Form List View and Form View Directory (no shipped template filters one by a choice), the filter "contains", and an "Other" whose words were changed.
- The classic Form List View, its feed, sitemap and search entries, and the Form View Directory compare the stored text; the save still names their filters (`pg_cf_option_pointers()`).
- "Other" reworded: its answers print as they were given.
- The titles of the recent comments list and a record page's own title field, when that field is a choice.
- The site search holds the drawn page: the new name is found after the next index run.

## What does it cost?
- MariaDB 10.11, 3,000 records: a filter counts in 6.5 ms (7.4 before), check boxes 13.5 ms (13.3); with 200 options renamed twice 7.5 ms. The order by the field 9.8 ms (9.0), with those 200 options 39 ms.

Tests: `tests/list_filter_renamed_option_test.php`.

Related: docs/memory/designer/form-option-renamed.md, docs/memory/designer/form-list-url-filters.md, docs/memory/designer/form-list-overview.md
