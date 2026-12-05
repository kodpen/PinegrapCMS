---
name: bug-hunt-areas-form-record-view
description: Bug hunt of GET /forms/{id}/record-view (2026-12-05): the frame's page, design, parts, live_when and lists; what was fixed and what read clean
---

## What was the area?
- `includes/api/resources/form_record_view.php` (GET /forms/{id}/record-view, MCP tool `forms_record_view`) and `tests/api_form_record_view_test.php`.

## What was fixed?
- A filter row with a fixed value and a leftover dynamic value (`Status is equal to Published`, dynamic `viewer` or `url parameter`), or an unknown dynamic value, was left out of `live_when` and `visible`, while the page compares the fixed value: drafts answered `visible: true` with a page `preview_url` that 404s. `api_form_live_when()` now reads the row as `pg_sw_form_list_filter_sql()` does (`api_form_dynamic_values()`).
- `body.width` was null when the body field had a role of its own (a rich text body that is also the feed's description); `api_form_frame_parts()` takes it from the body field's part.
- A node with a px width and a smaller px max-width reported the width; `api_form_node_px_width()` caps it.
- A record view whose own filters close it (unknown operator, address value, missing field) shows no record, yet `visible` was true; `api_form_visible_ids()` checks the view's whole filter list strictly first (`view_filters` in the frame).

## What read clean?
- Parts walk (lists with a source, placed components skipped as the renderer splits), heading tags, ratios, design lookup, the lists' public, draft, archive and bin rules, the common list filters, the route's folder rule, the schema.

## What was left?
- A page holding two record views of one form reads the tree of the first, though `pg_ap_record_page()` may have chosen the second (public) one; `days ago` with 0 days is left out of `live_when` while the page applies it. Both rare.
