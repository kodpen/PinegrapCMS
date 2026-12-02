---
name: bug-hunt-areas-photo-gallery
description: Bug hunt of the Photo Gallery widget and the classic photo gallery page (2026-12-02, #12921): eight faults fixed, issue #12935, the screens opened on a sandbox, what read clean
---

## What was read?
- `includes/fn/widgets_photo_gallery.php`, `get_photo_gallery.php` (both layouts), `software_init_photo_gallery()` in `frontend.src.js`, `assets/lib/lightbox/jquery.lightbox-0.5.js`, the widget's settings, starter, canvas samples and token palette in `style_designer.src.js`. Tests `tests/photo_gallery_*_test.php`: all passed before the hunt.

## What was fixed?
- Classic page listed form and comment attachments as photos (broken pictures); now `attachment = 0` as the widget ([[photo-gallery-classic-page]]).
- Lightbox button pictures pointed at a missing folder: no close button picture.
- Lightbox caption (the photo's description) was written as markup; now text.
- Lightbox "Image 2 of 8" was English on every site; now through the page's translate map.
- An empty album read "0 Photo" (widget and classic); `pg_gal_count_label()`.
- Classic album holding only albums below it could not be opened; its name is a link.
- Classic page with an empty album stopped its script ("reading 'parentNode'").
- Widget starter's picture alt was the file name; new token `__gallery_item_alt` ([[photo-gallery-widget]]).

## Which issue was opened?
- #12935: the lightbox wider than a phone, classic album frames far taller than the picture, broken pictures on the widget's canvas. All three fixed by the PR of #12935: the lightbox fits the window, the frames are placed out of the flow (the cause was no theme rule outside system themes, not only the 250 ms timer) and sized on the load, the canvas draws a bound `<img>` element's sample picture.

## Which screens were opened?
- Sandbox: a classic gallery (system layout, 4 columns) at 1,440 and 390 px light and dark, albums, an album of albums, an empty album, the lightbox; the designer with a new Photo Gallery widget, its Photo Gallery Settings and Folder picker at 1,440 and 390 px. The designer chrome is dark only; the canvas was checked light and dark. No sideways scroll.

## What read clean?
- Top folder and the Recycle Bin, `?folder_id=` walk, back link, access per album, Where used chain, folder choices, flags and row flags, token escaping.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/designer/photo-gallery-widget.md, docs/memory/designer/photo-gallery-classic-page.md
