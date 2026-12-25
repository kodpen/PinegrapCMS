---
name: site-photos-refused
description: What the last line of a "Describe it" run says of pages that keep sample pictures: none found, photos cannot be searched right now (the answer's `stopped`), a band past the fourth (#17736)
module: site_photos
---

## What was wrong?
- #17736: with Openverse answering 429 the last line said "Home, Services keeps sample pictures: no free photo was found for them", though nothing had been searched. The person looked for other words, and each later page asked the refusing source again.
- The same sentence was said of a page whose only sample was in a fifth picture band, which is never searched for (`site-photos-limits.md`).

## What does the last line say?
- `samplesLine()` (`assets/js/style_designer_siterun.js`), one sentence a reason, each naming its pages; `photoWhy()` chooses a page's reasons:
  - `none`: "{pages} keeps sample pictures: no free photo was found for them."
  - `past`: "Some sample pictures stay on {pages}: free photos are searched for the first 4 picture sections of a page." May stand beside `none` for one page.
  - `stopped`: "Sample pictures stay on {pages}: free photos cannot be searched right now. Try again later." Also when the request itself failed (connection, too many requests). It does not name the photo source.

## How does the run know?
- `pg_site_photos_find()` answers `photos` and `stopped`: the error of the search that ended the searching, '' for none: `busy` (the Kodpen API is held back, or Openverse itself is busy while that address is away) or `down` (`platform/photo-route.md`). `pg_site_photos_request()` passes both on.
- `stopped` is a field of its own; any reason the script does not know reads as `stopped`, never as an error (`photoStopped()`). A new reason needs no change in the script.
- From then on the run asks for no more photos, also after Stop and "Go on"; the photos found before stay and the banner is still drawn. A page that got all its photos is not named.
- A request that failed (`status: error`) does not end the asking: the next page asks again.

## What when photos are found but none can be downloaded?
- Each photo whose download fails is read again through `/photos/use`. While that is held back (`busy`, `down`) and a band kept no photo, `stopped` carries that reason, so the line does not say "none was found". A kept photo, or a photo missing at its source, leaves it ''.

## Tests?
- `site_run_test.php` (`test_site_run_photo_search_stopped`, `test_site_run_photo_reasons`), `site_photos_test.php` (`test_site_photos_find_failed`, `test_site_photos_downloads_refused`), `photo_route_test.php` (`test_photo_route_reason_reaches_the_run`).

Related: docs/memory/designer/site-photos.md, docs/memory/designer/site-photos-search.md, docs/memory/designer/site-photos-limits.md
