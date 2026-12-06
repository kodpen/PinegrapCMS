---
name: decisions-made-product-157
description: Decisions made, product part 157 (2026-12-04), design templates: Publish asks on a site that has pages; a deleted design takes its template's folders, components and menu items to the Recycle Bin
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. An earlier part: `decisions-made-product-156.md`.

## What does Publish do on a site that has pages? (owner, 2026-12-04, agent channel poll 10, message 311)
- Before: the template's home page stayed at `/anasayfa` while `/` showed the earlier home page; a page whose name was taken came with "-2" (32 of 58 pages for a second template); every earlier page stayed (`designer/design-template-install-gaps.md`).
- His answer: "A: Yayınlarken sorsun". Not chosen: "B: Hep yerine geçsin", "C: Bugünkü gibi kalsın".
- Decided: Publish asks. "Make this the site's design": the template's home page becomes the site's home page, earlier pages of the same name go to the Recycle Bin (they can be restored), no "-2" name is made. "Install beside it": as before.
- Built by step TF4 (`designer/design-template-replace.md`).

## What does a deleted design take with it? (owner, 2026-12-04, agent channel poll 11, message 312)
- Before: the design and its pages went to the Recycle Bin; the template's folders, components and menu items stayed on the site, with menu links that open nothing.
- His answer: "A: Onlar da kutuya gitsin". Not chosen: "B: Bugünkü gibi kalsın".
- Decided: the template's folders left empty, its components and its menu items go to the Recycle Bin with the design and come back with it when it is restored. A part another design uses stays.
- Built by step TF7 (`designer/design-delete-template-parts.md`).

Related: docs/memory/workflow/decisions-made-product-156.md, docs/memory/designer/design-template-refresh-rules.md, docs/memory/designer/design-template-install-gaps.md
