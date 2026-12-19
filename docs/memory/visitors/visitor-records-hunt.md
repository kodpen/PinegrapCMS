---
name: visitor-records-hunt
description: Bug hunt of record rows in the visitor page lists (visitor_records.php): what was fixed, what read clean, what was left
module: visitor_records
---

## What was fixed?
- A drawing page left a ranked list while one of its records waited only in the spare rows below the cut. The dashboard's "Most Visited" for today (limit 1) then showed the second page, or a post with a handful of views, while the blog page led. Now `pg_visitor_record_drop_drawing()` takes the limit: only records among the rows shown leave their page out, repeated as rows move up (`visitor-record-rows.md`). Test: `tests/visitor_records_hunt_test.php`.

## What read clean?
- Escaping: Visitors tables (`pg_visitors_content_name_cell()`, the pages table), `widget_5.php` rows and the new dashboard card (text nodes in `pg_dash_cards_visitors.js`) escape the title once; the API sends it raw in JSON.
- The title: same fields, order and rich-text conversion as `get_submitted_form_title()`, the record page's own title (capitals for bold text included, as the page's title tag prints it).
- `pg_visitor_record_merge_rows()`: one record under several names adds into one row, ties keep read order.
- `pg_visitor_record_key_map()` over `pg_visitor_page_key()`: slash, query, case, `%C4%B1`, fragment all fold to one key; a shared name names none.
- `pg_visitor_record_address_url()`: always the site's base plus the encoded path, so a recorded name cannot make a foreign or `javascript:` link.
- SQL: integer id lists, singular tables, one read per list; `GET /reports/top-content` `limit` is capped by the API schema; fields `title`, `record_id`, `form_name` kept.
- What a viewer may see: record titles follow the same rule as page names on these lists (any role that sees the list); the address name of a pretty record already carries its title.

## What was left?
- `widget_5.php` marks the trending row by equal label: two records with the same title in two forms would mark the wrong row. Rare; not changed.
- A deleted record counted on the home page's empty name is labelled `/`.
