---
name: import-page-picture-fits
description: Content import: a wide picture of an imported page fits a phone's screen by the page editor's class img-fluid (write_page.php); small pictures, heights, floats, and what is still too wide
module: importers
---

## Why did an imported page scroll sideways on a phone over a picture?
- The HTML importer makes a picture an image element without a class, and a picture inside a paragraph or heading stays markup in its text. Neither had a limit, so a picture of 1,200 px made a page 1,212 px wide at 390 px (#24368).

## What does the import do now?
- Architect (2027-01-01): the page writer gives a picture the page editor's own responsive class.
- `pg_import_page_pictures_fit()` (`includes/import/write_page.php`) walks the body's tree before the design's header and footer go round it: an image element (alone, in a link, figure, gallery, list, table cell) and an `<img>` in a paragraph's or heading's text get `img-fluid`.
- The class stands in the element's own classes (`cssClass`), as the editor's `_sdPictureFit()` writes it, and a person can take it off there. The prop `fluid` prints the same but has no control in an image's options.
- A design without Bootstrap has no rule for the class: a wide picture still runs over there (read, not tried).
- "HTML import" in the designer and pages imported before are not changed. Records (posts) are texts of a field: [[rich-text-fits-its-place]].

## Which pictures stay as written?
- One whose written width is 320 px or less: it fits any phone, and in a table cell the class lets a long text shrink it.

## What happens to a picture's height?
- The class sets `height:auto`, which beats the attribute but not a style. `pg_import_picture_fit()` settles the rest, reading the sizes as `_pg_rich_text_fit_image()` does.
- A width and a height where one is a style: `height:auto` and `aspect-ratio` keep the shape the writer gave. A height alone stays, as a style with `object-fit:contain`: blank bands on a phone, not a squashed picture.
- A `max-width` in pixels becomes `min(100%, …)`, as a style outranks the class. A float and a width in per cent stay.

## What in an imported page is still wider than a phone?
- Measured at 390 px (2027-01-01) (confirmed 1, 2027-01-01): an iframe 1,200 px wide (page 1,212), a table of 12 columns (856), an address written out (759), a figure with a width in pixels of its own (1,222; `[caption]` leaves none, as the reader drops the shortcode).

Tests: `tests/import_page_picture_fits_test.php`.

Related: docs/memory/platform/import-media.md, docs/memory/platform/import-page-heading.md, docs/memory/designer/rich-text-fits-its-place.md
