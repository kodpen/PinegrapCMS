---
name: feed-full-text
description: A form feed item's full text (2026.11.0, 11.0.300): the RSS role Content, content:encoded under the Structured data switch, cleaned as the page prints it, absolute addresses
module: widgets
---

## Does a feed item carry the record's full text?
- Yes, when a field of the form holds the RSS role "Content" (`form_fields.rss_field = 'content'`, migration step 11.0.300, owner poll 18, `workflow/decisions-made-schema-61.md`).
- One field per form holds it, like title and description. The role is offered in the designer's "RSS / list role" (`pg_cf_rss_fields()`), the field screen's "RSS / Search Element" (`select_rss_field()`) and the field list, each labelled by `pg_rss_field_label()` (capitalised keys: `ucwords()` turned "içerik" into "Içerik").
- Under the Structured data switch both form feeds (designed `pg_sw_form_feed_parts()`, classic list in `get_page.php`) write it as `<content:encoded>` in CDATA, after `dc:creator`: `pg_feed_content_field_id()` → `pg_feed_item_content_xml()`. `pg_feed_namespaces_xml()` then declares `xmlns:content`.
- The text is printed as the record page prints it (`pg_feed_content_html()`, pure): rich text through `pg_sanitize_rich_text()` with `{path}` filled, plain text escaped with `<br />`; root-relative and relative `href`/`src` made absolute against the site and its path.
- `form_fields.rss_field` has no `''` value (since 2022.1 the column is nullable): a field without a role holds NULL.
- No field with the role, the switch off, or a teaser: no element, the feed as before. Items, links and guids never change. The old-MySQL classic builder writes none, as it writes no media.

## Where are the tests?
- `tests/form_feed_items_test.php` (`test_feed_content_*`): the cleaned text, absolute addresses, CDATA, the namespace, teaser, both feeds and editors, the migration step checked before it runs.
- Added by RF3 of plan structured-data-feed-quality, PR #12931.

Related: docs/memory/designer/catalog-rss-structured-data.md, docs/memory/designer/feed-pictures.md, docs/memory/workflow/decisions-made-schema-61.md
