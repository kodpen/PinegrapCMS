---
name: record-breadcrumb-list-step
description: The middle step of a record's BreadcrumbList JSON-LD (pg_record_list_page()): the list that shows the record, its own section first (#19353), how one is picked, when there is none
module: seo
---

## What does a post's BreadcrumbList say?
- Home > list page > post, written by `get_page_content()` with the BlogPosting block for a resolved record (legacy form item view, or a designed page whose record view widget found one). Not in e-mail or edit mode, silent with structured data off (`structured-data-open-graph.md`).

## Where does the list page come from?
- `pg_record_list_page($page_id)` (`includes/fn/seo.php`): a classic form list view (`form_list_view_pages`, collection a) whose `form_item_view_page_id` is the record page, and every page carrying a list widget (`pg_sw_form_list_types()`) whose `detail_page_id` is it (`pg_sw_widget_pages()`).
- `pg_record_list_page_pick()`: public, not archived, not noindex, not the record page itself; a page other than the home page first, then one in the site map, then the oldest. Named by its title, else its name; its address is PATH + its name.
- None fits, or only the home page: no middle step.

## Which list does a record get when several link to the record page?
- The lists whose own filters show the record come first, and among those one with a filter on the category field before a list of everything; then the order above. A site with one list keeps that list. A feed's channel (`pg_sw_form_feed_list_channel()`) names no record and keeps the order above.
- Before #19353 every article of the News template named the oldest section page (Home > U.S. > headline), whatever its section.

## What did it replace?
- #2181: the step was the first part of the pretty URL (`PRETTY_URL_PATH` up to the first `/`), which is the record page's own name (`blog-detay`), not the list (`blog`); a post opened at the root had no step at all.

Related: docs/memory/platform/structured-data-open-graph.md
