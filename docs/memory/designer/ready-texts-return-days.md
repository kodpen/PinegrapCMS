---
name: ready-texts-return-days
description: The designer's ready blocks and the Artifact Canvas's ready designs name no number of return days: what they say instead, why, which texts keep a number, the test
module: image_editor
---

## Why does a ready text name no number of return days?
- A ready block and a ready design are copied into the page or picture as plain text, so they cannot follow the shop's return period ([[shop-return-period]]). Before, they promised 14 or 30 days whatever the shop had set (#20693). The shop writes its own number.

## What do they say instead?
- `launch-buy`: "Free delivery, and free returns if you change your mind."
- `market-basket`: "Easy returns" over "Not right? Send it back, whichever shop it came from."
- `store-campaign`: "Fresh arrivals in every category, sent the same working day, and no fuss if you send something back."; its promise "Easy returns" stands under it, so the lead does not repeat those words.
- `boutique-wrap`: "An easy exchange if it does not suit them".
- The canvas's story "Did you know?" (`startStoryTipsTwo`): "Easy returns".

## Which texts keep a number of days?
- The canvas sample of a return's decision note, "Please send it back within 14 days." (`style_designer.src.js`): what staff wrote to one buyer about one return, drawn only on the designer's canvas and never saved into a page.
- Days that are not about returns: a trial, a delivery time, a loan of a library, a hire.

## How is it tested?
- `tests/ready_texts_return_days_test.php` reads every `_sdT()` text of the block family files and of the core script, and every label of `pg_image_editor_strings_starts()`: none has a number of days, weeks or months, in figures or in words, beside a word for giving goods back; the same for their Turkish, German, Spanish and French.

Related: docs/memory/designer/designer-block-family-files.md, docs/memory/ui/image-editor-starts-designs.md
