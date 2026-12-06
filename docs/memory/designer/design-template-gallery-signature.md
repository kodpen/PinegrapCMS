---
name: design-template-gallery-signature
description: Art Gallery template 1.3.0 (gallery-2): the artists page with the Artist Roster, the exhibitions page with the Private View Invitation and the Hang, motion, the theme check on a sandbox
---

## How is the artists page drawn?
- Page header, the Artist Roster (`$roster('gl-artists-roster', …)`), then "Every artist": the medium filter bar and the `artists_list` widget, which reads the Artists collection.
- The roster lists the five sample artists of `$artists` as `h3` names; each name is a `stretched-link` to `works?medium=` with the artist's medium in the Medium list's words (`aria-label` "Works by …"), since artist record codes are made at install and no link to one record can be written. Medium and studio beside it; a picture `pg-ag-peek` (alt empty) shows under the pointer from lg up.
- The peek picture has no `width`/`height`: a height attribute wins over the rule's `aspect-ratio` and made each line 240 px tall (seen on the sandbox). The heading is "The artists we represent" (Turkish plural); "Artists we represent" stays the figure's label, singular after the number in Turkish.

## How is the exhibitions page drawn?
- Page header with See the Calendar, the state filter bar and the `exhibitions_list` widget, then the next opening night as the Private View Invitation (`$private_view('gl-exhibitions-opening', 'night_lines', …)`, the same card as the home), then the Hang (`$hang('gl-exhibitions-hang', …)`) of the five works of the two exhibitions now on (After Hours, Second Life).
- The invitation's second button opens `exhibitions?status=Coming Soon`, so the page has one state link more than its filter bar.

## Where does the motion come from?
- The blocks' own interactions only: roster header fades and names rise (stagger 80); invitation card scales in; hang header fades and works rise (stagger 120). The collection lists stay still.

## Which blocks were reused and added?
- Reused: `artgallery-roster` (first placed here; its builder `$roster` sits beside `$hang` and `$private_view` at the end of `parts.php`), `artgallery-invitation`, `artgallery-wall`. Added: none. The User Styles ship the three blocks' rules (`pg_design_template_user_styles(array('artgallery-wall', 'artgallery-roster', 'artgallery-invitation'), …)`).

## What stayed as it was?
- The artist, work, exhibition, calendar and event pages, the collections and their forms, enquiries, viewing requests, shop, account and reviews. Installed designs are unchanged; only a new install gets the 1.3.0 pages.

## What did the theme check show?
- `design_preview.php` on a sandbox for artists, exhibitions and home: palettes terracotta, warm-mono, graphite × looks minimal, paper × light and dark × 1440 and 390 px (PR body of gallery-2). No text under 4.5:1 (3:1 large), no sideways scroll, one h1, no PHP or console error; no fixed colour to fix. The preview has no colour-mode script, so dark is set as `data-bs-theme` after load.

## Which tests cover it?
- `tests/design_template_gallery_artists_test.php` (`test_gallery_artists_page_roster`), `…_exhibitions_test.php` (`test_gallery_exhibitions_page_blocks`, the filters' count), `…_assembly_test.php` (version 1.3.0, the roster rule shipped).

Related: docs/memory/designer/design-template-gallery.md, docs/memory/designer/design-template-gallery-home.md, docs/memory/designer/designer-blocks-gallery.md
