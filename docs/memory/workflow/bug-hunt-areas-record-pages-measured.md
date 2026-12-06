---
name: bug-hunt-areas-record-pages-measured
description: Bug hunt of record pages measured (plan steps RP1 to RP5, PR #13473): the four faults fixed, what was read clean, what was left to the architect
---

## What was the area?
- Plan record-pages-measured, steps RP1 (content forms wait for no reply), RP2 (a visit lands on its record), RP3 (records rank among the pages by title), RP4 (the SEO tables take records), RP5 (the pass audits each public record).
- Files: `form_reply.php`, `submitted_form_list.php`, `visitor_record_landing.php`, `visitor_records.php`, `visitor_pages.php`, `includes/visitors/content.php` and `pages.php`, `seo_record.php`, `get_sitemap_info.php`, `search_audits.php`, `page_view.php`.

## What did it fix?
- Dashboard Most Visited, the Visitors card's Most read and `GET /reports/top-content` showed one record as two or three rows, its views split: `pg_visitor_top_content()` groups by recorded name too and each hourly bucket keeps its first view's name. `pg_visitor_record_merge_rows()` adds them up (`visitors/visitor-record-rows.md`).
- Submitted Forms narrowed to a content form hid the "Last 24 hours" chip but kept its filter: `pg_submitted_form_list_reply_conditions()` drops both (`ui/submitted-forms-answered-filter.md`).
- Search audits' Run now (HTML structure) did not mark records: their audit stayed up to a week old (`visitors/seo-record-pass.md`).
- The landing list read 5000 record rows in no order; on a big blog a top landing record showed as its address. Now most viewed first.

## What read clean?
- RP2: the landing name for pretty, `?r=` and home records; denied or not found records keep the drawing page; the page cache beacon carries the same name; language directories share the record's name, as pages do.
- RP3: titles and form names escaped (`h()`, `textContent`); a deleted record named by its address; the Visitors screen's own read already groups a record by id.
- RP4/RP5: delete paths, the privacy erase, the clean-up of records the sitemap drops (a failed sitemap query stops the job, never empties the list), the time budget.

## What was left?
- The greeting's Pending forms tile still counts blog posts; its meaning is already with the architect (`ui/dashboard-v2-walk-head.md`), so it was not changed.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/plans/record-pages-measured.md
