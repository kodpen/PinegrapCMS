---
name: starter-keyboard-stops
description: Form list view drops a link whose fields came out blank; the starter design's sliders give the keyboard only the slides that show, and stand still while the focus is in them
module: form_list_links
---

## Why did the keyboard stop on nothing on the blog?
- Every row of a form list prints `<a href="^^form_item_view^^">^^photo^^</a>`, so a post without a picture left a link with no size and no name (#18301). A post whose video or audio is an iframe is the same: the rich text filter takes the iframe out and leaves `<p></p>`.

## What does the form list view do now?
- `get_form_list_view.php` marks the links of the item layout that hold only `^^field^^` variables before the values are written (`pg_form_list_mark_field_links()`), and takes out those that came out blank (`pg_form_list_drop_blank_links()`), both in `includes/fn/form_list_links.php`. It is the product's code, so running sites have it too.
- Kept as they are: a link with a class, style, id, name or `aria-label` of its own (it may show without a value), an anchor without `href`, and a value holding a picture, player, line, button or another link.
- A person's blank name (`<a href="#">^^submitter^^</a>`) goes the same way.
- The empty `<a href="#"> </a>` of two item view layouts was taken out of the starter's dump.

## Why did the keyboard go to slides nobody sees?
- FlexSlider leaves the waiting slides in the page at opacity 0 or beside the frame, their links still in the Tab order (#18302).

## What do the starter's sliders do now?
- `slider_keyboard()` in `english_default/files/scripts.js` is the `init` and `after` of every `.flexslider()` call: slides that do not show, and FlexSlider's copies (`.clone`), are `inert`. A row of logos keeps all that show.
- A slider that plays stands still while the focus is in it and goes on when the focus leaves; without that the focused slide would turn `inert` and the focus be lost. A click on a control ends the show, as before.
- A new slider call needs both options: `tests/starter_slider_keyboard_test.php` fails without them.

## Does a running site get the slider part?
- No. It keeps its own `scripts.js` and layouts, which the owner may have edited; there is no upgrade step.

Tests: `tests/form_list_empty_link_test.php`, `tests/starter_slider_keyboard_test.php`.

Related: docs/memory/platform/starter-focus-and-link-names.md, docs/memory/platform/starter-slider-height.md
