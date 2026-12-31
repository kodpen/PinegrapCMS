---
name: form-widget-settles-pages
description: A form widget written by any door settles the fields of every page showing it, inside another component too: which doors, the answers question, pages the saver may not edit
module: form_widget_settle, custom_form, form_answers
---

## When do the fields of a page follow its form widget?
- When the widget is written (PR #23810; architect 2026-12-31), not when the page is. The widget is a shared component: its change is on the site at once.
- Symptom before: a page not written with the widget refused its visitors for a required field that was gone ("Phone is required."), or one that was renamed, and an added field had no row, so its answer was lost.
- `pg_form_widget_settle()` calls `pg_cf_reconcile_page_form()` with `__fields_only` for each page showing the widget, of any design, the Recycle Bin too, from the page's stored tree.
- The page's row stays, and its form's: name, switched off, addresses. Only a mail text generated from the fields is written new, as at a page save.
- A page the same save writes after it finds its rows and choices as they should be and writes none (`pg_cf_row_holds()`).
- Its save with 40 to 50 pages: 0.3 to 0.75 s, 65 queries a page (measured, confirmed 2, 2026-12-31).

## And a form widget inside another component?
- It counts as one the page places itself. Before, the page drew the form but had no rows, and a visitor's answers were refused ("page not found") and not stored. Possible since 2026.4.8, which lets components nest.
- One walk downwards: `_pg_cf_page_form_widgets()` over `pg_shared_component_reach_read()`, eight deep as the page draws, each component once, in page order. The way back: `pg_shared_component_holders()`. In the editor: `_cfWidgetsOn()`.
- A plain component that gains or loses a form settles its pages when it is written, and asks about answers as a widget does (`pg_form_component_forms()`, `holder`). The design assistant's write of a component never asks and deletes no field (`hold`).
- Each entry says `nested`. `_pg_cf_page_direct_forms()` leaves those out: a copied page keeps sharing them (page copy, API `copy_from`, the Workspace's new page), and who may read a page's form in the designer does not change.
- Pages left behind before it: the update completes them, `form-widget-pages-completed.md`.

## Which doors write a widget?
- The panel's `shared_component` `update` (the designer's save) and `update_config`, Find & Replace, and `pg_designer_resolve_tab_refs()` (a page made in the same save). A new door that changes a form widget's controls calls it too; one that changes only names, addresses or ids does not. No API or MCP call writes a form widget's own tree.
- A writer of a page that writes no form itself calls `pg_form_page_settle()` after its save (`form-widget-pages-hunt.md`).
- `update_config` settles only when the form itself changes (`pg_form_widget_form_changes()`), with `hold`: no field is deleted, because the editor may hold controls it has not saved.

## What about answers?
- `update` asks as in `designed-form-answers-kept.md`, naming the pages; the widget is not written before the answer.
- A page closed to the person (`pg_form_widget_closed()`: open in another person's editor, a folder without the right, the Recycle Bin) is not asked about: the question is taken off it and its answers stay (`designed-form-question-retired.md`), whatever ids the request names.
- Find & Replace never asks: a field that would go stays with its answers, not required.

## How does a rename stay a rename?
- The server writes the row ids into the stored tree for pages the editor has not open. A tree sent without them gets them back by element (`pg_form_widget_carry_ids()`).
- An option on a form that has not stored option elements yet is recognised from the tree before the write (`pg_form_widget_options()`, `pg_cf_options_were()`); its address stays.

Tests: `tests/form_widget_settle_test.php`.

Related: docs/memory/designer/custom-form-sync.md, docs/memory/designer/designed-form-question-retired.md
