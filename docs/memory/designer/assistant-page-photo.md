---
name: assistant-page-photo
description: The Studio Assistant's pictures for a page (SC8b, #17420): find_photos and place_photo (free photos), draw_illustration (an SVG Pinegrap AI draws), kept in the Photos folder only at Apply
module: designer_ai_photo
---

## Which tools are there?
- `find_photos` in a Studio request (`pg_design_ai_photo_find_tool()`): free photos that need no credit on the page (`platform/photo-route-copied-photos.md`). The search is the canvas's (`workspace/assistant-canvas-photos.md`), with its refusals; a phrase that finds nothing is searched by fewer words (`site-photos-search.md`). Unsplash is not offered: its photos need their credit shown.
- `place_photo` `{node, where, id, alt}`: the photo goes into an image of the page. The call reads the photo again from its source, so the title, credit and size on the card are the source's own; at most 6 a proposal.
- `draw_illustration` `{node, where, svg, alt, name}`: one SVG Pinegrap AI writes, at most 60,000 bytes and 120 elements, by the drawing guide's part Illustration in the tool's description (`workspace/agent-canvas-guide-illustration.md`). `draw_picture` stays for a chosen file or a colour with words over it (`assistant-draw-picture.md`).
- A bound picture, an element that is no image and a shared component are refused.

## How is a picture added where the page has none?
- By the same call: `where` (before, after, first_inside, last_inside) makes `node` the element the new picture goes beside or into, so one request is one proposal. A refused call adds no empty image.
- A picture an earlier call of the proposal added is a place too: page_insert, page_replace and page_rewrite answer the ids of the pictures they added (`new_pictures`).
- Before (#18937), only an image already on the page was a place: "draw a picture under the heading" took a sample picture, Apply and a second request.
- One sample picture alone (`picsum.photos`, `placehold.co`) in page_insert or page_replace is refused (`pg_design_ai_photo_sample_alone()`): it reads as the answer to the request. A new section's sample pictures stay, and the answer names them as samples.

## Who may have one drawn?
- The banner's right (`pg_site_banner_state()`, `pg_site_banner_refusal()`, `site-banner.md`), asked at the call and again at Apply for the person applying. The refusal names the setting that allows it (`pg_design_ai_photo_refusal()`): Workspace Settings, Pinegrap AI; or the "May use assistants" permission.
- The refusal stands before the place is looked at, and the request's first message carries it (`pg_design_ai_photo_start_line()`), so the first answer to "draw a picture" says why and offers a free photo, with nothing proposed. Before, a place that was no image hid it (#18937).
- Claude and applications draw with their picture route: `draw_illustration` from them is refused.

## What is written, and when?
- Nothing before Apply: the operation leaves the tree as it is, but for the empty image `where` adds, and gives the Studio a place `{kind: 'picture'}`. Only the Studio applies it ("This change puts a photo or a drawing on the page: …").
- At Apply `_sdAiPictureAll()` (`style_designer.src.js`) posts `designer/ai_photo_keep` for each: a photo is kept as a run keeps its own (`pg_site_photos_keep()`, 2,560 px at most), a drawing as the banner (`pg_site_banner_keep()`), in the public folder "Photos". The address, alt and, where the image has none, its size go into the image, on the page it was applied to whichever tab is open by then.

## What does the card show?
- "Free photo “…”" with its source, or "Picture drawn by Pinegrap AI", each with the picture itself (`preview`: the source's small copy, on a photo host only, or the cleaned SVG as a data address), its alternative text and "When applied".
- Work list: "Looked for free photos: “…”", "Placed a free photo", "Drew a picture".

## Tests?
- `tests/designer_ai_photo_test.php`; no photo source is asked.

Related: docs/memory/designer/site-photos.md, docs/memory/designer/site-banner.md, docs/memory/designer/assistant-site-add.md
