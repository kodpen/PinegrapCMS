---
name: install-baseline-steps-3
description: What IB6 of the plan install-baseline puts into a new site's "Sample pictures" folder: thirteen photos of the classic sample site and two Artifact Canvas posters, what is left out and why
---

## Which photos go into the folder?
Thirteen, copied at the installation from `data/backups/english_default/files/`, each a `files` row in the folder:
- Wide openers: `cover1.jpg` (a bridge in fog), `cover10.jpg` (a man above the clouds), `cover8.jpg` (a city at night, dark).
- Work: `cover12.jpg` (people working at a table), `cover11.jpg` (a hand writing beside a laptop), `cover19.jpg` (a laptop on a wooden table).
- Mood and ground: `cover4.jpg` (a bicycle by a yellow wall), `cover7.jpg` (headphones, black and white), `cover21.jpg` (a wooden wall, as a background).
- Food: `photo-gallery-album-3-photo-5.jpg` (cupcakes), `photo-gallery-album-3-photo-3.jpg` (coffee beans, upright).
- Places: `photo-gallery-album-2-photo-6.jpg` (wooden houses in a row), `photo-gallery-album-2-photo-1.jpg` (a pier at sunset, upright).

## How are they named?
- A file gets a name that says what it shows (`sample-bridge.jpg`, `sample-coffee-beans.jpg`); a file name is an address and is not translated.
- The folder's name "Sample pictures" and each file's description are written through `lang()` in the site's language.

## Which posters are Artifact Canvas documents?
Two, their text layers written through `lang()` in the site's language, so the user opens one and changes its words:
- "Opening", 1200 by 630, on the city at night: the heading "Grand opening", the line "Saturday at 10:00", the small line "Your address here".
- "Sale", 1080 by 1080, no photo, shapes in two colours: "Season sale", "Up to 30% off", "Shop now".
- Each is drawn by the server's own draw (`platform/image-server-draw.md`); on a server that cannot draw it the poster is left out and the photos still come.

## What binds the step?
- Only the new path gets the folder (a template or "later"). The classic sample site keeps its own files; a running site gets nothing.
- The package does not grow: the photos are read from the classic sample site's folder, which stays. A source file that is missing is skipped; an installation never fails for a sample picture.
- The folder is an ordinary one: nothing refers to its files, and the user may delete it.
- No new photo enters the package, so no new licence does.

## What is left out, and why?
- The twelve staff portraits: a real person's face is not handed out as a sample.
- The watch pictures, `cover27.jpg` and `cover33.jpg`: a brand's product, logo or shop.
- `cover25.jpg`: a word in the picture itself, which no language can change.
- The software screenshots and the classic shop's product pictures: they show the classic sample site, not something a new site would use.

## Who decided?
- Owner (2026-12-11, `workflow/decisions-made-product-203.md`): 10 to 15 useful sample pictures for quick use; a poster-like one as an Artifact Canvas document.
- Architect (2026-12-11): this list and its rules.
