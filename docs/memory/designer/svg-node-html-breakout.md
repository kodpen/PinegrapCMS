---
name: svg-node-html-breakout
description: The designer's svg content node drops base/meta/link and ends the drawing where an HTML tag would end it in the browser (#16239): a base href moved the page's scripts to another host
---

## What does the svg node's cleaner drop beside scripts and handlers?
- `<base>`, `<meta>` and `<link>`, wherever they stand (`_pg_svg_clean_tags()` in `includes/fn/designer.php`; the canvas twin `_sdSvgElement()` in `style_designer.src.js` removes them too).
- Why: inside `<title>`/`<desc>` the browser parses HTML, and after a tag like `<p>` the rest is the page's HTML. A `<base href="//other.host/">` there made every relative `<script src>` after it load from that host, on the site's origin (the built-in CSP is report-only). A `<meta http-equiv="refresh">` sent visitors away.

## Where does the drawing end?
- Outside `<title>`/`<desc>`, at the first tag that leaves foreign content in the browser: `p`, `div`, `span`, `img`, `table`, `b`, `i`, `br` and the rest of the HTML list, a `<font>` with `color`, `face` or `size`, or an end tag `</p>` / `</br>`. Nothing after it is written; each `<svg>` still open is closed.
- Before #16239 the PHP side wrote what followed as page HTML (a sign-in link, a form), while the canvas showed only the drawing, since a browser's parser closes the `<svg>` there.
- Inside `<title>`/`<desc>` HTML tags stay as they were.

Tests: `tests/designer_svg_markup_test.php` (`test_designer_svg_markup_keeps_html_out_of_the_page`).
