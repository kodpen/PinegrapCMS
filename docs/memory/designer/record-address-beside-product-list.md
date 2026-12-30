---
name: record-address-beside-product-list
description: Who reads /<page>/<name> on a page with a record view and a product list: pg_sw_record_reads_segment(), the list that opens no groups leaves it, a list that opens groups wins (#18309)
module: widgets
---

## Which widget reads the address's last part?
- One rule, `pg_sw_record_reads_segment($widgets)` in `includes/fn/widgets.php`: the record view does when its form has pretty URLs on and no catalog widget on the page reads the segment. `pg_sw_catalog_reads_segment()` is the other side.
- A `catalog_item_view` always reads it. A `catalog_listing` reads it when `group_navigation` is `drill_down`, `page` or unset: beside a record view the list wins, and a record's name answers 404 there.
- A list with `group_navigation` `none` or `variant_sets` leaves it to the record view. On a page without such a record view it still opens a group by address, as before.
- With several record views the first on the page decides: the router fills that one.

## Who asks the rule?
- The router (`pg_sw_route_record_address()`), the list (`_render_system_widget_catalog_listing()`) and the record view's 404. All three must agree: with the last left out, a name no record has answered 200 with an empty page.
- A list on a designed page is found by `pg_sw_page_widgets()`; the list asks for the record's side, so a list that function does not find behaves as before.

## What was the symptom?
- The Theatre template's Production Details with pretty addresses on: every production answered 404, `?r=` worked (#17693).

## Which address does the page name as canonical?
- `pg_sw_page_item()` (`includes/fn/seo.php`) follows the same rule (#18315): a segment that is the record's is never looked up as a group, and without a group or product in the address the page's record (`?r=`) is its item. Title, description, share image, structured data and hreflang follow it.
- `pg_sw_record_named_on_page($page_id, $form_page_id)`: `/<page>/<name>` when the page answers for the name, `/<page>?r=<code>` beside a catalog widget that reads the segment. The sitemap (`get_sitemap_info.php`) asks it too, and lists no product group under a page whose record view reads the segment: those addresses answer 404.
- Symptom fixed: beside a product list every record named the bare page as canonical, and a name no record has took the title of a product group of that address on its 404.

## Which writers of record links ask it?
- All of them (#18394), with the record page's id: the record lists, recent comments, the record tree, My Account's submissions, the feeds, the panel's "View on the page", site search, the API's record address and the ActivityPub object. `pg_sw_form_pretty_urls()` alone says only what the form allows; a link built on it answered 404 beside such a widget.
- A name under a list page's own address is sent on by the same rule.

Tests: `tests/record_link_beside_catalog_test.php`, `tests/widgets_record_address_dates_test.php`, `tests/seo_record_beside_list_test.php`. Related: docs/memory/designer/system-widget-form-records.md, docs/memory/designer/unread-segment-404.md
