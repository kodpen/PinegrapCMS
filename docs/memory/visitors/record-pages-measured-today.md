---
name: record-pages-measured-today
description: How a record page (blog post, collection record) was measured on 2026-12-04, before plan record-pages-measured: reply counts, the landing page, the page lists, the SEO audit
---

## What is a record page?
- A blog post or a collection record is a `forms` row (`ui/write-a-post-blog-form.md`, `designer/collections-decisions.md`). One page draws every record of its form: the record page (form item view, or a designed page with the record view widget).
- The owner's words for what follows (2026-12-04): each record page should count as a page of its own; decisions in `workflow/decisions-made-product-158.md`.

## Why does a post show as a form to answer?
- `pg_submitted_form_list_unanswered_sql()` (`includes/fn/submitted_form_list.php`): every complete row without `pg_form_answered_sql()` (`form_reply.php`: a published comment by a signed-in user other than the record's writer). The form's kind is not read.
- Readers: the Next up card's Reply row (`pg_submitted_form_list_waiting()`), the Form submissions card's unanswered tag and foot (`ui/dashboard-v2-forms-card.md`), the weekly digest, the Submitted Forms list's "Not answered" filter.
- So a post written in the panel waits for a reply until a member comments on it.

## Where does a visit to a post go?
- `get_page.php` swaps the requested address for the page that draws the record before `update_visitor_page_data($page_name, $page_id)` runs, and that name becomes `visitors.landing_page_name`. Every visit that began on any post is one landing row.
- Page views are right per record: `pg_record_visitor_page_view()` (`seo.php`) writes `visitor_content_hourly` with the pretty path and the item (`pg_track_content('form', id)`).
- The Visitors screen's "Most viewed pages" reads `item_type = ''` only; records are a list of their own headed "Form entries" (`visitors/visitors-content.md`).
- "Pages and Google" (`visitors/visitors-pages.md`): a post's pretty path is a row with views, 0 visits, the address for a name and no score; the drawing page holds the visits.

## What does the SEO audit know?
- `seo_issue.entity_type` and `seo_link.from_type` are `page`, `product`, `product_group` (migration 2026.4.2); the score columns (`seo_score`, `seo_flags`, `seo_checked_at`, `seo_meta_score`, `seo_struct_score`, `seo_struct_current`, `seo_struct_checked_at`, `seo_link_score`, `seo_speed_score`) are on `page`, `products`, `product_groups`.
- A record is in none of them. The bare record page, which shows nothing alone, carries the only score.
- The sitemap already lists records under their own addresses (`visitors/sitemap-listed-pages.md`): that rule says which records are public.

## What already counts a record's readers?
- `submitted_form_info.number_of_views` and `submitted_form_view_stats` (`designer/record-view-counts.md`): the site's own "most read", people only. Kept as it is; the plan changes the visitor reports, not these counters.

Related: docs/memory/plans/record-pages-measured.md, docs/memory/workflow/decisions-made-product-158.md
