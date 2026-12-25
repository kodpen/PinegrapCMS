---
name: assistant-add-capability
description: The Studio Assistant's add_capability (SC8b, #17420): a forum, listings, jobs, rentals, booking, events or courses added to the design, cut from its template as the site kit is
module: site_capability
---

## What does it add?
- `add_capability` `{capability}`: a key of `pg_site_capability_items()` (`site-plan-capabilities.md`). Its pages, folders, forms and e-mail pages open as draft tabs in the site's own frame, theme and "site" folders, without sample records.
- The kit parts its pages lead to (`pg_site_capability_needs()`: account, staff, for the forum also comment; the shop for events while it is on) open first, as a place of their own, and only the pages the site lacks (`assistant-site-add.md`).
- "A page where members post recipes, members only" is the forum, or `add_form` with access registration.

## How is it cut?
- `pg_site_capability_template()`, pure, over the kit's own cut `pg_site_kit_cut()` (taken out of `pg_site_kit_template()`): one builder for both, and for a "Describe it" run's capabilities (`site-run-capabilities.md`).
- A band the template's pages share, a widget not carried and a link to a page not made go, with whatever is left holding nothing or a heading alone; a link to the home page stays. A widget of no one page (a board's count) comes when a page places it; the newsletter band does not, its form page is not made.
- A band spaced by the template's own class gets `pt-5` / `pb-5`: the template's User Styles do not come, the site's theme gives the look.
- Of the template's catalog and contact groups only what the pages name comes. A page that sells (`tickets`) goes while the shop is off, and a capability never switches the shop on.

## What does Publish set up?
- The marker part `capability:<key>` in the kit's parts: `pg_site_capability_setup()` joins the features its pages need (Forms, Calendars, Courses, Maps) and booking's sample services (named by length, no trade: `site-run-capabilities.md`) to the kit's, each once.

- The answer's `kit_parts` join `_sdSiteKitParts`, so a part added alone (the blog) lists its switches too.

## What when the site has pages of it already?
- A page the design has open (a tab's template key, sent as `held`) or the site has saved is not added again, for a part and a capability alike: the shop after the account adds no second sign-in page. A setting naming it (`{{tab:key}}`) names its tab or its id, a link its address (`pg_design_ai_site_link_held()`).
- Saved pages are found by the widgets they place (`template_origin`, `pg_design_ai_site_saved_pages()`), a page of no widget (the staff area) by the settings that name it.
- Nothing left to add: "The site has these pages already; nothing was added."

## Tests?
- `tests/site_capability_test.php`, `tests/designer_ai_site_add_test.php`. On a sandbox: a forum on a page of its own gave 26 drafts, published, `/konu-ac` asks for sign-in; added again, nothing.

Related: docs/memory/designer/assistant-site-add.md, docs/memory/designer/site-plan-capabilities.md
