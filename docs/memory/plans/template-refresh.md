---
name: template-refresh
description: Plan (owner 2026-12-04): shipped design templates get the features built after them, switched on and set up at publish; an updated template gets its own look; new palettes and looks
---

## What is asked?
- Owner (2026-12-04, agent channel messages 298 and 302, `workflow/decisions-made-product-154.md`): the features built after the templates are added to every shipped template whose trade needs them; what a template needs is switched on when it is chosen; an updated template also gets a look of its own, with motion; new theme colours and looks. No new template is started.
- What was found on a throwaway site: `designer/design-template-install-gaps.md`. Which template lacks what: `template-refresh-steps.md`, `template-refresh-steps-2.md`.

## What binds every step?
- An installed design is never changed: a template is read only when a site opens it. A step raises its template's `version`.
- Publishing switches a feature on, never off. Sample records are made only where the site has none of that kind, and are the operator's to change or delete.
- A feature is placed with the widget, block or product kind the product already has (`designer/system-widget-change-checklist.md`). One it has no such part for is left out and named in the PR body under "Needs from the designer"; no step builds a widget.
- The request form of a trade stays beside a booking page, as BK10 left it (`designer/booking-templates.md`). Trades that sell a range of days (hotel, carrental, travel, campsite, ferry, marina) get no booking widget here.
- Every text through `lang()`, Turkish by `php tools/tr_add.php`. No schema: a step that needs a column stops and asks (CLAUDE.md, Fixed rules 5).

## Which steps come first?
- This plan's holder, the architect, marks lines `free`: a step is a coordinator's to give out only once its line carries that word.
- TF1 (M, `free`) Features a template needs: a top-level `features` list in the template file, each name one switch of Settings › Features or the shop; Publish switches on those that are off and its dialog lists them first. `requires` stays as it is. A test over all templates refuses an unknown name.
- TF2 (M, `free`) Bookings set up at Publish: a template's `booking` key carries sample services (name, minutes, price), staff and weekly hours; Publish makes them when Settings › Bookings has no service. The 14 templates that place the widget get the key. The set-up journey shows "Booking hours" for every template that places the widget, read from the template, not from the list in `pg_launch_journey_template_purpose()`.
- TF3 (M) Palettes and looks: new ones, and a template that suggests several (the first is worn). Freed when its sheet stands in `designer/` and the owner has seen it.
- TF4 (M) Publish onto a site that has pages, and what a deleted design leaves: freed on the owner's answers (agent channel messages 311, 312).

## How is a template's step done?
- TR steps, one a template, one PR: the template's line in the steps files. Each feature gets its page or its place on the page the trade expects, a menu or footer link, and its name in `features`; a new page carries motion from the interactions on nodes (`designer/design-template-own-look.md`).
- A TR line is freed when TF1 and TF2 have landed. Claim as `[plan:template-refresh] <step> — <topic>`.
- A template whose own look is not made yet (`design-template-own-looks-order.md`) gets its `-1` and `-2` after its TR step, never beside it: the same files.
- Templates with no line lack nothing that was found: forum, hello, playground, portfolio, social, recruitment, ferry, filmstudio, travel; drivingschool gets only TF2's key.

## What closes it?
- TF9 (S) Close-out: the lasting rules into `designer/`, `design-template-install-gaps.md` corrected, the plan files deleted.
