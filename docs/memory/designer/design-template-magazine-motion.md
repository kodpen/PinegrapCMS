---
name: design-template-magazine-motion
description: Magazine 1.4.0: the sections' ribbon (pg-marquee) under the cover, a section page's chips, the story's writer card, and the quiet fades on the home, section, issues and contributors pages.
---

## Which palette blocks do its pages place since 1.4.0?
- Reused, none added (the polishing round's magazine step, #14200): Marquee: Big Words (`marquee-words`) as the home page's sections ribbon; News: Trending Topics (`news-trending`) as a section page's other sections; News: Author Box (`news-author-box`) as the story's About the writer card. Each is the block's structure and classes drawn by the template's PHP tree, with its own content; layer names avoid "News" (Turkish would say haber, [[design-template-magazine]]).

## How is the ribbon built?
- `$ribbon()`, right after the cover's band: `section.pg-marquee.pm-ribbon` (named The sections) → named, focusable `pg-marquee-viewport` → track → two groups of the six section links with an accent asterisk between; the copy group `aria-hidden`, its links `tabindex="-1"`; the pause control under it (`pm-ribbon-pause`). The `pg-marquee` rule ships in the User Styles ([[designer-block-motion]]).
- Each group is at least `100vw` wide with `justify-content:space-around` under no-preference motion: six names are narrower than a wide screen, and space-around keeps the seam's gap equal to the others (group gap = end padding).
- `.pm-ribbon-word`: Fraunces 400, ink, underline and an ink ring on focus. The Latest band after it has its full top padding (a different surface follows).

## How do a section page's chips work?
- `$section_chips($key)` replaces the old centred `nav` with `smartActive`: a `nav` named Other sections, the Sections label, and a `pm-chips` strip (`role=region`, Section links, `tabindex=0`, sideways scroll on a phone). Chips are filled pills: `btn-secondary`, the page's own `btn-primary` with `aria-current="page"`. Never outlined: the template allows no outlined button with words ([[design-template-magazine-a11y]]).

## What is the writer card?
- A `card rounded-4 bg-body` aside named About the writer: the optional byline photo, the kicker, the byline link (`p.pm-title h4`, no new heading), the one line, a `btn-primary` More by this writer (href `__page_link` to `{{tab:author}}` with `author` = `byline`; the byline is a required field) and Meet our contributors.

## Where does it move?
- `props._fx` only, never on a widget's `shared_ref`: `$list_in()` wraps a widget in a plain `div` that fades in. Cover: fade on load; the latest, editors' picks, recent issues, the issues index and the writer card: fade on view; section tiles and contributor cards: `slide-up` with a 90 ms stagger; a section page's list fades in on load. No other effect: the magazine stays calm.
- Tests: `tests/design_template_magazine_motion_test.php`.
