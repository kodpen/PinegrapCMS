---
name: site-plan-capabilities
description: Capabilities of a "Describe it" plan (SC5): the list from the templates, how a brief asks for one, their kit parts, the "What your brief asks for" rows, what cannot be made
module: site_capability
---

## Which capabilities are there?
- `pg_site_capability_items()` (`includes/fn/site_capability.php`), each a template's pages, in order: forum (`pinegrap-forum`: forum list, boards, topic, new topic, my topics, report, the moderators' desks and e-mails), listings (`pinegrap-realestate`), jobs (`pinegrap-recruitment`), fleet (`pinegrap-carrental`: items to rent and their booking form), booking (`pinegrap-salon`), events (`pinegrap-events`, with tickets), courses (`pinegrap-courses`: enrolment and assignments).
- No capability page is a kit page, and none is in two capabilities; each `needs` kit parts (account, staff). Events add the shop part while the shop is on.
- Course lessons (a course's pages in its own folder, granted by a product) are not in the list.

## How does a brief ask for one?
- By rule: a plan page whose name or address holds a word of the capability (`pg_site_capability_role()`: forum, topluluk; ilanlar; kariyer, jobs; filo, fleet; randevu, rezervasyon, booking; etkinlik(ler), events; kurs(lar), egitim(ler), courses) or the whole name of the brief's Booking, Events or Courses chip.
- By the model: `pg_site_plan_messages()` gives the list (`pg_site_capability_lines()`) and asks `capabilities` (keys from it) and `cannot` (what the brief asks that neither its pages nor the list can do, at most `PG_SITE_CAPABILITY_CANNOT` = 3). An unknown key is dropped (`pg_site_capability_asked()`).

## What does the plan's answer carry?
- `plan.capabilities` = `pg_site_capability()`: `caps` (key, name, template, folders, forms), `rows` (key, cap, name = the template's title, address = its page name made unique after the plan's and the kit's and the site's, who from the folder's access: public everyone, registration or membership members, else staff; form; elsewhere), `stands`, `cannot`.
- The kit is made with the capabilities' needs (`pg_site_plan_kit(..., $more)`), and the legal check counts them: a forum site collects personal data.
- A capability whose template is missing is named in `cannot`; tickets while the shop is off add "Selling tickets online, while the shop is switched off".

## What does the plan screen show?
- "What your brief asks for" between the kit's rows and "Legal pages": a `pg-group-label` and a card a capability, each row drawn as a kit row (`drawKitRow()`: name field, `/address`, "It holds a form.", the who pill), renamed, never removed.
- A plan page of the same kind stands for the capability's first page (forum, listings, jobs, fleet, book_online, events, courses): its row says so ("The events are listed on this page.") and the capability's row waits behind it, as the kit's do.
- What cannot be made: one row "Describe it cannot make {list} yet." with "The rest of the site is made without it; you can add it later in the editor." and an amber "Not made yet" pill, before the run, never left out.
- `checkCaps()` gives addresses after the plan's and the kit's; "Make my site" marks an empty name and keeps `capabilities` in `pg_site_plan` (`capsPlan()`: keys, pages key, cap, name, address, stands, cannot).

## What is left for SC5b?
- The run does not read `pg_site_plan.capabilities` yet. The builder is there: `pg_site_capability_template()` cuts a capability and `pg_site_capability_setup()` its switches, as the Studio Assistant's `add_capability` uses them (`designer/assistant-add-capability.md`). The run is to make each capability's pages with it (forms without sample records, folders, the stood-for page), and its last line names what could not be made.

## Tests?
- `tests/site_capability_test.php`: every page from its template, roles, asked, needs, cannot, a forum brief and a shop brief mapped to their rows, the request's wiring, the Node twin.

Related: docs/memory/designer/site-plan-kit.md, docs/memory/designer/site-plan-legal.md, docs/memory/designer/site-plan-screen.md
