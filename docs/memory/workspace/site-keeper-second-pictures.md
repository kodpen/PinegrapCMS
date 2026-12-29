---
name: site-keeper-second-pictures
description: What the Site keeper's second check is given of a change's pictures (site_keeper_pictures.php), and which pictures wait for a person because their words cannot be read
---

## What is the rule?
- Architect (2026-12-29): what the site publishes without a person, the second check has been given word for word. Of a picture that is every text it shows, its words in each other language, its file name and its alternative text.
- `ws_keeper_picture_words()` is the check's own list. `pg_picture_tr_doc_words()` is a translation's and serves nothing else.
- An item too long for the check is held, never cut (`WS_KEEPER_SECOND_CHARS`).

## Which pictures does a change show?
- Those its fields name (m1, p1), and for a publication those the applied changes laid on that record or page before (`ws_keeper_pictures_laid()`): a publication names none itself.
- `ws_keeper_pictures_all()` puts them beside what the translation store holds for a stored record.

## Which picture waits for a person?
- One whose words the code cannot give as text (`ws_keeper_picture_unread()`), with the reason "A picture here may hold words the second check cannot read, so it waits for a person." (code `drawn`): no document of layers left, a picture, video or 3D drawing laid in it, a kind of layer the code does not know, an icon without a known name, drawn SVG art that is more than plain shapes.
- SVG art is read by an allow list (`ws_keeper_picture_art_plain()`): a new element waits until somebody names it.
- So a cover on a 3D drawing, a photo or a logo is a card. A cover of text, shapes and icons goes by itself.
- A photo with its licence and a source's own picture go as before: their own rules let them in (`site-keeper-photo.md`).

## A new kind of layer, or a new field a run can fill?
- A layer that shows words is added to `ws_keeper_picture_words()`; else it waits. A field that reaches a visitor is given to the check in the same PR.

## What was tried?
- Sandbox, PHP 8.3, stand-in provider, German and French (confirmed 1, 2026-12-29): ordinary covers went out with their article; refused words and a cover with a picture laid in it waited for a person. Not tried: a real model, drawn SVG art on a running site.

Tests: `tests/site_keeper_pictures_test.php`.
Related: docs/memory/workspace/site-keeper-second.md, docs/memory/workspace/workspace-flows-assist-picture-languages.md, docs/memory/workspace/job-post-with-cover.md
