---
name: drawing-3d-hunt
description: Bug hunt of 3D drawings from the order to the page: what was at fault, what read clean, what was left
---

## What was at fault and is fixed (#22485)?
- A layer id is counted per page of a canvas (`l1` stands on several), and the 3D mode looked its layers up by the id alone. Replacing a drawing's picture on one page left its old recipe, and any change dropped the recipe of one of two pages' drawings. The key is now the page's id and the layer's (`eachPlaced()` in `pg_image_editor_drawing3d.js`).
- Another page opened did not order the full size of the drawing left: `drawing3dLeave()` takes the layer, not its id.
- Once the day's number was used up, a drawing already made that day was refused too (`pg_drawing_3d_send()` asks for it now).
- A draft placed on a canvas on its second day was refused, as the address keeps a file one day and the site its answer two (`pg_drawing_3d_picture()` has it drawn anew).
- A turning object whose picture failed before the page's script ran stayed an empty slider in the tab order (`pg_turning_object.js`).

## What read clean?
- `turning_object.php`, `picture_loop.php`, `picture_drawing.php`, the API's drafts and guide, a canvas edited with an old version number (409, asked again before a file is made).
- A turning object a day later: its order always goes to the address, so views and the 3D file are drawn anew.

## What was left, and why?
- Read, not tried: a recipe over 60,000 bytes ordered from the canvas is refused as "not a JSON object": only a recipe grown by hand gets there; the API and the assistants name the limit.
- Read, not tried: the very first order of a site takes no lock, as its folder is made after it: two at once could lose one count.
- The loop of a drawing without a ground: #22417.

Related: docs/memory/platform/drawing-3d-overview.md, docs/memory/platform/drawing-3d-client.md, docs/memory/designer/turning-object.md
