---
name: install-sample-pictures-list
description: Which 13 photos of english_default and which two Artifact Canvas posters go into a new site's "Sample pictures" folder, what is left out (portraits, watches, a picture with a word) and why
module: install_samples
---

## Which photos go into the folder?
Thirteen, copied at the installation from `data/backups/english_default/files/` (`pg_install_samples_photos()`):
- Wide openers: `cover1.jpg` (a bridge in fog), `cover10.jpg` (a man above the clouds), `cover8.jpg` (a city at night, dark).
- Work: `cover12.jpg` (people at a table), `cover11.jpg` (a hand writing beside a laptop), `cover19.jpg` (a laptop on a wooden table).
- Mood and ground: `cover4.jpg` (a bicycle by a yellow wall), `cover7.jpg` (headphones, black and white), `cover21.jpg` (a wooden wall, as a background).
- Food: `photo-gallery-album-3-photo-5.jpg` (cupcakes), `photo-gallery-album-3-photo-3.jpg` (coffee beans, upright).
- Places: `photo-gallery-album-2-photo-6.jpg` (wooden houses in a row), `photo-gallery-album-2-photo-1.jpg` (a pier at sunset, upright).

## Which posters are Artifact Canvas documents?
- "Opening", 1200 by 630, on the city at night: "Grand opening", "Saturday at 10:00", "Your address here".
- "Sale", 1080 by 1080, shapes in two colours: "Season sale", "Up to 30% off", "Shop now".
- Their texts are written through `lang()` in the site's language, so the user opens one and changes its words. How they are drawn: `install-sample-pictures.md`.

## What is left out, and why?
- The twelve staff portraits: a real person's face is not handed out as a sample.
- The watch pictures `cover27.jpg` and `cover33.jpg`: a brand's product, logo or shop.
- `cover25.jpg`: a word in the picture itself, which no language can change.
- The software screenshots and the classic shop's product pictures: they show the classic sample site, not something a new site would use.

## What binds the list?
- Owner (2026-12-11, `workflow/decisions-made-product-203.md`): 10 to 15 useful sample pictures for quick use; a poster-like one as an Artifact Canvas document.
- Architect (2026-12-11): this list and its rules. No new photo enters the package, so no new licence does; the photos are read from the classic sample site's folder, which stays.

Related: docs/memory/platform/install-sample-pictures.md
