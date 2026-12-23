---
name: custom-form-shared-name
description: A form widget in "new form" mode standing on several pages gives them one form name; strangers are numbered; nothing renamed by an update.
---

## What form name does a widget on several pages give?
- One name for all its pages (owner decision, `workflow/decisions-made-product-160.md`). Each page keeps its own `custom_form_pages` row, fields, settings and submissions; only "Waits for a reply" is written to all of them, like the name (`form-awaits-reply-switch.md`).
- Its pages are the `_cf.ids` keys of its controls plus the page it is drawn on (`pg_cf_widget_tree_page_ids()`, JS twin `_cfWidgetPageIds()`). On the server a page whose tree no longer places the widget is left out.

## Where is the name typed and kept?
- Form settings, "Form name"; on two pages or more the line "This form stands on N pages: …" lists them.
- Typing it there sends `form_name_shared` with the page's form settings. The save (`pg_cf_reconcile_page_form()`) keeps the name on the widget, `system_region_config.form_name`, and writes it to every page of the widget that has a form. A page the widget is placed on later takes it at its first save.
- A blank name is never kept.
- Page settings (Edit Page, the designer's Page Type pane) refuse a form name another form holds (`pg_page_type_custom_form_errors()`), but not the pages the widget shares it with: `pg_cf_form_name_held_by()` over `pg_cf_page_form_share_pages()`. Before #15050 every save there of a page of a shared form failed with "The form name that you entered is already in use".
- Changed on one page instead (Edit Page, the Page Type pane, the Pages list), `pg_cf_page_form_name_spread()` gives it to the widget and its other pages. Before, that page alone was renamed and the next designer save brought the old name back.

## How do other forms with the same name fare?
- `pg_cf_number_form_name()` (read by `pg_cf_free_form_name()` and `pg_cf_ensure_form_page($page_id, $name, $share_with)`) lets the widget's pages share the name and numbers every other form `[2]`, `[3]`, as before. A form outside the widget already holding the name numbers the widget's name too.

## What happens without a save?
- A widget never saved with a name (`pg_cf_widget_form_name()` is `''`) keeps each page's present name. No update renames a form.

## What is held by the name, and what stays per page?
- Built by FN1 (#13241). The lists group by it: Submitted Forms (`ui/forms-list-by-name.md`), the dashboard's "By form" (`ui/dashboard-v2-forms-card.md`), the API's form reads (`api/api-forms-by-name.md`); their fields are matched by name, as the widget matches them.
- The page a submission came from is `forms.page_id`; no column was added for it. Nothing collected is moved, merged or renamed.
- Left out: joining the forms of one name into one stored form; a count, per shared part, of how often it was shown (after the release). Notifications and auto-replies stay each page form's own.

Related: docs/memory/designer/custom-form-sync.md, docs/memory/workflow/decisions-made-product-160.md
