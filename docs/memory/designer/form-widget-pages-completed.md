---
name: form-widget-pages-completed
description: The update step 11.0.467 that completes the forms of pages showing a form widget: what it adds, when a field stops being required, what it leaves alone, how long it takes
module: form_widget_settle, custom_form
---

## Which pages does the update complete?
- `upgrade_2026_11_0_form_widget_fields()` walks every page on the site that shows a form widget, the Recycle Bin left out (`pg_form_widget_site_pages()`), and settles what the site draws today. A waiting change of a page is not looked at and nothing is published.
- Two kinds were left behind (architect 2026-12-31): a page whose widget stands inside another component never got a form, and a page not saved after its widget changed kept the old fields. In sites since 2026.4.8.

## What does it write?
- `pg_cf_reconcile_page_form()` with `__fields_only` and `__add_only`, the function a save calls. The missing form row, the missing field rows with their choices, their ids in the widget's tree, and a mail text still generated from the fields, which has to name a new one: later it would pass for one the operator wrote.
- A row that is there keeps its name, label, choices and mail addresses. No field, answer or form is deleted, nothing goes to a translation engine.
- A field renamed in the widget: with its row id in the tree the row is found and keeps its old name until the next save; without one the form has both fields (accepted).

## When does a field stop being required?
- When nobody draws it (`pg_cf_ease_undrawn_fields()`): `required` goes to 0 and a `required_when` rule goes, the other rules stay.
- It stays required when a widget set to show this form draws it on another page of the site (`pg_form_widget_names_elsewhere()`), when the page is a `custom form` page (its classic layout prints every row), and when a form widget of the page cannot be read.

## Does a form made by the update send its notice mail?
- No. A new form row has no notice address and `administrator_email` 0, as one made by a page save: its answers are kept, and mail goes out once an address is set. A note under "To do after this update" names the pages of the forms made, five by name (architect 2026-12-31). A form that was there keeps its own mail settings.

## Where is the whole list of the forms made?
- In the Site Log, every page by name, fifty a line; with more than five pages the note says so (architect 2026-12-31: on a site with the form in a shared component they can be hundreds, and their notices stay off).
- A page's form and its place in the list are written in one transaction, and the lines are written at the end. A line already in the log is not written again, so a pass cut there repeats none.

## How does it stop and go on?
- The pages left, the counts and the pages for the note are in `config_text` `form_widget_fields`, kept with each page something was done on, every 100 pages and when the pass has used its 30 seconds; `done` at the end. Without the tables of the forms or the page designs: `install_undone()`.
- One page is one transaction (#24194): cut within it, the next pass finds the page untouched. Before, a cut after a new field's row left the form's generated e-mail text without that field for good (it then passed for one the operator wrote), and a cut after the form's row left the page out of the Site Log.
- Another note tells both numbers with the first five page names; nothing done, no note.
- About 7 ms and 25 queries a page: 1,323 pages in 9.5 s, 1,008 of them short of a field (sandbox, measured 2026-12-31). With 1,300 pages that get a form, the whole update took 11.0 s, 13.1 s before the transaction (one run each, 2027-01-01). A second run writes nothing.

Tests: `tests/form_widget_settle_test.php` (`test_fws_update_*`).

Related: docs/memory/designer/form-widget-settles-pages.md, docs/memory/release/update-steps-left-undone.md
