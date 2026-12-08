---
name: design-template-playground
description: Playground 1.2.0: ink outlines that follow dark mode, the ribbon, polaroids and counters its pages place, its motion, what keeps a fixed colour, the tests
---

## What does it ship?
- A personal site for one person (owner `lang('Jane Cooper')`, [[design-template-text-contrast]]): home, about, things I make (six cards, each with a detail window), blog and post (comments from any visitor, [[design-template-threads]]), guest book with a wall of the latest hellos, now, say hi (messages become conversations), search, error.
- Account pages, inbox, conversation and staff directory in `registration`; the staff area, the blog and directory forms and the e-mail pages in `private`. Theme: fuchsia, playful (suggested: berry, clay-sky, fuchsia; playful, pill).
- Since 1.2.0 (the polishing round, #14226) it has a User Styles entry: the block rules `pg-marquee`, `pg-tilt`, `pg-ratio-1x1` and its own `pl-` rules.

## Why are its outlines `pl-ink`, not `border-dark`?
- The thick outlines of stickers, cards, frames and buttons were `border-dark`: black in every mode, so they vanished on a dark design (seen on the sandbox). `.pl-ink` sets `border-color: var(--bs-emphasis-color) !important` (the `!important` beats Bootstrap's `.border*` shorthand): near black on light, near white on dark. The e-mail pages keep their inline border colour as well (mail clients read no theme).

## Which palette blocks do its pages place?
- Reused, none added: Marquee: Big Words (`marquee-words`) as the home page's ribbon of what Jane does, right under the hello, on `text-bg-primary` (`.pl-ribbon`, its pause control `pl-ribbon-pause`).
- Gallery: Polaroid (`gallery-polaroid`) as A few photos, four prints with caption and place; Stats: Counter (`stats-counter`) as the about page's four figures in an ink-outlined `bg-body` card, each counting up (`_fx` `count`), with a hidden `h2`.
- The home page's photo carousel autoplayed (`data-bs-ride`), which fails WCAG 2.2.2 ([[designer-block-motion]]); the polaroids replaced it, and the card highlight says "a table of instant photos".

## Where does it move?
- `props._fx` only, never on a widget's `shared_ref` (`$list_in()` wraps the home posts in a plain `div` that fades in). Home: the hello rises on load (stagger 120), the photo frame scales in on load; Currently cards, the three teasers and the polaroids rise on view with a stagger. About: the photo rotates in, the skills card and timeline rise, the figures count. Things I make: the six cards rise. Other pages stay still.

## What keeps a fixed colour, and why?
- The sticker, Currently and project tones (`text-bg-warning|info|danger|success`, `bg-<tone>-subtle`): the template's many-coloured stickers; they follow dark mode, not the palette. The avatar's placeholder picture is fuchsia (`placehold.co/…/a21caf`): sample content the operator replaces with a photo.

## How was it checked?
- Sandbox, `design_preview.php?template=pinegrap-playground&page=<key>&look=<look>&palette=<palette>&still=1`, reduced motion, `data-bs-theme` for dark: home, about, projects × berry, clay-sky, fuchsia × playful, pill × light, dark at 1440 and 390 px, `pg_contrast.js` over the body: nothing under its minimum, no sideways scroll, no PHP message.
- Tests: `tests/design_template_playground_pages_test.php` (version, User Styles rules, no `border-dark`, ribbon structure, no autoplay, four polaroids, every `_fx` kept by `pg_fx_normalize()`, four counters); `tests/design_template_playground_test.php` (comment threads).

Related: docs/memory/designer/design-template-own-look.md, docs/memory/designer/design-template-theme-colours.md
