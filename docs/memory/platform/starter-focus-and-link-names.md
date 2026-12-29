---
name: starter-focus-and-link-names
description: Starter design and the keyboard — the :focus-visible ring of its themes, the aria-label of its icon-only links and boxes; what a running site gets
---

## What marks the control the keyboard is on?
- Each `english_default/files/theme-*.css` carries one block, the same in all four, right after the rules that set `outline: none`. It draws a dark line (`#222`) between two white ones: one colour alone was lost on the design's dark parts or beside a button of that colour.
- It uses `:focus-visible`, so a mouse click shows no ring, and `!important`, as later rules of the file take the outline away again.
- Text fields keep the glow they had.
- Symptom before: Tab moved through links, buttons, lists and the sign-in page's "Remember" box and nothing on the page changed (#18254).

## Which controls needed more than the plain ring?
- A drawn check box ("Remember", `.checkbox-option`, `.radio-option`): the input has no size, so the drawn box takes the ring.
- A list: `.select-option` cuts off what stands outside it, so the ring lies inside the list.
- A link around a picture, tile, heading or quotation: the link's own box is one text line high and the tile or slider cuts it, so an `:after` lies on top with the ring inside its edges. The link's `display` and `position` are set through `:where()`, so a button keeps its own.
- Links that are faded or show under the mouse only (`.hover-state`) are shown while they have the focus.

## Who ticks a drawn check box?
- The browser. The script (`label.check-box input`, on `change`) only gives the label its `active` class. Before (#23281) a click handler on the label ticked the box itself and took back what the Space key or a screen reader had just done, so the terms of an order could not be agreed to without a mouse. Test: `tests/starter_scripts_test.php`.

## How do the icon links get their name?
- `aria-label` on the `<a>` in the dump's `cregion` and `style` rows: "Search", "My conversations", and the service's name ("Facebook", "YouTube"). The header search box and the footer's mailing list box (`layouts/472.php`) repeat their placeholder as `aria-label`.
- Plain English, no `lang()`: this sample site is English for every install language (`install-baseline-path.md`). A site made from the baseline has none of these pages.
- The blog cards' Twitter and Facebook links are named the same way; they lead to `#` like the header's and footer's, for the owner to fill. A picture that is all a link holds has an `alt` text (blog photo post, eBook and ticket offers, album pictures; #18578).
- A new icon-only or picture-only link in a region, a list layout or a post needs one too: `tests/starter_focus_names_test.php` fails without it.

## Does a running site get them?
- No. It keeps its own copies of the theme files, regions and layouts, which the owner may have edited; there is no upgrade step.
- The 2026.11.0 step that replaces the Twitter footer writes it without the names, so `tests/starter_twitter_test.php` compares that footer with the dump's names left out.

Related: docs/memory/platform/starter-site-defaults.md, docs/memory/platform/install-baseline-path.md
