---
name: site-photos-search
description: How a free photo search on Openverse is shortened when its words find too few (a "Describe it" run's bands, the assistants' find_photos), the limit of searches, and Openverse's keyless daily limit
module: site_photos
---

## What was wrong?
- Openverse finds only photos that match every word, under the licences asked (`cc0,pdm`). Measured 2026-12-22: "scada control room" 0, "electrical control panel assembly" 0, "industrial robot production line" 0, "factory automation engineer" 1; "control room" 240, "industrial robot" 154, "factory" 240.
- The describe prompt asked for two to four words, each band was searched once, and a band that found nothing kept its sample picture.

## Which searches does a phrase take?
- `ws_canvas_photo_queries()` (`includes/workspace/canvas_photos.php`), in order: the phrase, its last two words (what an English phrase names), its first two, its last word. Joining words ("of", "the") are left out of the shorter ones; each is asked once, four at most.
- Two words or more before "at", "in", "on", "with" and the like stand for the phrase: "olive grove at sunset" is asked next as "olive grove"; "grove sunset" found beaches.
- A phrase with search signs (quotes, a minus before a word) is searched only as it is.
- The describe prompt asks for a common two-word phrase, so most bands take one search and two at most.

## Do the photos it finds fit?
- Often not (looked at 2026-12-22, first six of nine searches): "olive grove" and "control panel" mostly fitted; "control room" gave cartoons, "industrial robot" no robot, "panel assembly" a known politician. 375 of 395 results came from Flickr. Openverse's `source` parameter names archives, stock photo ones among them; it is not sent.

## When does a run stop searching?
- `pg_site_photos_find()`: a band is searched until it has as many unused photos as it asks for. Words already searched for an earlier band of the page are not searched again; their next unused photos are taken.
- A search that fails (`busy`, `down`) starts no other, neither a shorter one nor the next band's. Photos found before it are kept.
- The licences, the ids skipped, six photos a page and 12 requests a minute are as in `site-photos.md`.

## What do the assistants get?
- `ws_canvas_ai_photo_search()` serves the Studio's and the canvas's `find_photos` and Claude's canvas-photos route. The first page of an Openverse phrase that finds nothing takes the same shorter searches and stops at the first that finds a photo (`ws_canvas_ai_photo_first()`).
- The answer's `q` is the words that found the photos; the next page is asked with it. A next page and Unsplash are searched as asked. The tools' texts ask for one or two common words.
- `GET /workspace/canvas/photos` and the Artifact Canvas's Photos mode search a person's or an application's own words as they are.

## How many searches does Openverse allow?
- Without a key, 10 searches a day for one IP address in its published settings (`THROTTLE_ANON_SEARCH`, since 2026-12-17); past it a 429 (`busy`) until a day has passed. Seen on 2026-12-22: a wait of 85,000 seconds.
- All of a site's searches from the server share that number, so a run of several pages can use it up; the bands after that keep their samples. This is why the shorter searches are few and stop at an error.
- Photos kept by id and their downloads are not searches.

## Tests?
- `site_photos_test.php`, `assistant_canvas_photos_test.php`, `sketch_ai_test.php`; a stand-in answers, Openverse is not asked.

Related: docs/memory/designer/site-photos.md, docs/memory/designer/assistant-page-photo.md, docs/memory/workspace/assistant-canvas-photos.md
