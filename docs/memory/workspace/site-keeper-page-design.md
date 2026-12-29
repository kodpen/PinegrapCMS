---
name: site-keeper-page-design
description: Page design in the Site keeper's permission: held by the ready duty "Mend the pages" alone, given by a person who may design pages; what "Applies" and "Proposes" do with it
---

## Which duty holds it?
- Architect (2026-12-28): the area `page_design` is opened to a keeper's plan through the duty "Mend the pages" alone; another duty's card says what it cannot do. The edges of that duty stand (no checkout, payment or legal page, no consent banner, one page a run), and only what a job has page tools for: no design details or variables, no new page, no address.
- `ws_keeper_area_open()` asks for the duty's `ready` key (`mend_pages`), never for its words. `ws_keeper_duty()` drops the area from any other duty, so a stored plan is held to it too.
- An area that holds no kinds has no right of a kind to ask, so what may hold it and who may give it is said by name (`ws_keeper_area_open()`, `ws_keeper_holder_area()`).

## Who gives it?
- Architect (2026-12-28): at "Allow and start" and at "Add to the permission" the person holds every right the plan names, so the Designer role or above for this one (`ws_keeper_holder_area()`). After that the stored permission alone counts; when the giver loses the role the keeper goes on and the administrators get one mail.

## What is written?
- Architect (2026-12-28): "Applies" writes at once: a restore point, the second check, one page a run, the version back on day 5 when the count is not lower. "Proposes" leaves a card and no waiting run.
- What holds a job's design back holds the keeper too (the page open in the Studio, an address, a text the content rules hold). It asks nobody, so such a write is not done and gets its "Not done" line with the reason, no card.
- How it is done: `site-keeper-page-mending-mend.md`.

Tests: `tests/site_keeper_page_design_test.php`.
