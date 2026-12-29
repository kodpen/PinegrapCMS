---
name: site-keeper-second-pictures
description: What the Site keeper's second check is given of a change's pictures (site_keeper_pictures.php), and which pictures wait for a person because their words cannot be read
---

## What is the rule?
- Architect (2026-12-29): what the site publishes without a person, the second check has been given word for word. Of a picture that is every text it shows, its words in each other language, its file name and its alternative text.
- `ws_keeper_picture_words()` is the check's own list. `pg_picture_tr_doc_words()` is a translation's and serves nothing else.
- An item too long for the check is held, never cut (`WS_KEEPER_SECOND_CHARS`).

## Which pictures does a change show?
- Those its fields name: m1 and p1, and a file of the site put by its own number or name (`ws_keeper_pictures_named()`: `files`, `share_image`, `images`) or by the markup of a text (`ws_keeper_pictures_written()`); and for a publication those the applied changes laid on that record or page before (`ws_keeper_pictures_laid()`): a publication names none itself.

## Which picture waits for a person?
- One whose words the code cannot give as text (`ws_keeper_picture_unread()`), with the reason "A picture here may hold words the second check cannot read, so it waits for a person." (code `drawn`): no document of layers left, a video or 3D drawing laid in it, a picture the site does not stand behind (below), a kind of layer the code does not know, a free line (pen, path), a clipping mask, an icon without a known name, drawn SVG art that is more than plain shapes.
- SVG art is read by an allow list (`ws_keeper_picture_art_plain()`): a new element waits until somebody names it.
- So a cover `draw_picture` makes (text, rectangles, ellipses, lines, a picture under them) goes by itself, and so do Bootstrap and Tabler icons by their names. An illustration drawn as SVG is mostly paths and is a card.
- A file of the site put directly goes by the rule of one laid in a drawing (below); any other, an address elsewhere, a canvas and a film or frame in a text wait. The job's own by its number is read as m1. What a text showed before is not asked again. A form a field takes later waits until `ws_keeper_picture_form()` knows it.
- A photo with its licence and a source's own picture go as before: their own rules let them in (`site-keeper-photo.md`).

## Which picture laid in a drawing does not hold it?
- Architect (2026-12-29): one the site already stands behind, its logo or a photo of its pages. `ws_keeper_picture_stood()`: a file of the site every visitor may open, whose own time and every folder's above it is older than the run, that the run neither made nor fetched and that is no form's upload (`files.attachment`). What cannot be told waits.
- Its file name and description go to the check, but no description with a photo's credit: it names a stranger (`ws_keeper_picture_credited()`).
- A free photo of the same run is never laid in a drawing (`ws_keeper_photo_call_refused()`); one an earlier run put on the site is a file like any other.
- The keeper lays a file of the site in a drawing only where its duty may also read Files (`areas.files`); else `draw_picture` refuses it.

## A new kind of layer, or a new field?
- A layer that shows words is added to `ws_keeper_picture_words()`; else it waits. A field that reaches a visitor is given to the check in the same PR.

## What was tried?
- Sandbox, PHP 8.3, stand-in provider, German and French (confirmed 1, 2026-12-29): articles with a drawn cover went out, so did a source's own picture and an older file of the site as cover, in the drawing or in the text.
- Refused words, a picture of the same run laid in and a file saved after the run began waited.
- Not tried: a real model, drawn SVG art on a running site, a page's text.

Tests: `tests/site_keeper_pictures_test.php`.
Related: docs/memory/workspace/site-keeper-second.md, docs/memory/workspace/workspace-flows-assist-picture-languages.md, docs/memory/workspace/job-post-with-cover.md
