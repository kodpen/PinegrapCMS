---
name: product-picture-tiles-screens
description: Plan product-picture-tiles: the Pictures card, a tile's states, a picture's menu, the options sheet, the line under the tiles and the variant strip in words, by the drawing's boards
---

## How is the Pictures card put together? (board 2)
- Head: the title "Pictures", the count in the meta tone, then the quiet small buttons "Upload" and "Choose from Files" and the icon button "Upload options" (sliders). No filled button: Save is the screen's.
- Grid: six columns in the form column, four from 992 px down, three on a phone; gap 12 (8 on a phone). A tile is a square rounded 12 with the picture whole inside it. The first tile is the cover: two columns by two rows, the mark "Cover" at its foot.
- The last tile is dashed, a plus and "Add": a click opens the upload. Files dropped anywhere on the card upload; the card lights up while files are over it ("Drop to upload").
- Under the tiles one line: "Drag to change the order. The first picture is the cover." until something happens.
- Empty: one dashed area, "No pictures yet", "Drop photos here. The first one becomes the cover.", the two buttons inside it and not in the head. The double click that opened the picker goes.

## Which states does a tile have? (board 3)
- At rest the picture alone. Pointed at or in focus, and always on a touch screen: a grip at the top left, the menu button and Remove at the top right, on the media mark surface. Remove turns rose only when pointed at.
- Carried: lifted under the float shadow, its place a dashed accent slot. Menu open: an accent ring.
- Marks at the foot: "Cover"; "Small" (amber) on a photo uploaded here under the shop's minimum; "Address" on a picture kept as an address; "File is gone" (rose) when its file was deleted.
- Uploading: the tile in its place with the file's name, a percentage and a bar. Refused or failed: the reason in the tile with "Dismiss", and "Try again" after a failed request.

## What is in a picture's menu? (board 4)
- Head: the file's name; its size in pixels, weight and kind.
- "Make cover" (not on the cover), "View" (the panel's picture viewer), "Edit picture" (the Artifact Canvas).
- "Optimize" while the file is not optimised, afterwards "Optimized" with a tick and no action; "Scale down to N px" only above the shop's ceiling, behind a confirm that says the file gets smaller on every page that shows it; "Rotate left", "Rotate right".
- "Replace…" (the picker; the chosen picture takes this tile's place), "Show in File Manager", then "Remove from product" in the danger tone.
- The four file actions are left out for a person who may not edit the file and greyed on a picture kept as an address. On a phone the menu is the phone sheet and adds "Move earlier" and "Move later".

## What is in the options sheet? (board 5)
- "Upload options": the switch "Compress and scale down" with one line of help; "Upload to" (today's folder select); the rows "Image settings" (Site Settings where Image Optimization is, for who may open it) and "Template tags" (the dialog of today's code button).
- The switch is on when the screen opens and is saved nowhere; off and greyed with "Turned off in Image settings" when the shop's setting is off.

## What does the line under the tiles say? (board 6)
- One sentence about the last thing that happened, until the next: photos uploaded and what compression saved (teal tick); photos under the minimum, with "Show" that rings the tile (amber); a file action's result ("… optimized. 2.8 MB → 640 KB"); "… removed from this product. The file stays in the File Manager." with "Undo".
- Remove asks nothing; Undo puts the tile back in its place.

## How is a variant's strip drawn? (board 7; the keys of board 8 are in `product-picture-tiles-steps.md`)
- 38 px tiles rounded 9; the cross shows on the tile pointed at; tiles drag within their strip.
- The plus opens a sheet "Pictures of <variant>": the product's pictures to tick on and off, then "Choose from Files" and "Upload" for a picture the product lacks; one brought there joins the variant only.

Related: docs/memory/workflow/architect-draws-new-part.md, docs/memory/ui/screen-composition-rules.md
