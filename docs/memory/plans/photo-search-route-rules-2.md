---
name: photo-search-route-rules-2
description: Plan photo-search-route, rules of 2026-12-23: a photo with a required credit goes to a canvas, never to a page; Pixabay on an open canvas; who downloads a copy in the Photos mode
---

## Where does a photo go whose credit is required? (PH2)
- The contract asks that a `credit_required` photo show its credit beside it (`plans/photo-search-route-contract.md`). A canvas layer carries the credit; a page has no place for one beside a picture.
- Architect (2026-12-23): a canvas takes such a photo with its credit. A page does not: the "Describe it" run and `place_photo` skip it silently and the search goes on with the next photo. With none left the answer is "none was found", not "cannot be searched for now".
- A place for a credit beside a page's picture is designer work of its own, not in this plan (`workflow/architect-open-items-2.md`).

## What about a Pixabay photo on a canvas that is open in the browser? (PH2)
- There the browser reads the pixels, and the panel's `connect-src` lets it reach `api.openverse.org` only (`waf.php`).
- Architect (2026-12-23): in PH2 it is refused on an open canvas and the assistant is told to pick an Openverse photo. Wherever the server saves the file, Pixabay works.
- Not chosen: adding the Pixabay hosts to `connect-src` untried. The panel's rule is not widened for an address nobody has tested.

## Who downloads a copy photo in the Photos mode? (PH4)
- Architect (2026-12-23): the server. A `copy` photo's `full` is downloaded by the site and the browser reads the site's own copy, which is what `copy` means in the contract and what the agent's route already does (`workspace/agent-canvas-stock-photos.md`). The panel's `connect-src` stays as it is.
- Previews are still shown as pictures from `thumb`.
- Once PH4 has built it, the assistant's photo on an open canvas goes the same way and PH2's refusal is taken out in the same PR.

Related: docs/memory/plans/photo-search-route.md, docs/memory/plans/photo-search-route-rules.md, docs/memory/plans/photo-search-route-contract.md
