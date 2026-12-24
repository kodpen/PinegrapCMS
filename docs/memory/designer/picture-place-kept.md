---
name: picture-place-kept
description: How a site picture without a width and height keeps its place before its file arrives (#17983): the pass on the finished page, its two rules and script, why no attributes, how it is measured
module: image
---

## Why did the text jump as pictures arrived?
- An `<img>` without a width and height is 0 px tall until its file comes. Layout shift at 390 px, pictures 1.5 s late: a product page 0.227, the blog 0.050.
- `pg_img_responsive_html()` cannot keep the place for all of them: it runs on system widgets, shared components and a designed page's body at publish. A classic page (content regions, blog lists, product and shop layouts) never passes it.

## What keeps the place?
- `pg_img_place_html()` (`includes/fn/image.php`) goes over a finished page. Every `<img>` of a site file gets `--pg-ratio:W/H;--pg-size:Wpx Hpx` at the start of its `style`; the head gets `pg_img_place_head()`, one `<style>` and one `<script>`, only when a picture needs them.
- The rules sit in the cascade layer `pg-place`, first in the head and in `:where()`: any rule of the site outranks them.
- `aspect-ratio: auto var(--pg-ratio)` serves a picture whose width the CSS gives. `contain: size` with `contain-intrinsic-size: var(--pg-size)` serves one of automatic width (`max-width: 100%`), for which the ratio alone keeps nothing.
- The script takes both properties out at the picture's own `load` or `error`, so a swapped picture (the variant chooser) finds no old ratio, and the finished layout is the one without the pass. Without the script only the ratio rule works, and `auto` gives way to the file's own ratio.
- After the window's load only `loading="lazy"` pictures keep the size rule: a slider's copy loaded outside the document fires no event the script hears.

## Why not width and height attributes, or an inline aspect-ratio?
- The attributes stay after the load: where a site's CSS sets a width without `height: auto`, the picture is stretched. An inline `aspect-ratio` beats the one a site's stylesheet gives a cropped picture.

## Which pictures stay as written?
- A tag with a width or height, an `aspect-ratio` or `contain` of its own or an unquoted style; an SVG; a file of unknown size; a `^^token^^`; an address elsewhere; a hand-written `<picture>`; `sizes="auto"`; a srcset of another file. A `sizes` list `pg_img_sizes()` does not write gets the ratio only.
- Those are the ones the Publish check still lists without a width and height (`pg_img_place_kept()`, `designer-publish-weight.md`), and the ones the SEO structure rule `img_no_dimensions` counts (#19043). A fragment that rule reads before the pass (a product's text, a page's layer, an unsaved draft) carries no mark: `pg_seo_image_place_kept()` asks `pg_img_place_style()` there.
- E-mails and the page editor (`mode` `edit`) must not get it; `pg_img_strip_responsive()` also removes the two properties.

## What does it cost?
- One query a page (`pg_img_prefetch()`), about 1 ms for 15 pictures. A row without a stored size is read from the file and not written back.

## How is a change to it checked?
- The same page with and without the additions, at 390 and 1,440 px: the box of every element and every pixel after the load, beside a second run without them as the control. Wait until boxes and opacity stand still for 1.5 s: the sample site's masonry lays out late and otherwise differs from itself. The spam question's numbers are random.
- The home page's shift at the top (0.18) is the slider, hidden by its stylesheet until its script runs, not a picture. Its pictures further down moved the text by 0.21 and 0.12, and by 0 with the pass.
- Tests: `tests/image_place_kept_test.php`.

Related: docs/memory/designer/responsive-images.md, docs/memory/designer/image-size-props.md
