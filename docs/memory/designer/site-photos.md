---
name: site-photos
description: Pictures, buttons and free photos of a "Describe it" run (SC6a, #17166): what a drawn box asks, the carousel intro, alternating tones, Openverse photos kept in the "Photos" folder
module: site_photos
---

## What was wrong?
- #17166: the pages were mostly centred text bands on white, no picture in the intro, no buttons, every picture the same sample. The model could answer only a box's place, heading and kind.

## What may a drawn box ask now?
- The describe prompt (`pg_sketch_ai_messages()`) lets each box say `picture` (true/false), `photo` (two to four English words to search a free photo by), `buttons` (0 to 2) and, for an intro, `slides: 3`. `pg_sketch_ai_box_asks()` keeps them: photo only with a picture, slides only for an intro with a picture.
- Prompt rules: the home intro has a picture and one or two buttons and may be a carousel; at most two text bands in a row; a page ends with a call to action or a form.
- The editor keeps them on the sketch box only when asked (`_sdSketchAsks()`, `_saBoxes()`). sketchbuild reads `picture` as the drawn cross; the reader's section carries `asks`, `slides` and `photo`.

## What does the builder do with them?
- `PGSketchBuilder`: an intro with a picture and three slides is the palette's `carousel`, each slide on a background picture, its words on a light panel (`bg-body rounded-3 p-4 shadow-sm`), slide 1's title the h1 (`photoSlides()`).
- A text, picture, features or cards band that asked for buttons and has none gets a row of them (label `words.button`, "Learn More"); an intro or a call to action that asked for one keeps one.
- Every sample picture gets its own picsum seed (section id and place, `seedPictures()`), so two pictures never repeat.
- Every second band of a run of built bands takes `bg-body-tertiary` (`tone()`).
- A band with a picture and photo words gets `props._sketchPhoto` (the words) on its root for the run.

## Where do the free photos come from?
- After a page is built and before its texts, the run (`style_designer_siterun.js`, step `photos`, line "Finding free photos for …") lists the marked bands with all their sample pictures (`photoSpots()`: images, `url()` backgrounds) and posts `designer/site_photos` (designers only). How many it asks: `site-photos-limits.md`.
- `pg_site_photos_request()` searches Openverse (`ws_canvas_photo_search()`, CC0 and public domain only, no credit needed), skips ids the run used on earlier pages, and keeps each photo as a site file (`ws_canvas_photo_keep()`) in the public folder "Photos" under the top folder (`pg_design_ai_attach_top_folder()`). At most 6 a page, shared so that every band that asked keeps one (the last bands give up theirs first); 12 requests a minute a person.
- A photo lost on the way (download, bytes) gives its place to the next one found, `PG_SITE_PHOTOS_SPARE` (4) times a request (`pg_site_photos_gather()`). It is kept at 2,560 px at most, whatever the site's own upload limit (`pg_site_photos_fit()`).
- `photoFill()` puts the file addresses in (in turn when a band has fewer), the alt as answered, and takes every mark away. No photo, or an error: the samples stay, the run goes on, and the last line says "… keeps sample pictures: no free photo was found for them."
- Stop during the photos stops as a build does; "Go on" takes the photos still on their way (`askOnce()`), fills the page and then writes its texts.

## How is it wired?
- The action `designer/site_photos` (`includes/panel/designer.php`, in the page cache's clean list) and the run host's `photos` in `_sdSiteRunHost()`.
- `alt` is the photo's title, or the band's search words when the title is none or a camera's file name (`pg_site_photos_alt()`). Each photo comes with its kept file's `width` and `height`; `photoFill()` writes them on an image that has no size of its own (the Publish check's `img_no_size`).

## What about the home page's banner?
- Drawn on the Artifact Canvas when Pinegrap AI may draw: `designer/site-banner.md`.

## Tests?
- `site_photos_test.php`, `site_run_test.php`, `sketch_*_test.php`; Openverse is not asked.
