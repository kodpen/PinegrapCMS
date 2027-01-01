---
name: legacy-move-own-changes
description: What the bulk move changes on a page whose type it does not convert: the div around page region content, bare text as a span, line breaks between menu items, the srcset rounding; pages, sizes, how measured
module: legacy_to_designer_run, designer_region_import
---

## How many pages change?
- Measured 2027-01-01, signed out, classic against moved with #24355 and no type converted. The same: English site 185 of 186 addresses at 1,440 px and 181 at 390 px; Turkish site 184 of 191 and 180. No page changed its status or address.

## What changes them?
- A `<div>` around a page region's content: the theme's rule for a last paragraph takes the space before the form. `coming-soon`, both sites, both widths: the form 24 px nearer to the text. The only one a visitor notices.
- Bare text beside an element becomes a `<span>`, and the Turkish site's theme has `i,span{vertical-align:middle}`: each such line grows by 0.7 to 1.5 px. Turkish site: home-5 and home-software (6 px taller, 17 and 18 on a phone), members-access (7 px on a phone), forum-my-forum, forum-most-active, and on a phone forum and forum-most-popular (1 px).
- In their price tables a space at the end of a `<strong>` goes: the text after it stands 3 px to the left.
- A picture's `srcset` file rounds to another height on a phone: home-1, home-product and home-agency on both sites, home-software on the English one. A shift of about 1 px or less, not counted as a change though the pixel rule reports it.
- Line breaks between the items of a moved menu: classic prints `</li><li>` with none. Columns set as `inline-block` stand 3.7 px apart, the third 7.3 px to the right (Turkish site, the open "Ana Sayfa" menu). With the breaks taken out in the browser the columns stand as in classic. A closed menu does not show in a page's shot.

## How was it told from chance?
- Shots taken before the page settles differ by chance: cards and sliders are laid out by script. 3.5 s of waiting and a running clock made two shots of classic the same on the pages shot twice.
- The pages looked at load the theme's own jQuery 1.11, beside the one from code.jquery.com; no pass with jQuery blocked was run. flexslider comes from cdnjs and was served from a local copy.
- The `<div>`, the `<span>` and the `srcset` were taken out in the browser on 14 page views: every text then stood at classic's height.
- home-giftshop on the Turkish site: its parallax picture differs between two shots of one copy.

Related: docs/memory/designer/legacy-types-causes.md, docs/memory/designer/legacy-types-measured.md, docs/memory/designer/legacy-moved-look.md
