---
name: assistant-page-photo-new-place
description: The Studio Assistant adds a picture where the page has none: where on place_photo and draw_illustration, new_pictures, a sample picture alone refused, an image not asked for (#18937)
module: designer_ai_photo
---

## How is a picture added where the page has none?
- By the same call: `where` (before, after, first_inside, last_inside) makes `node` the element the new picture goes beside or into, so one request is one proposal. The operation carries `before`, `after` or `parent` and `index` in place of `node` (`pg_design_ai_photo_op()`).
- The operation adds an empty image (`img-fluid`, its alternative text) and hands the Studio its id; the Studio fills it at Apply as it fills any other (`_sdAiPictureAll()`).
- A refused call adds nothing, so no empty image is ever proposed for a drawing that cannot be made.
- Before (#18937) only an image already on the page was a place: "draw a picture under the heading" took a sample picture, Apply and a second request.

## Can it fill a picture the same proposal added?
- Yes: the place is looked for on the page as the earlier calls leave it (`pg_design_ai_photo_call()`). page_insert, page_replace and page_rewrite answer the ids of the added pictures nothing fills yet (`new_pictures`).

## What does the server's check say of such a picture?
- Nothing: a picture the Studio fills counts as filled (`pg_design_ai_photo_filled_tree()`), on the card and in what the model reads. Without it the card said "A picture has no file".

## When is a sample picture refused?
- One `picsum.photos` or `placehold.co` picture alone in page_insert or page_replace (`pg_design_ai_photo_sample_alone()`): it reads as the picture that was asked for.
- The instructions say: no image nobody asked for; samples only in a new section made of more than a picture, and the answer names them as samples.

## What if the picture cannot be kept at Apply?
- The Studio says so and the added image stays empty on the canvas ("Double-click to select image"); Undo takes it away with the rest of the change.

## Tests?
- `tests/designer_ai_photo_test.php`; the instructions' wording is held by `tests/agent_guide_designer_test.php`.

Related: docs/memory/designer/assistant-page-photo.md, docs/memory/designer/assistant-draw-picture.md, docs/memory/designer/no-image-placeholder.md
