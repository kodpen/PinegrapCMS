---
name: picture-text-translation-page-video
description: Picture text translation's page pass for videos (#PRNUM): a video's src and poster, a source's MP4/WebM src and og:video swapped to the language's copy; which kind each place takes
module: picture_translation
---

## Which video places does the page pass swap?
- Since #PRNUM: a `video`'s `src`, a `source`'s `src` ending in `mp4` or `webm`, and the `content` of `<meta property="og:video">` (also `:url`, `:secure_url`) point at the language's copy where its row is drawn. A `video`'s `poster` is swapped as a picture.
- The same address rule, `?v=<drawn_at>` stamp and folder join (`p.folder = f.folder`) as a picture's (`picture-text-translation-page.md`); `get_file.php` already answers ranges for any file.

## Which kind does each place take?
- `pg_picture_tr_extensions($kind)`: `picture` (jpg, jpeg, jpe, png, webp, gif, avif), `video` (mp4, webm) or `any` (both). `pg_picture_tr_url_name()` and `pg_picture_tr_url_swap()` take the kind, `picture` by default; `pg_picture_tr_page_walk()` hands it to its visitor.
- Picture only: an `img`'s `src` and `srcset`, a `source`'s `srcset`, a `poster`, `og:image`, an `a`'s or `link`'s `href`, `url()` in a `style` attribute. Video only: a `video`'s `src`, `og:video`. Both: a `source`'s `src` (inside a `picture` or a `video`).
- Left alone as before: `<script>`, `<style>` blocks, `data-src`, `data-poster` and other attributes, `og:video:type`, other hosts.

## What does a page with a video cost?
- Nothing more: videos and posters are named in the page's one `SELECT` (`pg_picture_tr_page_sql()`), a first visit's waiting rows go in its one `INSERT IGNORE`; a page with no file of the site asks nothing.
- A page save in the visual editor (`pg_picture_tr_page_saved()`, `picture-text-auto-rows.md`) reads the same places through `pg_picture_tr_page_names()`, so a video and a poster the page's code shows start to wait at the save.
- A video gets a waiting row only once it has words in the translation (`translation_uses`), which the store's steps of the animation plan write; until a copy is drawn the source is shown.

## Where is it tested?
- `tests/picture_translation_page_test.php`: the kinds, each video place swapped, the places that take no video or no picture untouched, the stamp, the names, one read and one insert with a waiting video, a page save's rows for a video and a poster.
