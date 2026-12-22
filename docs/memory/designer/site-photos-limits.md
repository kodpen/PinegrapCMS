---
name: site-photos-limits
description: How many free photos a "Describe it" run asks a band and a page, what a gallery of six and a fifth picture band get, and when the last line names a page that keeps sample pictures (#17735)
module: site_photos
---

## How many photos does a page ask for?
- `photoAsk()` (`assets/js/style_designer_siterun.js`): one a sample picture, at most 3 a band (`PHOTO_BAND`), none for a band past the page's fourth marked band (`PHOTO_BANDS`). With a banner drawn the intro band asks one less (`site-banner.md`).
- The server keeps the same limits and gives at most 6 a page (`PG_SITE_PHOTOS_PAGE`, `includes/fn/site_photos.php`), shared so that every band that asked keeps one.

## What does a gallery of six pictures get?
- Its three photos in turn, each shown twice: `photoSpots()` lists every sample picture of the band and `photoFill()` fills them all. A drawn banner takes its turn with the photos.

## When does the last line name a page?
- When a marked band with a sample picture got no photo, with a sentence of its own for each reason (`site-photos-refused.md`). A band past the fourth: "Some sample pictures stay on Rooms: free photos are searched for the first 4 picture sections of a page."

## What was wrong?
- #17735: the limits stood in `photoSpots()`, which cut a band's list to three pictures and a fifth band's to none. `photoFill()` fills and counts only that list, so a gallery's fourth to sixth picture and a fifth band stayed picsum samples and the last line did not say so.

Related: docs/memory/designer/site-photos.md, docs/memory/designer/site-banner.md
