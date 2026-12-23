---
name: video-gallery-site-hunt
description: Bug hunt of a site full of videos and galleries (2026-12-23, #18889): phone films, players, sliders, picture viewer, cookie answer; pg_carousel_calm.js; fixed, read clean, left
module: designer_fx, video_frame
---

## What did the hunt follow?
- A studio's videos and photos from Files to the page (video item, background video, gallery, slider, product media); then the visitor on a phone, with autoplay refused, with reduced motion, before and after the cookie answer, by keyboard. On a sandbox at 1,440 and 390 px.

## What was fixed?
- A film uploaded as an iPhone saves it (HEVC in a `.MOV`) got no codec warning (`video-frame-upload-warning.md`).
- A slider that plays by itself (Carousel Options > Autoplay, an ad region, the product carousel) went on under reduced motion and turned away the slide the keyboard was in.
- A hero video's pause button said the opposite once the browser paused the video (`designer/designer-video-autoplay.md`).
- The full screen picture viewer spoke English on every site and named each picture "Image #0"; the product carousel without it had nameless pictures and thumbnails for a mouse only (`designer/widget-accessible-names.md`).
- The starter design's video gallery loaded every player at once, none with a name (`starter-blog-players.md`). New sites only.
- Tests: `tests/video_gallery_site_test.php`, `video_frame_test.php`, `starter_blog_players_test.php`.

## How does pg_carousel_calm.js work?
- `pg_carousel_calm_inject()` (`includes/fn/designer_fx.php`) adds it to a page whose HTML holds `data-bs-ride` `carousel` or `true`, classic pages too, never an e-mail.
- Deferred, it runs before Bootstrap's load event: under reduced motion it removes the attribute, so no timer starts; turned on later, the instance is replaced by one that only follows the visitor.
- A turn by the timer (no key, click or touch in the last 100 ms) is stopped while `:focus-visible` is inside the carousel.

## What read clean?
- Range answers, change stamps on `src`, `poster` and the frame's address, a caption file (`<track>`) in Chrome, a refused autoplay, the page without script, the Video panel in the designer, the Referrer-Policy an embedded player needs.

## What is left?
- An embedded YouTube or Vimeo player loads before the cookie answer and after "Reject all": issue #18901, needs a decision.
- A slider that plays has no pause button of its own.
- An Ogg Theora film (`.ogv`) gets no codec warning; Chrome and Firefox no longer play it.
