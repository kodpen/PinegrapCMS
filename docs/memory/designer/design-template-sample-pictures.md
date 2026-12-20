---
name: design-template-sample-pictures
description: A design template never says in words what a sample picture shows: no caption or legend that names marks, people, places or products on a picture; a marked drawing is the template's own inline SVG
---

## What is the rule?
- A new site carries only the general sample pictures (a waterfall, a forest, a lake, a dashboard), so a sentence that says what a picture shows is untrue until the site's owner replaces the picture.
- No text of a template names what stands on a picture: no "the numbers on the photo", "the letters on the drawing", "pictured above", no caption that names a person, a place, a product or a dish, no legend whose letters or numbers are meant to be found on the picture.
- A picture's `alt` text and a caption may say what the picture is for ("The fitting studio"), never what is seen on it in detail.
- Architect (2026-12-20), on the owner's "Açılsın, önce iki koruma daha" (`workflow/decisions-made-product-265.md`). Found on Bike Shop: [[design-template-bikeshop-trial]], #17103.

## What does a page do when its text needs a marked picture?
- It draws the picture itself: an inline SVG in the page's tree, in the palette's colours (`currentColor`, the theme's variables, no fixed colour), carrying every mark the text names, and no more marks than the text explains.
- Where a drawing is not worth it, the marks leave the text: the list keeps its numbers as a list, and no sentence sends the reader to the picture.
- A table's lettered columns and a legend agree: every letter the table carries is explained, or is not carried.

## Who keeps it?
- The brief names each such drawing under its page ([[design-template-brief]]), so the worker does not reach for a sample picture.
- No test reads a sentence's meaning: the architect's look after the template lands checks it (`workflow/architect-looks-at-landed-screen.md`), and a find is a `bug` issue.
- The shipped templates were not read for it; a step of the second round that changes a page fixes what it meets there (`workflow/screen-step-fixes-what-it-meets.md`).

Related: docs/memory/designer/design-template-brief.md, docs/memory/designer/design-template-own-look.md
