---
name: record-pages-measured-today
description: How a record page (blog post, collection record) is measured as a page of its own: no reply wait, its own landing, ranked by title, its own SEO audit; the shared rules and where each part is
---

## What is a record page?
- A record is a `forms` row its form's record page shows at its own address: a blog post or a collection record, and a row of any other form whose records the site map lists (a staff directory). A blog post or a collection record is a `forms` row (`ui/write-a-post-blog-form.md`, `designer/collections-decisions.md`), drawn by its form's record page (form item view, or a designed page with the record view widget).
- Owner (2026-12-04, `workflow/decisions-made-product-158.md`): each public record counts as a page of its own. Built by plan record-pages-measured (RP1 to RP6, closed with #13751).

## Which rules does every part keep?
- The reply wait leaves content forms only: the blog form and collections (`pg_form_is_content()`, `ui/submitted-forms-answered-filter.md`); a form visitors submit keeps waiting for a reply though the site map lists its records.
- The SEO audit and its screens take every record the site map lists, whatever its form (#15055, `seo-record-screen-forms.md`).
- Which records are public is one rule, the sitemap's (`sitemap-listed-pages.md`, `get_sitemap_info()`): a record behind a sign-in, on a noindex page or in a list filtered by the viewer is no page of its own.
- Nothing stored was rewritten: earlier visits keep their landing page (the drawing page), no submission moved.
- A record is named by its title as its record page prints it, its form's name as the quieter second line; by its address only when untitled or deleted.

## Where is each part?
- No reply wait: a content form's rows leave `pg_submitted_form_list_unanswered_sql()` and its readers (`ui/submitted-forms-answered-filter.md`, `ui/dashboard-v2-forms-card.md`).
- Landing and views on the record's own address: `record-landing-page.md`.
- Ranked among the pages by title on the dashboard and in the API, a kind of its own on the Content tab of Visitors: `visitor-record-rows.md`.
- Its own SEO audit: rows `seo-record-audit-rows.md`, the pass `seo-record-pass.md`, the screens and the API `seo-record-screens.md`.

## What stays as it was?
- The site's own readers' counters (`submitted_form_info.number_of_views`, `submitted_form_view_stats`, `designer/record-view-counts.md`): people only, the site's "most read".
- Products and product groups were already entities of their own. A record page's design check in the editor still checks the page with a sample record.

Related: docs/memory/workflow/decisions-made-product-158.md, docs/memory/visitors/seo-record-screens.md
