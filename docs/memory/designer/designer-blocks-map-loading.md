---
name: designer-blocks-map-loading
description: Map of places: when pg_map.js draws the map after Leaflet's script and stylesheet, broken marker pictures and /marker-icon.png 404 (#17756), a stylesheet that fails, two maps on one page
module: place_tiles
---

## When is the map drawn? (#17797)
- When Leaflet's script has run and its stylesheet has loaded or failed (`libraryLoader()` in `assets/js/pg_map.js`). Until then the still picture stays.
- Drawn on the script alone, Leaflet read the path of its marker pictures from a stylesheet not there yet, once, and kept the wrong answer: broken markers and 404 for `/marker-icon.png` and `/marker-shadow.png` at the site's root (#17756). It happened now and then without any delay, on a phone's width too.
- The two tags are added once, however many maps the page has; a Leaflet the page brought itself is used as it is.

## Where do the marker pictures come from?
- `L.Icon.Default.imagePath` is set to `images/` beside the stylesheet's address (`pictureFolder()`), so nothing is read from the stylesheet.

## What if the stylesheet fails?
- The map is drawn with `LAYOUT_RULES` in `pg_map.js`: the few rules that keep the layers in the map's box, the buttons and the credit in the corners and the popup readable. Without them the tiles covered the search box and the cards.
- They follow the class names of the vendored `leaflet.css`: an update of Leaflet opens a map with the stylesheet refused.

## How is it looked at?
- In the browser with `leaflet.css` delayed 1.5 s, then refused; the sandbox reaches no tile server, so the tiles are answered by the script that looks.

Tests: `tests/leaflet_library_test.php` (under Node: the wait for both, one library, the failed stylesheet).

Related: docs/memory/designer/designer-blocks-map.md, docs/memory/platform/place-list-near.md
