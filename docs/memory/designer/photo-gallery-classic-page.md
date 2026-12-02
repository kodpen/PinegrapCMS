---
name: photo-gallery-classic-page
description: The classic photo gallery page (get_photo_gallery.php): which files are photos, how an album opens, the script list, the lightbox's pictures, caption and count
---

## Which files does the classic page show as photos?
- Both layouts read `pg_gal_image_types()` files that are neither design files nor attachments (`attachment = 0`, #12921), as the widget's `pg_gal_photo_sql()`: a form or comment upload in a gallery folder drew as a broken picture.

## Which alt and which albums?
- Classic album list: a membership album is listed by edit rights to that album, as opening it checks (#7104; it asked the folder shown, hiding it from its editors).
- System layout alt: `pg_gal_photo_alt()`, the description, else the name's stem with dashes/underscores as spaces; the link has the description as `title` (#4342, #4361). Custom layout template: `alt=""`.

## How does an album open?
- System layout: by a click on its first photo (`software_init_photo_gallery()` in `frontend.src.js`) and by its name, a link to `?folder_id=` (#12921): an album holding only albums below it had no way in.
- The script list names only albums drawn with a picture, then the photos; an empty album named there stopped the script ("reading 'parentNode'").
- The number under an album is `pg_gal_count_label()`: "1 Photo", the plural otherwise, "0 Photos" too.

## What does the lightbox show?
- `assets/lib/lightbox/jquery.lightbox-0.5.js`, loaded on `page_type = 'photo gallery'` pages only (the widget has none). Its button pictures come from `assets/lib/lightbox/images/` (they pointed at a missing `/lightbox/images/`, so the close button had no picture).
- The caption is the link's title, the photo's description, set as text: markup typed into a description never runs. "Image {var:1} of {var:2}" comes from the page's `translate` map in `get_page_content.php` (#12921).
- Left open (issue of #12921): on a phone the photo is shown at its full size, wider than the screen, with the close button below it.

Related: docs/memory/designer/photo-gallery-widget.md, docs/memory/workflow/bug-hunt-areas-photo-gallery.md
