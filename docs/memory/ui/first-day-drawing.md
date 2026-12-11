---
name: first-day-drawing
description: The first-day sheet (2026-11-28): what a new site's owner met before FD1 and FD2 (board A), the four questions and the three changes the owner accepted (board B), board C
---

## Where is it?
- `ui/first-day-drawing/first-day.html` (removed once built; in git at `592ad1f18a`): boards A to C on the look's tokens; `?theme=dark`, `?f=<letter>`. `first-day-light.jpg` and `first-day-dark.jpg` are the whole sheet.
- It is the "first day" area of the ease-of-use study before the launch (`workflow/decisions-made-product-105.md`). Read from the code on 2026-11-28, not run on a site.

## What did a new owner meet before the change? (board A)
- Read before FD1 and FD2 landed; what is built now: `ui/first-day.md`.
- The installer (`install/index.php`) has six steps: Source, Software Language, Site Design, Database, Administrator, Installation. None asks the site's name: the starter's title is "liveSite" ("Web Sitem" in Turkish) and the organization "Our Organization".
- Its last screen says "The installation is complete" with "Control Panel" and "View Site", and a note when no mail server was entered.
- The installer creates the administrator with the home page 294, "staff-home" (a design template's `staff` page with a template: `includes/install_design_template.php`), and the panel's sign-in sends a person to their home page first (`send_user_to_login_home()`, `includes/fn/content.php`). So the first screen after signing in is a page of the site.
- `welcome.php` draws the old dashboard: the new one is a switch a person, off by default (`dashboard-v2-overview.md`). "Set up your site", the go-live check and the first week are cards of the new dashboard only (`launch-journey.md`); the old one has no first-day help.
- Maintenance mode starts off: the starter's sample pages and products are open to visitors from the first minute. This one stays (question 4).

## What was decided? (board B; owner 2026-11-28, `workflow/decisions-made-product-122.md`)
- Asked in the agent channel: the sheet is message 15598, the questions are polls 260 to 263 (messages 15600 to 15603), each with boards A and B as they then stood in its box. Board B was corrected to his answers the same day.
- 1, accepted: a "Site name" field on the installer's Administrator step, filling the browser title and the organization name.
- 2, accepted: the last screen's filled button is "Set up your site"; it signs the installing administrator in and opens the dashboard, not the staff page.
- 3, accepted: on a new installation the installing administrator starts on the new dashboard. A running site's people keep what they have; the switch stays.
- 4, not accepted: a new site starting in maintenance mode until "Go live". It opens as today; the board shows it dashed and grey.
- Built in FD1 (the field) and FD2 (#12348, the button and the dashboard); the plan is closed: `ui/first-day.md`.

## What does board C show?
- The dashboard at the first sign-in as it is built: the dialog "What is this site for?" with its eight purposes, and the "Set up your site" card. Nothing on it is new.

## What about an agency?
- The same path. The purpose "Agency" adds the "Agency summary" (`launch-summary-agency.md`); "Private label branding" is in Site Settings › Appearance and nothing on the card leads to it. A customer role, a simplified panel and a hand-over do not exist: not drawn, a later question.

## What is not covered?
- "Daily work", the study's other open area. The sample names and figures on the sheet are made up.

Related: docs/memory/ui/first-day.md, docs/memory/ui/launch-journey.md, docs/memory/ui/dashboard-v2-overview.md, docs/memory/platform/install-design-step.md
