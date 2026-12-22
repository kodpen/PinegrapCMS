---
name: site-run-capabilities
description: How a "Describe it" run makes the capabilities its plan names (SC5b): a forum, booking or jobs opened with the site kit, the plan page that shows the list, the shop's catalog, menu, last line
module: site_capability
---

## How are a capability's pages made?
- With the kit, in the same request: `kit()` in `style_designer_siterun.js` puts `pg_site_plan.capabilities` inside the `kit` it hands to `host.kit()`; `pg_site_kit_prepare()` ends in `pg_site_capability_join()`.
- Each capability is cut by `pg_site_capability_template()`, the Studio Assistant's builder (`assistant-add-capability.md`), named by the plan with `pg_site_kit_for_plan()` as the kit is, and opened by `pg_design_template_prepare_from()`. Links and settings lead to the kit's pages (`page_links`, `tab_links`), "home" to the plan's first page; the folders are the kit's.
- The marker part `capability:<key>` joins `kit_parts`: Publish switches on through `pg_site_capability_setup()`. Booking's sample services are listed on the Publish sheet and made only then: three named by their length ("Short appointment" 30 min, "Standard appointment" 60, "Long appointment" 90), free, Monday to Friday 09:00 to 17:00 (`pg_site_capability_booking()`), never the salon template's haircut and manicure (#17507, PR #17538).

## What does a plan page that stands for a list show?
- The list of the page it stands for, as one shared component `stood_<key>`: that page's bands without its title, intro and breadcrumb (`pg_site_kit_list()`), so a forum keeps its boards and "Start a topic". The answer's `stood` places it (`formPlace()`).
- The same for the kit's shop and blog. Before, a Products page kept the sketch's own catalog, which knew no product page and no cart: every "View" was `#` (#17170).
- The place: `spotBox()` makes the drawn list, else the first cards, pictures or features, else a form or text, that box; `buildHost()` leaves an empty place (`_siteSpot`) there, or before the footer. A place no list came for is taken out by the check.
- Courses keep the plan page's drawn cards: their template's list has no widget (`own` in `CAPS`).
- Sample buttons of such a page lead to the form its visitors fill in (`entry` in `CAPS`), others as in `site-run-check.md`.

## How does a visitor reach a capability no plan page stands for?
- Its first page joins the run's header and footer menus (`capsMenu()`).

## What does the run's line say?
- While adding: "Sign-in, account, search and the like, and what your brief asks for: …".
- At the end: "And 11 pages for what your brief asks for: Member posting (forum)." after the kit's count, and "Not made: … You can add it later in the editor." for the plan's `cannot` and a capability of which no page came (`capsMade()`, from the tab keys `tpl…_<page key>`).
- Tickets are no row on the plan screen while the shop is off, as the run does not make them.

## Whose words, which switches?
- Booking says no trade's words, only neutral ones: `site-run-booking-words.md`.
- A switch comes with its block only (`$blocks`): `maps`, `site_push` (`data-pg-push`), `ads` (an `ad_region` widget); a forum alone switches on Forms.

## Tests?
- `tests/site_capability_test.php`, `tests/site_kit_run_test.php` (`test_site_kit_run_stood_lists`), `tests/site_run_test.php` (`test_site_run_capabilities_*`).
- Sandbox, the model's answers stood in by a script: a forum and a shop with booking, published; a topic posted and listed, a product reached and put in the cart.

Related: docs/memory/designer/site-plan-capabilities.md, docs/memory/designer/site-kit-run.md, docs/memory/designer/site-run-check.md
