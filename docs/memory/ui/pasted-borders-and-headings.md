---
name: pasted-borders-and-headings
description: Text pasted from Word or Google Docs on a dark page: a black table border loses only its colour, a heading loses the program's own blue or grey; why currentcolor is never written; which colours stay
module: editor
---

## Why do a pasted table's lines and a pasted heading show on a dark page?
- Word writes `border:1px solid black` on each cell and `#2f5496` on a heading, Google Docs `#000000` and `#666666`: hard to see on a dark page (#18737). `window.pgCkeditorPasteRules()` (`assets/js/pg_ckeditor_source.js`) takes both colours out of a paste.
- A near-black border keeps its width and its line: `border:1px solid black` is stored as `border:1px solid`. A border without a colour is drawn in the text's colour, on a page and in a mail program alike.
- A heading (`h1` to `h6`, and text inside it) loses the colour Word or Google Docs gives its heading styles by default, and takes the site's heading colour. The list is `programHeading` in the same file.

## Why is currentcolor not written?
- The same editor writes campaign e-mails, and not every mail program reads the word `currentcolor`. Leaving the colour out means the same thing and is read everywhere.

## Which colours stay?
- A border in any other colour, and the same blue outside a heading: in a paragraph the writer picked it.
- Every colour on a background that is kept: a black line on a light cell stands on that cell, not on the page.
- Text already stored before this rule, and HTML written in Source: only a paste is cleaned.

Related: docs/memory/ui/pasted-text-hunt.md, docs/memory/ui/rich-text-overview.md
