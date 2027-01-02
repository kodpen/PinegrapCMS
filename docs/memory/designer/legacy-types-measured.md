---
name: legacy-types-measured
description: Which page types the bulk move converts (none in 2026.11.0): the architect's rule, the figures of both starting sites at 1,440 and 390 px, how they were measured, why the list stays empty
module: legacy_to_designer_plan
---

## Which page types does the run convert?
- None. Architect (2026-12-25): in this release the step converts a page of a type only where a measurement has shown the page unchanged, in a classic theme and in a design on Bootstrap alike. `pg_ltd_type_kinds_measured()` lists those kinds; it is empty.
- Every other page that would convert has the state `look` (`pg_ltd_type_target()`): it stays a System region, under "Stays code, drawn as on the site". The dry run gives the reason and the way by hand: "Convert to design elements" in the editor, where the designer sees the page before saving.
- Regions (common, designer, page regions, menus and widgets) convert as before: `legacy-page-parts.md`.

## What was measured on 2027-01-01?
- Both starting sites, every classic style moved, the types let through on a sandbox only, signed out, 1,440 and 390 px. 76 pages convert on each site; the four runs give the same counts:

| Of 76 pages | Pages |
|---|---|
| look the same | 10 |
| look different by their own content | 39 |
| send a signed-out visitor to another sign-in address | 27 (14 another picture, 13 the same) |

- The 10 are not the same ten: billing information (2) is the same only on the Turkish site, the photo galleries (2) only on the English one, where the move itself leaves them alone. On both: login, forgot password, order preview (2, empty cart), and four that only redirect signed out (account profile, affiliate sign-up, view order, log out).
- Signed in, folders opened, with an event, a record a form and a filled cart (1,440 px): the same were forgot password, both galleries and e-mail preferences on the English site; order preview, account profile, affiliate sign-up and view order changed.
- Why they differ, by cause: [[legacy-types-causes]].

## Why is no kind on the list?
- The list names a kind, and a kind holds pages with their own layout file and pages on the stock layout. Login, forgot password, photo gallery and order preview were set to the stock layout and moved again: all changed, on both sites and widths.
- Nearest, with their own file only: forgot password and photo gallery. Login looks the same but changes the sign-in address of other pages.

## What counts as "the same"?
- At most 3,000 pixels that differ by more than 24 of 255, a different height counted whole. Classic against itself gave up to 1,028 (the CAPTCHA question); a line one pixel lower gave 2,771 at most; the next value was 8,511. A sample of both verdicts was looked at.
- Three copies of each site: classic, moved without the types, moved with them. The middle one tells the move's own changes from the types'.
- Random numbers fixed, animation off, outside addresses blocked except jQuery, jQuery UI and flexslider, served from local copies. The clock has to run and the shot to wait 3.5 s: card layouts and sliders are laid out by script, and an early shot differs from page to page by chance. A page that differs is shot again, classic twice.
- A shift of 1 px or less on a phone that comes from a picture's `srcset` file rounding to another height is not counted as a difference.
- A shot counts only after the page has settled, about 3.5 s after load.
- Status, title, links, fields and pictures were compared too.

## Not measured?
- A design on Bootstrap, the filled pages at 390 px, a catalog or cart on the stock layout. The Turkish site left the package (`platform/install-starter-turkish-old-name.md`): it was taken from the commit before.

Related: docs/memory/designer/legacy-types-causes.md, docs/memory/designer/legacy-types-step.md, docs/memory/designer/legacy-stock-types.md, docs/memory/designer/legacy-moved-look.md
