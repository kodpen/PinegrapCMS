---
name: decisions-made-product-254
description: Decisions made, product part 254 (2026-12-18): the Artifact Canvas's Photo item on every canvas with a free photos section and examples; the assistants reach the free photos
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries.

## Is the Photo item on every canvas, with free photos in it? (owner, 2026-12-18, agent channel message 3667, recorded in 3671)
- Asked first (agent channel message 3656): "artifact canvasın içine ücretsiz hazır görsellrin olduğu bir aracı koyabilirmiyiz? unsplash api anahtarı istiyor o olmaz". The answer: Import › Free photos (Openverse) is there already, keyless. Poll 310 asked where it should stand.
- Owner (2026-12-18), in place of a vote, with a picture of a blank canvas holding a picked photo and a rail without its Photo item: "mesela ücretsiz görsel oldugunu bilmiyordum bile, bir sorunda ücretsiz görsel seçince görsel düzenleme sol menüsü gelmiyor, hep görünür olsa ve içinde ücretsiz görsellerin olduğu bir bölüm olsa iyi olur. ayrıca asistanlar bu görselere erişebilsin. birde varsayılan aramadan birkaç tane görünsün örnek"
- So: the rail's Photo item is drawn on every canvas, a blank one too; it holds a section of free photos; a few photos of a default search show there before anything is typed; Pinegrap AI and Claude can search the free photos and place one.
- Why: the search was a row of Import's menu he had never met, and a picture added to a canvas had no editing tools at hand.

## What follows from it?
- Architect (2026-12-18): for the item to mean something on a canvas, Crop and Adjust work on a picture layer there; Redact and Select area stay an opened photo's. Built by #16527 (the Photos mode, `ui/image-editor-photos-mode.md`), #16536 (Crop, `ui/image-editor-canvas-crop.md`) and #16571 (Adjust, `ui/image-editor-canvas-adjust.md`).
- It adds to the decision of 2026-11-04 (`decisions-made-product-27.md`): the Image item stays off the rail and Import stays; the Photo group is what every canvas shows.
- No key is asked of a site for photos. A site that typed its own Unsplash key keeps it; since 2026-12-22 Unsplash may also reach a site through the Kodpen API's photos route (`decisions-made-product-285.md`).
- The assistants' part is built: Pinegrap AI and Claude search the free photos and add one to a canvas (`workspace/assistant-canvas-photos.md`).

Related: docs/memory/ui/image-editor-photos-mode.md, docs/memory/ui/image-editor-rail.md, docs/memory/ui/image-editor-openverse.md
