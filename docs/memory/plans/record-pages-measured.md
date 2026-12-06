---
name: record-pages-measured
description: Plan (owner 2026-12-04): a record page (blog post, collection record) is measured as a page of its own: no reply count, its own visits in the page lists, its own SEO audit
---

## What is asked?
- Owner (2026-12-04, `workflow/decisions-made-product-158.md`): a blog post is not a form to answer; a visit to a post is counted on that post and the post ranks among the pages by its title; every public record is audited for SEO as a page is.
- What was found: `visitors/record-pages-measured-today.md`.

## What binds every step?
- "Record" is a `forms` row shown on a record page. The rule covers the blog form and every collection, never a form visitors only submit (contact, request).
- Which records are public is one rule, the sitemap's (`visitors/sitemap-listed-pages.md`): a record behind a sign-in, on a noindex page or in a list filtered by the viewer is no page of its own in any step.
- Nothing stored is rewritten: earlier visits keep their landing page, no submission moves. The site's own readers' counters (`designer/record-view-counts.md`) stay as they are.
- A record is named by its title as the record page prints it, with its form's name as the small second line; never by its address when a title exists.
- High-volume writes follow `visitors/README.md`; a list read stays one query per list, labels read in one further query.
- A screen a step changes is copied from the Design examples screen and opened at 1440 and 390 px (`workflow/screen-step-opens-screen.md`).

## Which steps?
- `record-pages-measured-steps.md`: RP1 to RP6, one PR each. The holder, the architect, marks lines `free`.
- Order: RP1, RP2 and RP4 at once; RP3 after RP2; RP5 after RP4; RP6 after RP5 and RP3.

## What is left out?
- Products and product groups: already entities of their own.
- A record page's design check in the editor (it checks the page with a sample record, as today).
- Moving the site's "most read" onto the visitor rollup (rejected earlier, `designer/record-view-counts.md`).

## How does it close?
- The last step's PR moves what lasts into `visitors/` and `designer/` topic files and corrects `visitors/record-pages-measured-today.md` into the present state; the plan files are deleted.

Related: docs/memory/plans/record-pages-measured-steps.md, docs/memory/visitors/record-pages-measured-today.md, docs/memory/workflow/decisions-made-product-158.md
