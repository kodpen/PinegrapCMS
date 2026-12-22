---
name: site-photos
description: Pictures, buttons and free photos of a "Describe it" run (SC6a, #17166): what a drawn box asks, the carousel intro, alternating tones, Openverse photos kept in the "Photos" folder
module: site_photos
---

## What was wrong?
- #17166: pages made with "Describe it" were mostly centred text bands on white, no picture in the intro, no buttons, every picture the same sample photo. The model could answer only a box's place, heading and kind.

## What may a drawn box ask now?
- The describe prompt (`pg_sketch_ai_messages()`) lets each box say `picture` (true/false), `photo` (two to four English words to search a free photo by), `buttons` (0 to 2) and, for an intro, `slides: 3`. `pg_sketch_ai_box_asks()` keeps them: photo only with a picture, slides only for an intro with a picture.
- Prompt rules: the home intro has a picture and one or two buttons and may be a carousel of three; no more than two text bands in a row; a page about the business has a picture or a gallery; a page ends with a call to action or a form.
- The editor keeps them on the sketch box only when asked (`_sdSketchAsks()`, also in `_sdSketchClean()`; `_saBoxes()`). sketchbuild reads `picture` as the drawn cross; the reader's section carries `asks`, `slides` and `photo`.

## What does the builder do with them?
- `PGSketchBuilder`: an intro with a picture and three slides is the palette's `carousel`, each slide on a background picture, its words on a light panel (`bg-body rounded-3 p-4 shadow-sm`), slide 1's title the h1 (`photoSlides()`).
- A text, picture, features or cards band that asked for buttons and has none gets a row of them (label `words.button`, "Learn More"); an intro or a call to action that asked for one keeps one.
- Every sample picture gets its own picsum seed (section id and place, `seedPictures()`), so two pictures never repeat.
- Every second band of a run of built bands takes `bg-body-tertiary` (`tone()`); a widget, a kept section, a band on a picture or with its own background ends the run.
- A band with a picture and photo words gets `props._sketchPhoto` (the words) on its root for the run.

## Where do the free photos come from?
- After a page is built and before its texts, the run (`style_designer_siterun.js`, step `photos`, line "Finding free photos for …") lists the marked bands and their sample pictures (`photoSpots()`: images and `url()` backgrounds, at most 4 bands and 3 pictures a band) and posts `designer/site_photos` (designers only; see the wiring below).
- `pg_site_photos_request()` (`includes/fn/site_photos.php`) searches Openverse (`ws_canvas_photo_search()`, CC0 and public domain only, no credit needed), skips ids the run used on earlier pages, and keeps each photo as a site file (`ws_canvas_photo_keep()`) in the public folder "Photos" under the top folder (`pg_design_ai_attach_top_folder()`). At most 6 a page; 12 requests a minute a person.
- `photoFill()` puts the file addresses in (a band with fewer photos takes them in turn), the title as alt, and takes every mark away. No photo, or an error: the samples stay, the run goes on, and the last line says "… keeps sample pictures: no free photo was found for them."
- Stop during the photos stops as a build does; "Go on" takes the photos still on their way (`askOnce()`), fills the page and then writes its texts. It went straight to the texts before, so the page kept its samples and nothing said so.

## How is it wired?
- The action `designer/site_photos` (`includes/panel/designer.php`, `pg_site_photos_request()`, in the page cache's clean list) and the run host's `photos` (`_pgApiPost('site_photos', ask)` in `_sdSiteRunHost()`), since #17347 (#17329 left them while the files were held).
- Each photo comes with its kept file's `width` and `height`; `photoFill()` writes them on an image that has no size of its own, so the page does not jump while it loads (the Publish check's `img_no_size`).

## What about the home page's banner?
- Drawn on the Artifact Canvas when Pinegrap AI may draw: `designer/site-banner.md`.

## Tests?
- `sketch_ai_test.php`, `sketch_builder_test.php`, `site_run_test.php`, `site_photos_test.php`; Openverse is not asked.
