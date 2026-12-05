---
name: api-form-record-view
description: GET /forms/{id}/record-view and MCP tool forms_record_view (FP4): page, design, bound parts in drawn order, body, live_when, lists; a submission's visible, preview_url and preview_kind
---

## What does the frame answer?
- `api_form_record_view()` (`includes/api/resources/form_record_view.php`, `forms:read`, the folder rule), MCP tool `forms_record_view`. Built once per form per request by `api_form_frame()`.
- `page` `{id, name, url_pattern}`: `api_form_record_page()` (designed view first, then a classic form item view page); null when no public page shows a record.
- `design` `{framework, name}`: the record page's own design, else its folder's (`get_style()`).
- `lists` `{name, url}`: public pages whose list widget (`form_list_view` and its older type names) shows the form to every visitor, folder public, not a draft, archived or binned.
- A classic form or a form without a designed view answers `page`, `design`, `lists` and empty `parts`, null `body`.

## Where do parts come from?
- The designed view's tree (`shared_components.tree_json` of the `form_item_view` widget `pg_ap_record_page()` finds), walked depth first: a node whose `_bindings` text, html, src or href names a field of the form. A list inside the view (`loop_area` with a `source`) and a placed `shared_ref` are other records: skipped.
- `element`: a content heading's own `h1`-`h6`, paragraph `p`, link `a`, image `img`, text `span`; a semantic node its `tag`. `heading_level` from it.
- `picture` on an image: `width`, the nearest px `width`/`maxWidth` on the node or a parent; `ratio` from `aspect`, the old `aspectRatio` box (`16x9`) or px width and height. A Bootstrap column class is not a pixel width: null.
- `role`: the form's own (`api_form_field_roles()`, FP3); then `body` for the one rich text field bound with text or html (two bound: no body), and `publish_date` for the field a `not_in_future` condition names. FormField's `role` still gives null for both: they are facts of the design, not of the field.
- `body` `{field, width}`: that field and its part's px width.

## How is live_when read?
- From the designed view's filters (`pg_sw_record_view_filters()`, what `pg_ap_published_records()` calls published); with no designed view, the filter rows every public list carries alike (`api_form_common_filters()`).
- Kept, by `api_form_live_when()` alone (`visible` checks the same rows): fixed values, now with less than (or equal to), days ago with greater than (or equal to). Left out: viewer, url parameter, shown record: no fact of the record. An unknown operator is left out.
- A fixed value wins over a dynamic value, and an unknown dynamic value is none, as `pg_sw_form_list_filter_sql()` reads the row: `Status is equal to Published` with a leftover `viewer` is kept.
- Each `{field, is, value, days, text}`; `is`: equal, not_equal, contains, not_contains, less_than, at_most, greater_than, at_least, not_in_future (less than or equal to now: current date, date and time, or time), within_days. `text` is `lang()` words.

## What does a submission add?
- `visible` (FormSubmission): complete, with a reference code, a public page shows the form, and it passes the kept filters with the record view's strict rule (`pg_sw_record_filter_clause(..., true)`); `api_form_visible_ids()`, one read per page of submissions. False for every record when the designed view's own filters, every row, close it (unknown operator, address value, missing field): its page shows none.
- `preview_url` (always a string) and `preview_kind` (`page` / `panel`), from `api_form_submission_preview()`: `page` is the record's public `url` when `visible` is true and a record page exists; otherwise `panel`, the absolute `view_submitted_form.php?id=…` of the panel (sign-in, only staff who may read the form's records). A draft, a future-dated record and a form with no public record page all answer `panel`.
- Architect (2026-12-01, #12724): no address opens a hidden record signed out, no preview mode on the record page, head/feed/sitemap rules unchanged (`designer/record-view-filters.md`). Staff see a not-live record on its page (`designer/record-view-staff-preview.md`); `preview_url` stays `panel`.

Tests: `tests/api_form_record_view_test.php`.

Related: docs/memory/api/api-form-facts.md, docs/memory/api/api-form-field-facts.md, docs/memory/designer/record-view-filters.md
