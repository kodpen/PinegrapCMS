---
name: panel-load-failures
description: Dashboard cards and the SEO detail panel when a load fails: the card retry line, the 401/403 fragment of get_seo_analysis.php, response.ok && !response.redirected in the fetch handlers
---

## What does a dashboard card show when its request fails?
- `pg_widget_failed(id)` in `welcome.php`: the skeleton (`.card-body-placeholder`) becomes a `.card-body.pg-widget-failed` with 'Something went wrong. Please try again.' and a 'Try again' button that puts the skeleton back and calls `pg_widgets_request([id])`.
- Called from the `error` callback of `pg_widgets_one_by_one()`, from `pg_widget_apply()` on a refused answer (status not success, e.g. a widget's 'Access denied'), and for a card missing from a successful batch.
- A batch the server was too busy for or that never arrived (0, 429, 502, 503, 504) is not asked for card by card: that made one request up to one a card. Only a batch answered with something else is (#24263).
- The new dashboard (`pg_dash.js`): a timed refresh or the launch card's second look that fails leaves the drawn figures (`item.drawn`); a load somebody pressed shows "Try again" (#24263).
- A card already drawn keeps its last content: only a card still holding the skeleton is changed. Before this, a failed card outside the refresh list pulsed until the page was reloaded.

## How does get_seo_analysis.php refuse?
- With a status and a short translated fragment ('Your session has expired. Please sign in again.'): 401 when there is no session (checked before `validate_user()`, which would redirect to the sign-in page that fetch follows as a 200), 403 when the GET token fails `hash_equals()` (it no longer calls `validate_token_field()`, whose `output_error()` drew the site's designed error page with its Bootstrap 5.3.8 stylesheets into the panel). Same rule as `core/json-endpoint-rules.md`.
- The per-kind gates answer as plain fragments too: "Access denied." (page without edit access, record behind the forms gate, product or group without commerce rights) and "Sorry, we could not find that record.". No `validate_area_access()` or `validate_ecommerce_access()`: their `output_error()` drew the designed error page into a commerce-only user's SEO card (bug hunt #14601).

## What do the callers accept?
- Only `response.ok && !response.redirected`: the run buttons' handler in `seo.php` (`pg_seo_render_run_script()`), the Details panel's loader `Driver.detailsFrom()` in `pg_list_table.js` (the lists' SEO score) and the run-button copy in `view_folders.php`. Otherwise they show a translated `.alert` (session expired for 401/403/redirect, else a generic line; the run buttons get `.pg-seo-run-failed` under them and are enabled again).
- The File Manager preview `$.ajax` reaches its `.fail` branch on 401/403.
- Pinned by source in `tests/panel_load_failures_test.php`.

Related: docs/memory/ui/dashboard-widget-files.md, docs/memory/core/json-endpoint-rules.md, docs/memory/ui/button-busy-state.md
