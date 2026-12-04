---
name: record-landing-page
description: A visit that opened a public record (blog post, collection record) lands on the record's own address, and its views carry the same name; how the name is built and kept apart per record
module: visitor_record_landing
---

## What name does a visit to a record land on?
- The record's own address, the one its canonical link prints, under the site root and decoded: `blog/my-post` with pretty URLs, `blog-post?r=AB12` without. Owner decision: `workflow/decisions-made-product-158.md`; plan `plans/record-pages-measured.md`, step RP2.
- `pg_visitor_record_landing_name()` builds it (pure), `pg_visitor_record_landing()` finds the canonical address of the record the request showed (`includes/fn/visitor_record_landing.php`, loaded by `get_page.php` only).
- At the site root the name is the home page's own name with the code (`home?r=AB12`). A designed home page's record view prints the root as its canonical link (`pg_sw_page_item()` gives no record there), so it lands on the home page.
- Cut to 100 characters (`visitors.landing_page_name` is varchar 100, `visitor_content_hourly.page_name` is cut alike).

## Where is it used?
- `get_page.php` passes the name to `update_visitor_page_data()` instead of the drawing page's name, so `visitors.landing_page_name`, the visitor journey's copy (`pg_lead_page_view()`) and the view in `visitor_content_hourly` (`pg_record_visitor_page_view()`) carry one name.
- The page cache's beacon payload carries the same name, so a view answered from the cached copy counts alike.
- The rollup's bucket key is unchanged (page id, item type, item id); only the stored `page_name` differs.

## Which records count as public?
- The sitemap's rule (`sitemap-listed-pages.md`): the page's folder is public and the page is not noindex; a designed record view with its access public and no filter comparing a field with the viewer; a classic form item view without submitter security.
- A record not found, not visible to this visitor, a staff preview of a record not live, or any other case: the drawing page's name, as before.
- Not checked: the filters of a list that links to the record (the list is not known at the record's request).

## How are records kept apart in the reports?
- `pg_visitor_page_key()` (`visitor_pages.php`) keeps the `r` query parameter as `?r=<code>` after the path, lower-cased; every other query part is cut. A home name folds to `''` and the code stays (`?r=ab12`), so Google's `/?r=AB12` meets it.

## What is not done here?
- Nothing stored is rewritten: earlier visits keep the drawing page as their landing page.
- Labels and links: until step RP3, a `?r=` name shows as the address in "Landing pages", and `pg_visitor_label_content_rows()` (`seo.php`) builds the "Form entries" link of such a view from the stored name, which now already carries the code. RP3 replaces both lists' rows with the record's title.

Related: docs/memory/visitors/record-pages-measured-today.md, docs/memory/visitors/visitors-pages.md, docs/memory/plans/record-pages-measured-steps.md
