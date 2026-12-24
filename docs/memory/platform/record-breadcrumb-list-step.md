---
name: record-breadcrumb-list-step
description: The middle step of a record's BreadcrumbList JSON-LD (pg_record_list_page()): the list that shows the record, its own section first (#19353), how one is picked, when there is none
module: seo
---

## What does a post's BreadcrumbList say?
- Home > list page > post, written by `get_page_content()` with the BlogPosting block for a resolved record (legacy form item view, or a designed page whose record view widget found one). Not in e-mail or edit mode, silent with structured data off (`structured-data-open-graph.md`).

## Where does the list page come from?
- `pg_record_list_page($page_id)` (`includes/fn/seo.php`): a classic form list view (`form_list_view_pages`, collection a) whose `form_item_view_page_id` is the record page, and every page carrying a list widget (`pg_sw_form_list_types()`) whose `detail_page_id` is it (`pg_sw_widget_page_index()`).
- `pg_record_list_page_pick()`: public, not archived, not noindex, not the record page itself; a page other than the home page first, then one in the site map, then the oldest. Named by its title, else its name; its address is PATH + its name.
- None fits, or only the home page: no middle step.

## Which list does a record get when several link to the record page?
- `get_page_content()` passes the record: `pg_record_list_page($page_id, $form_id)`. When more than one page beside the home page fits, `pg_record_list_page_marks()` asks every list on them whether its own filters show the record (`pg_sw_list_record_filter_clause()`, all lists in one statement); a classic list's filters are read in the same shape (`pg_record_list_classic_settings()`).
- `pg_record_list_page_mark()` puts a page's lists together: a page is the record's section when a list with a filter on the category field (RSS element Category, "is equal to" or "contains", a fixed value) shows it and no list there names another section. It comes before a page with a list of everything. A page whose lists name only other sections does not count, though the most read beside them shows the record.
- No page shows the record: no middle step, never another section's name. A list that differs by visitor or reads the shown record (`pg_record_list_same_for_all()`) shows nothing here, so a cached page and a signed-in reader's page say the same.
- One page only: it is the step without being asked. A feed's channel (`pg_sw_form_feed_list_channel()`) names no record and keeps the order above.
- Symptom before #19526: every article of the News template named the oldest section page (Home > U.S. > headline), whatever its section (#19353).

## What did it replace?
- #2181: the step was the first part of the pretty URL (`PRETTY_URL_PATH` up to the first `/`), which is the record page's own name (`blog-detay`), not the list (`blog`); a post opened at the root had no step at all.

Related: docs/memory/platform/structured-data-open-graph.md
