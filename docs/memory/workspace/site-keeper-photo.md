---
name: site-keeper-photo
description: "A free photo in a run of the Site keeper: what the run is told of it (number, size, licence), why it no longer makes the article wait for a person, its credit, the mail, when none is taken"
---

## Why may a run take a photo without a person?
- On a server without Imagick no cover can be drawn, and a search for a photo made the article wait: title, author and tags are a stranger's words (`site-keeper-after-web-reads.md`).
- Architect (2026-12-28): the article does not wait as long as no word of a stranger reaches a model, none drawn in the picture either.

## What is the run told?
- `find_photos` answers with a number, width, height and the licence out of a fixed list (`ws_keeper_photo_licences()`: CC0, Public domain, Pixabay); a photo under another licence is left out. Never title, author, description, tags or address.
- The number stands for the photo in the job's config (`photo_finds`, the last 200). The run gives it as `{"source": "openverse", "id": "1"}`; an id of the source itself is refused.
- Everyone else's search (chat, flow, designer) is as it was.

## Who sees the picture?
- No model: `view_image` of it is refused (`ws_keeper_photo_call_refused()`), the second check gets text alone, and the look after publishing asks only whether it opens.
- `place_photo` and a photo on a canvas are refused to the keeper: only a picture field takes one.
- Its file is named by the run's own search words, which are its alternative text too. The file's description holds the credit, so answers to the keeper leave out descriptions of files (`ws_keeper_photo_unnamed()`).

## Who writes the credit?
- Code, as plain text without a link, the author's name cleaned and cut at 80 letters (`ws_keeper_photo_credit()`); a name that holds an address or markup becomes an unknown author. People alone read it.

## When is none taken?
- The site's Content rules ask for drawn covers (`ws_keeper_photo_ruled_out()`: Turkish, English, German, French, Spanish): the article goes without a picture.
- The rules could not be read to their end (`site-keeper-before.md`, `ws_keeper_reading()`): none is taken, and the run is told so.
- The keeper is an outside agent, which reads the site by its own tools.

## What does a person see?
- The mail of the publication shows the photo and its credit under a line that nobody has looked at it, beside the take back; the report shows it too.

## Why did the first photo of a site wait all the same?
- The folder "Photos" is made with the first one, after the request had read the folder tree, so its file counted as closed to visitors. `pg_design_ai_attach_top_folder()` has the tree read anew.

## What was tried?
- Sandbox with a stand-in model and photo source, words planted in each field and drawn in the picture (confirmed 1, 2026-12-28): 7 whole runs, 28 calls to the model, 0 with a planted word or a picture.

Tests: `tests/site_keeper_photo_test.php`.

Related: docs/memory/workspace/site-keeper-after-web-reads.md
