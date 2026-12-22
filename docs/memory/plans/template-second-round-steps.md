---
name: template-second-round-steps
description: Steps of plans/template-second-round.md: TS1 the look's key and the test, TS2 to TS15 the theme pass by groups of templates, TF1 sample events; what every step keeps
---

## Which steps make the templates follow the look?
- TS1 (S, product). `data-pg-look` on `<html>` with the design's look key, on the site (`pg_design_theme_links()`), the canvas (`_sdThemeApply()`) and the preview (`_sdPreviewDocHtml()`); empty with no look. `tests/design_template_look_wins_test.php`: in a template's files no `rounded-pill` or `rounded-0` on a `btn` node and no font token outside `[data-pg-look]`, with a list of templates not moved yet that may only shrink. Memory: `designer/design-template-look-wins.md`.
- What a TS step does to each of its templates: `template-second-round.md`, "What does the theme arm change in a template?". TS2 to TS15 are free of each other and run side by side (owner 2026-12-21, `workflow/coordinator-no-plans.md`).
- TS2 (M) Salon, events, courses, law.
- TS3 (M) Realestate, portfolio, appstudio, launch.
- TS4 (M) Dealership, hotel, market, social.
- TS5 (M) Gym, magazine, charity, travel.
- TS6 (M) Photo, wedding, construction, forum.
- TS7 (M) Music, school, museum, architecture.
- TS8 (M) Campsite, cityhall, library, marina.
- TS9 (M) Theatre, restaurant, drivingschool, sportsclub.
- TS10 (M) Pharmacy, ferry, coworking, florist.
- TS11 (M) Homeservices, veterinary, filmstudio, brewery.
- TS12 (M) Carrental, gallery, skiresort, recruitment.
- TS13 (M) Bakery, podcast, planetarium.
- TS14 (M) News: its colours follow the palette on 40% of the home's paints. With it the button corners of clinic (4 buttons) and playground (28), which no other step holds.
- TS15 (M) Zoo: 565 status colour classes carry its green, tied to the palette.
- Done: TS1 #14276, TS2 #17179.
- hello, store, boutique, bookshop and cafe already follow the look and are not on the test's list; clinic and playground are on it for their button corners alone (TS14).

## Which steps add the features?
- TF1 (S, product). A template's `events` key: on Publish a sample calendar and a few events dated from the day of publishing, only where the site has no calendar, as `catalog` and `booking` do (`designer/design-template-booking.md`).
- TF2 to TF15, the templates of TS2 to TS15, and TF16: `template-second-round-steps-2.md`.
- Done: TF1 #14274.

## What does every step keep?
- One template file is one worker's at a time: a step waits while another open PR holds one of its templates, and says so in the channel instead of starting.
- A part the product lacks goes into the PR body under "Needs from the designer"; no step builds a widget.
- A step that would need a column stops and asks (CLAUDE.md, Fixed rules 5).
- Every text through `lang()`, Turkish by `php tools/tr_add.php`; the template's tests and `tests/design_template_theme_suggestions_test.php` run before the push.

## How does the plan close?
- The rules move to `designer/` (`design-template-look-wins.md`; `design-template-refresh-rules.md` gains the second round), the review lines that were not built go to `designer/design-template-install-gaps.md`, and the plan's four files are deleted.

Related: docs/memory/plans/template-second-round.md, docs/memory/plans/template-second-round-steps-2.md, docs/memory/workflow/plan-step-state.md
