---
name: dashboard-v2-forms-card
description: New dashboard Form submissions card (DG7): the gate, a user's folders only, the count with its change, five forms as bars (content forms last, tagged Content), the foot
---

## Where is it?
- Card id `forms`, title "Form submissions", `bi-ui-checks`, category Content after SEO health, width S, period Last 7 Days (Today and Last 30 Days by the pill), no compare setting. Gallery line "Submissions form by form, and the ones not answered yet", sketch `bars`, NEW. In no preset. Plan step DG7 of `dashboard-card-gallery`.
- `includes/dashboard/v2/cards/forms.php` (`pg_dashboard_v2_card_forms()`, pure `pg_dashboard_v2_forms_window()` and `pg_dashboard_v2_forms_rows()`, `pg_dashboard_v2_forms_url()`), renderer `pgDash.renderers.forms` in `assets/js/pg_dash_cards_content.js`, styles `.pg-dash-forms-waiting` beside `.pg-dash-seo-*`; the foot reuses `.pg-dash-found-foot` and `.pg-dash-found-tag` of the DG6 cards.

## Who is offered it?
- Gate `submitted_forms` (not `forms`: that key is the figures' own gate, managers only), `pg_dashboard_v2_forms_gate()`: Submitted Forms' access (role < 3 or `manage_forms`, `validate_forms_access()`), while the Forms module is on (`FORMS`).
- A user (role 3) counts only forms on pages in the folders they may edit: every read goes through `pg_submitted_form_list_access()`, the list's folder rule.

## What does it read and show?
- The period: midnight of its first day to tomorrow's midnight; the period before is as long, just before it (`pg_dashboard_v2_forms_window()`). One query sums both by `forms.submitted_timestamp`; every submitted form counts, complete or not, as the list counts it in that date range.
- Figure: the count, "submissions", and the change against the period before (`pg_dashboard_v2_change()`, "up 14%" good, "down" bad; none when the period before had none).
- "By form": `forms` grouped by `page_id`, the forms that may wait first and content forms (blog, collection, `pg_form_content_sql()`) after, each part most first, five (`PG_DASHBOARD_V2_FORMS_ROWS`), drawn by `pgDash.rows()` as bars. The SQL orders by the content flag before the limit and `pg_dashboard_v2_forms_rows()` keeps that order.
- A content form's bar keeps its count and carries the quiet tag "Content" before the figure (row `tag`, `.pg-dash-row-tag` in `pg_dash.src.css`); it adds nothing to the foot's unanswered tag (RP1, `submitted-forms-answered-filter.md`). A name is `custom_form_pages.form_name`, else the page name, else "Custom Form". A row opens Submitted Forms on that form and the period.
- Foot: when `pg_submitted_form_list_waiting()` counts any (sent whole in the last 24 hours, not answered: the Next up card's Reply row), a warning tag "N not answered in the last 24 hours" linking the list with Not answered and the last 24 hours on; then "Submitted Forms" to the list on the period. The drawing's "not answered for a day" is worded as what is counted.
- Nothing submitted: "No form was submitted in this period."
- A list link sets every filter it does not use back (`answered` empty, `recent` 0, `[All]`...), as the list keeps its filters in the session.

## Tests?
- `tests/dashboard_v2_seo_forms_cards_test.php` (entry, gate, rows and their bound, window, reads), the ids in `tests/dashboard_v2_cards_test.php`.

Related: docs/memory/ui/dashboard-v2-seo-card.md, docs/memory/ui/main-menu-forms-unread.md
