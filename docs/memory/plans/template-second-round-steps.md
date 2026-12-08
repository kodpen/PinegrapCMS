---
name: template-second-round-steps
description: Steps of plans/template-second-round.md: TS1 the look's key and the test, TS2 to TS15 the theme pass by groups of templates, TF1 sample events, TF2 to TF16 the features by the same groups
---

## Which steps make the templates follow the look?
- TS1 (S, product). `data-pg-look` on `<html>` with the design's look key, on the site (`pg_design_theme_links()`), the canvas (`_sdThemeApply()`) and the preview (`_sdPreviewDocHtml()`); empty with no look. `tests/design_template_look_wins_test.php`: in a template's files no `rounded-pill` or `rounded-0` on a `btn` node and no font token outside `[data-pg-look]`, with a list of templates not moved yet that may only shrink. Memory: `designer/design-template-look-wins.md`.
- TS2 to TS15 (M each, after TS1; free of each other). What a step does to each of its templates: `template-second-round.md`, "What does the theme arm change in a template?".
  - TS2 salon, events, courses, law. TS3 realestate, portfolio, appstudio, launch. TS4 dealership, hotel, market, social. TS5 gym, magazine, charity, travel.
  - TS6 photo, wedding, construction, forum. TS7 music, school, museum, architecture. TS8 campsite, cityhall, library, marina. TS9 theatre, restaurant, drivingschool, sportsclub.
  - TS10 pharmacy, ferry, coworking, florist. TS11 homeservices, veterinary, filmstudio, brewery. TS12 carrental, gallery, skiresort, recruitment. TS13 bakery, podcast, planetarium.
  - TS14 news (its colours follow the palette on 40% of the home's paints). TS15 zoo (565 status colour classes carry its green: tied to the palette).
- hello, playground, store, boutique, bookshop, clinic and cafe already follow the look; they are not on the test's list.

## Which steps add the features?
- TF1 (S, product). A template's `events` key: on Publish a sample calendar and a few events dated from the day of publishing, only where the site has no calendar, as `catalog` and `booking` do (`designer/design-template-booking.md`). Test and memory in `designer/`.
- TF2 to TF15 (M each): the templates of TS2 to TS15, each after the TS step of the same number, calendars after TF1. For each template: what every template gets (`template-second-round.md`, "What does the feature arm add?") and the candidates of its review line.
- TF16 (M, after TF1): store, boutique, bookshop, clinic, cafe, hello and playground, which have no theme step.
- A TF step that passes the size limit lands as one PR a template; the title names the templates it carries.

## What does every step keep?
- One template file is one worker's at a time: a step waits while another open PR holds one of its templates, and says so in the channel instead of starting.
- A part the product lacks goes into the PR body under "Needs from the designer"; no step builds a widget.
- A step that would need a column stops and asks (CLAUDE.md, Fixed rules 5).
- Every text through `lang()`, Turkish by `php tools/tr_add.php`; the template's tests and `tests/design_template_theme_suggestions_test.php` run before the push.

## How does the plan close?
- The rules move to `designer/` (`design-template-look-wins.md`; `design-template-refresh-rules.md` gains the second round), the review lines that were not built go to `designer/design-template-install-gaps.md`, and the plan's four files are deleted.

Related: docs/memory/plans/template-second-round.md, docs/memory/workflow/plan-step-state.md
