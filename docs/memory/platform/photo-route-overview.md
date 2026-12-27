---
name: photo-route-overview
description: Free photo searches through the Kodpen API's photos route, start here: why, what every part keeps, which file holds what, PH1 to PH4 with PRs, the rules of 2026-12-23, what is not in it
---

## What is it, and why?
- Owner (2026-12-22, `workflow/decisions-made-product-285.md`): a site's free photo searches ask the Kodpen API's photos route, which holds the sources' keys; keyless Openverse is only the fallback.
- Without a key Openverse gives one address 10 searches a day, so a site made from a description kept sample pictures (`designer/site-photos-search.md`).

## What does every part keep?
- Nothing leaves the site but what part 285 lists. A call sends no `X-Pinegrap-Site`, no licence key and no cookie; a test of the built request proves it.
- No key is typed and no screen asks for one. No schema: the installation id and the hold-back times live in the state file Send feedback uses (`platform/send-feedback.md`), each under a key of its own.
- The tests use a stand-in; none asks the route or a photo source. A test address comes from `PG_VENDOR_API_URL`.
- A photo already on a page or a canvas is never changed.
- The server's side is not this repository's: a fault or a missing field of the route goes to the architect, never around it in the software.

## Which file holds what?
- `photo-route-contract.md`: the route's two calls, a photo's fields, every answer.
- `photo-route.md`: the client, what a call sends, what each answer does, the waits, what is told when no photo can be searched for (PH1, #18079; the words PH3, #18412).
- `photo-route-copied-photos.md`: photos of any source the site may copy, ids, hosts, the credit, how an open canvas reads the pixels (PH2, #18330).
- `ui/image-editor-photos-mode.md`: the canvas's Photos mode asks the site, not the photo source (PH4, #18548).
- Around them: `designer/site-photos-search.md`, `workspace/assistant-canvas-photos.md`, `workspace/agent-canvas-stock-photos.md`.

## What did the architect rule on 2026-12-23?
- A photo whose credit is required goes to a canvas, whose layer carries the credit, never to a page: a page has no place for a credit beside a picture. With none left the answer is "none was found".
- A copy photo is downloaded by the server and the browser reads the site's own copy; the panel's `connect-src` stays as it is.
- Not chosen: adding a photo source's hosts to `connect-src` untried.

## What is not in it?
- Choosing or ordering the sources in the software (`workflow/decisions-made-product-285.md`).
- A site's own Unsplash key, its page and the searches made with it: they stay.
- A picture drawn by Pinegrap AI, and the Unsplash dialog of the rich text editor.
- A place for a credit beside a page's picture: designer work of its own (`workflow/architect-open-items-2.md`).

Related: docs/memory/platform/photo-route.md, docs/memory/platform/photo-route-contract.md, docs/memory/platform/vendor-api-decisions.md
