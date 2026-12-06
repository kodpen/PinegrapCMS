---
name: design-template-gallery-home
description: Art Gallery template 1.2.0 (gallery-1): the home drawn on the Art Gallery blocks (private view invitation, hang), motion, what left the home, the theme check on a sandbox
---

## How is the home drawn?
- Hero (words rise on load, the picture fades in after them), the exhibitions widget, the next opening night as the Private View Invitation, the artists widget with the mediums, the works as the Hang, advisory, collectors with Google reviews, the Journal.
- `$private_view('gl-home-opening', 'night_lines', …)`: Night Lines and its artist, the evening in words, its `dates`, the gallery's address; Request a Private Viewing opens `viewing?exhibition=`, See the Exhibitions `exhibitions?status=`.
- `$hang('gl-home-hang', …)`: five works of `$works` (one large, one small) with technique and size, the state's word and dot; Enquire opens `enquire?artwork=` on each work not sold.
- Both builders sit at the end of `parts.php` and draw the blocks' nodes and classes ([[designer-blocks-gallery]]); their rules ship with `pg_design_template_user_styles(array('artgallery-wall', 'artgallery-invitation'), …)`. The roster is not placed on the home (the artists widget reads the collection); it stands on the artists page ([[design-template-gallery-signature]]).

## What left the home?
- The figures row and the "Collecting" story band (stock bands, [[design-template-own-look]]); both stay on About. The artists band lost its tint, so the invitation's tinted band does not touch another.

## What did the theme check show?
- `design_preview.php` on a sandbox for all fifteen preview pages, palettes terracotta, warm-mono and graphite, looks minimal and paper, light and dark, at 1440 and 390 px: see PR #13973. The site pages carry no fixed colour class; the e-mail pages keep inline colours on purpose (forced light for mail clients). The viewing band is dark on purpose (`data-bs-theme="dark"`), its colours from the palette.

## Which tests cover it?
- `tests/design_template_gallery_public_test.php` (`test_gallery_public_home_blocks`, links by answers incl. artwork, exhibition and status), `…_assembly_test.php` (version 1.2.0, the block rules shipped from the family file, no roster rule).

Related: docs/memory/designer/design-template-gallery.md
