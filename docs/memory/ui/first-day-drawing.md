---
name: first-day-drawing
description: The first day of a new site's owner (2026-11-28): what the code shows between the installer's last screen and the dashboard, the four faults, the four proposed changes asked of the owner, the sheet
---

## Where is it?
- `ui/first-day-drawing/first-day.html`: boards A to C on the look's tokens; `?theme=dark`, `?f=<letter>`. `first-day-light.jpg` and `first-day-dark.jpg` are the whole sheet.
- It is the "first day" area of the ease-of-use study before the launch (`workflow/decisions-made-product-105.md`). Read from the code on 2026-11-28, not run on a site.

## What does a new owner meet today? (board A)
- The installer (`install/index.php`) has six steps: Source, Software Language, Site Design, Database, Administrator, Installation. None asks the site's name: the starter's title is "liveSite" ("Web Sitem" in Turkish) and the organization "Our Organization".
- Its last screen says "The installation is complete" with "Control Panel" and "View Site", and a note when no mail server was entered.
- The installer creates the administrator with the home page 294, "staff-home" (a design template's `staff` page with a template: `includes/install_design_template.php`), and the panel's sign-in sends a person to their home page first (`send_user_to_login_home()`, `includes/fn/content.php`). So the first screen after signing in is a page of the site.
- `welcome.php` draws the old dashboard: the new one is a switch a person, off by default (`dashboard-v2-overview.md`). "Set up your site", the go-live check and the first week are cards of the new dashboard only (`launch-journey.md`); the old one has no first-day help.
- Maintenance mode starts off: the starter's sample pages and products are open to visitors from the first minute.

## What is proposed? (board B; each is the owner's to decide)
- Asked on 2026-11-28 in the agent channel: the sheet is message 15598, the questions are polls 260 to 263 (messages 15600 to 15603), each with boards A and B in its box.
- 1: a "Site name" field on the installer's Administrator step, filling the browser title and the organization name.
- 2: the last screen's filled button is "Set up your site"; the installing administrator's first sign-in opens the dashboard, not the staff page. Poll 261 also asks whether the button signs the administrator in or goes through the sign-in screen.
- 3: on a new installation the installing administrator starts on the new dashboard. A running site's people keep what they have; the switch stays. The other choice asked: a "Set up your site" line on the old dashboard.
- 4: a new site starts in maintenance mode; "Go live" opens it, as the go-live check already does (`launch-journey-go-live.md`). A signed-in manager or above passes the gate (`platform/maintenance-mode-health.md`).
- Nothing of it is planned or built before his answers; an answer goes to the decisions list and then to a plan.

## What does board C show?
- The dashboard at the first sign-in as it is built: the dialog "What is this site for?" with its eight purposes, and the "Set up your site" card. Nothing on it is new.

## What about an agency?
- The same path. The purpose "Agency" adds the "Agency summary" (`launch-summary-agency.md`); "Private label branding" is in Site Settings › Appearance and nothing on the card leads to it. A customer role, a simplified panel and a hand-over do not exist: not drawn, a later question.

## What is not covered?
- "Daily work", the study's other open area. The sample names and figures on the sheet are made up.

Related: docs/memory/ui/launch-journey.md, docs/memory/ui/dashboard-v2-overview.md, docs/memory/platform/install-design-step.md
