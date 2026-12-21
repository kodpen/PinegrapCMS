---
name: site-kit-run
description: How a "Describe it" run adds its plan's site kit (SC3a): designer/site_kit, the kit named by the plan, the draft tabs framed in the run's header and footer, the last line's count, what waits for SC3b
module: site_kit
---

## When does the run add the kit?
- After its last plan page is drawn, built and written, `style_designer_siterun.js` asks `host.kit(plan, run.shared)` once: the line says "Adding the pages the site needs to work". A plan with no `kit` (made before SC2, or the Assistant tab's) skips it (`kitDue()`).
- Done: "Your site is made: 6 pages, as drafts." with "Also 28 pages the site needs to work: sign-in, account and the like." first on the line under it (#17170, `counted()`). A failed request ends with its reason and "Try again", which asks for the kit alone; Stop during it ends as Stop does, "Go on" asks again.
- Plan site-complete SC3 (`plans/site-complete-kits.md`), cut in two: this is SC3a.

## What does the server answer?
- `designer/site_kit` (`includes/panel/designer.php`, page cache 'clean') with `kit` (parts, pages, stands) and the plan's `pages`: `pg_site_kit_prepare()` cuts the kit (`pg_site_kit()`, the shop only with ECOMMERCE on) and names it by the plan (`pg_site_kit_for_plan()`).
- It opens it through `pg_design_template_prepare_from()`, the template opening path: folders made or found again, a widget row each, pages with their form and comment settings, `{{tab:…}}` settings for the save to resolve. `home_key` is always '': the kit never takes the home page.
- `pg_site_kit_for_plan()` (pure): a row's address (folded as the plan folds it) is the page name, its name the title; an empty row keeps the template's. A kit page a plan page stands for (`stands`, kit key => plan page index) is not made and its widgets go; `page_links` (kit key => plan address) makes `{{page:<key>}}` links reach the plan page.

## How do the tabs open?
- `_sdSiteRunKit()` (`style_designer.src.js`, the run host's `kit`) calls `_pgTemplateApply(res, { kit: true, frame })`: tabs after the run's, the blank tab, the design name and the active tab untouched; starters built as a template's; the rows tracked, so leaving unsaved discards them.
- Each page's `main` gets the run's header before and footer after (`run.shared`, new references); the e-mail pages (`email_pages`) keep their mail frame.
- `#sd-feature-starters` is taken out once the kit is added: the kit holds every feature page, so the first save does not write them again (`new-design-feature-pages.md`).

## What waits for SC3b?
- The header's `login_region` and `cart_link` (`header_widgets` is in the answer, not placed yet); the `forms`/`commerce` switches at Publish (a describe design has no template, so the Publish sheet's `template_setup` does not run); a stood-for page getting the kit page's form (the contact form on the plan's contact page): today the plan page keeps its own Form band.

## Tests?
- `tests/site_kit_run_test.php`: the plan's names and stands, `page_links`, the action's wiring, a Node run against a stand-in host (order, refusal, Try again, the count).
