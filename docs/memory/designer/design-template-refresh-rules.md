---
name: design-template-refresh-rules
description: How a shipped design template gets a later feature (booking, calendar, tickets, ratings, map): installed designs unchanged, switched on never off, samples only where none, existing widgets
---

## Why do shipped templates get later features?
- Owner (2026-12-04, agent channel messages 298 and 302, `workflow/decisions-made-product-154.md`): the features built after the templates are added to every shipped template whose trade needs them; what a template needs is switched on when it is chosen; an updated template also gets a look of its own, with motion; new theme colours and looks. No new template is started.
- Built in the 46 TR steps, one template a PR, from the review in `design-template-install-gaps.md`. Each step's file is the template's (`design-template-<name>-….md`; grep the designer `INDEX.md` for `TR<n>`).

## What binds a change to a shipped template?
- An installed design is never changed: a template is read only when a site opens it. A change raises the template's `version`.
- Publishing switches a feature on, never off (`design-template-features.md`). Sample records are made only where the site has none of that kind, and are the operator's to change or delete (`design-template-booking.md`).
- A feature is placed with the widget, block or product kind the product already has (`system-widget-change-checklist.md`). One with no such part is left out and named in the PR body under "Needs from the designer"; a template change builds no widget.
- The request form of a trade stays beside a booking page, as BK10 left it (`booking-templates.md`). Trades that sell a range of days (hotel, carrental, travel, campsite, ferry, marina) get no booking widget.
- Every text through `lang()`, Turkish by `php tools/tr_add.php`. A change that needs a column stops and asks (CLAUDE.md, Fixed rules 5).

## How is a feature added to a template?
- It gets its page, or its place on the page the trade expects, a menu or footer link, and its name in the template's `features` list.
- A new page carries motion from the interactions on nodes (`design-template-own-look.md`); a template that had its own-looks round keeps its block family.
- A template whose own look is not made yet (`plans/design-template-own-looks-order.md`) gets its `-1` and `-2` after the feature change, never in the same PR (`workflow/coordinator-no-plans.md`).

## What do the feature words mean?
- "Booking": a `book_online` page with the booking widget and the template's `booking` key (sample services, hours). "Queue": a link to the walk-in queue's page; none was placed, as `queue.php` needs a place id a template cannot name (`design-template-salon-shop-map.md`).
- "Calendar": a page with `calendar_view` and its event page, and the template's `events` key: Publish makes a sample calendar and events dated from that day while the site has none to come (`design-template-events-key.md`). "Tickets": event tickets on those events.
- "Ratings": `'rating' => true` on the product page's comments. "Map": the "Map of places" block on the contact page.

## Which templates carry which lists?
- `features`: every `pinegrap-*` template but drivingschool, ferry, filmstudio, forum, playground, portfolio, recruitment, social and travel, which the review found lacking nothing (drivingschool has only the `booking` key).
- `booking`: the 22 templates that place the booking widget (`design-template-booking.md`).
- `palettes` and `looks`: all 55 `pinegrap-*` templates, equal to `design-template-theme-suggestions.md`, guarded by `tests/design_template_theme_suggestions_test.php`.

Related: docs/memory/designer/design-template-install-gaps.md, docs/memory/designer/design-template-replace.md, docs/memory/designer/design-delete-template-parts.md
