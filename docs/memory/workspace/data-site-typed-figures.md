---
name: data-site-typed-figures
description: A Data table's Site access › Advanced: typed Lowest, Highest and Fixed values take a decimal comma, how the box shows them and how a visitor's refusal names the limit (#23268)
module: data_site, data_site_tab
---

## How are Lowest and Highest read and shown?
- As a cell of the table is typed (`workflow-tables-numbers.md`): `0,05` and `0.05` are both 0.05 on every site; `1.500` is 1500 where the panel writes a decimal comma and 1.5 elsewhere, `1,500` the other way round. `pg_data_site_figure_read()` (`includes/fn/data_site_tab.php`), called by `pg_data_site_form_read()`.
- The box shows the stored limit back the same way, without thousands marks (`pg_data_site_figure_field()`), so opening the tab and saving changes nothing.
- What is no figure (`ten`, `5%`) stays as typed and the save's check refuses it.

## How are the Fixed values read and shown?
- `pg_data_site_fixed_read()` reads the box by its column: a number as a cell; money as an amount (`12,50`), no longer in minor units (`1250`); a date from the browser's own date box, with the time where the column keeps one; the one number of a number list. A status is still typed as its key.
- `pg_data_site_form_read()` does not know the columns: it marks its answer `typed`, and `ws_wtable_site_save()` reads the values once it has them. The API's input carries no `typed` and is taken as it comes.
- `pg_data_site_fixed_field()` writes the box and the pin's tooltip.

## What is stored?
- Machine form, as before: limits as JSON numbers, a fixed value as text (`"0.05"`, `"1250"` minor units, `"2027-01-05 09:30"`). Rules saved before go on working, and the API takes and gives JSON numbers.

## How does a visitor's refusal name the limit?
- `pg_data_rows_checks_refusal()` writes it with `pg_data_site_limit_text()`, as the column's cell is shown: "The value is above 6,5.", 0.00001 in full, an amount with its currency (limits on money come from the API only).
- The mark is that of the language the visitor's page is in (`data_rows.php` is on `pg_tr_request_scripts()`, `core/page-language-figures.md`); the box goes by the panel's language.

## What was the symptom?
- On a Turkish or German site `0,05` in Lowest or Highest refused the save with "A check does not fit…", and a visitor read "The value is above 6.5." or "above 1.0E-5."; the box showed `1.0E-5` too. A fixed `0,05` was refused the same way.

## Where is it tested?
- `tests/data_site_figures_test.php`: both languages, the way back from the box, the sentence, the stored text.

Related: docs/memory/workspace/data-site-access-tab.md, docs/memory/workspace/workflow-tables-numbers.md, docs/memory/core/page-language-figures.md
