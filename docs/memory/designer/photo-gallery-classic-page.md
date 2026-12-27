---
name: photo-gallery-classic-page
description: The classic photo gallery page (get_photo_gallery.php): which files are photos, how an album opens, the script list, the album frames, the lightbox's pictures, caption, count and fit to the window
---

## Which files does the classic page show as photos?
- Both layouts read `pg_gal_image_types()` files that are neither design files nor attachments (`attachment = 0`, #12921), as the widget's `pg_gal_photo_sql()`: a form or comment upload in a gallery folder drew as a broken picture.

## How big is a thumbnail?
- `get_thumbnail_dimensions()` of the size `pg_file_image_dimensions()` gives from the file row (cached `image_width`/`image_height`, else the local file or its copy, zeros when neither: then full size)).
- Both layouts pass through `pg_img_responsive_html()`, so the browser asks a small copy (`?w=480` for a 200 px thumbnail) and, in the system layout, only for photos near the window (`loading="lazy"`); before #19056 every thumbnail was the whole file, and a client's phone loaded the full shoot.
- Before #16716 `getimagesize()` read the file directory: a photo in the object store raised "Trying to access array offset on false" and drew at full size.

## What does an empty album show?
- System layout: the heading, "There are no albums or photos in this photo gallery." and, in an opened album, the Back link (missing before #16716). A custom layout gets `back_button_url` as always.

## Which alt and which albums?
- Classic album list: an album is listed when `check_view_access()` lets the visitor view its folder, the rule pages and files use; a membership album by membership or edit rights to that album (#7104).
- An opened membership album reads the signed-in account's own membership (`pg_gal_membership_refusal()`), not a lookup by the session's username (`platform/folder-access-readers-hunt.md`).
- System layout alt: `pg_gal_photo_alt()`, the description, else the name's stem with dashes/underscores as spaces; the link has the description as `title` (#4342, #4361). Custom layout template: `alt=""`.

## How does an album open?
- System layout: by a click on its first photo (`software_init_photo_gallery()` in `frontend.src.js`) and by its name, a link to `?folder_id=` (#12921): an album holding only albums below it had no way in.
- The script list names only albums drawn with a picture, then the photos; an empty album named there stopped the script ("reading 'parentNode'").
- The number under an album is `pg_gal_count_label()`: "1 Photo", the plural otherwise, "0 Photos" too.

## What does the lightbox show?
- `assets/lib/lightbox/jquery.lightbox-0.5.js`, loaded on `page_type = 'photo gallery'` pages only (the widget has none). Its button pictures come from `assets/lib/lightbox/images/` (they pointed at a missing `/lightbox/images/`, so the close button had no picture).
- The caption is the link's title, the photo's description, set as text: markup typed into a description never runs. "Image {var:1} of {var:2}" comes from the page's `translate` map in `get_page_content.php` (#12921).
- The photo is drawn at its own size, or scaled down to the window with its ratio kept (`___fit_image_to_window()`): the box, its padding, the caption bar and the top offset of a tenth of the window fit. Before #12935 a phone showed it at full size, wider than the screen, the close button out of view.

## How are the album frames drawn?
- System layout: two `.album_frame` boxes behind an album picture, placed by inline `position: absolute` in `get_photo_gallery.php`; only a system theme's stylesheet (`generate_system_theme_css.php`) placed them before, so under any other theme they stacked below the picture, the box three pictures tall (#12935). Their border and colour still come from a system theme only.
- `software_init_photo_gallery()` (`frontend.src.js` and the hand-patched `frontend.min.js`) sizes them to the picture on its load event, or at once when it has loaded (was a 250 ms timer).

Related: docs/memory/designer/photo-gallery-widget.md, [[content-translation-photo-gallery]]
