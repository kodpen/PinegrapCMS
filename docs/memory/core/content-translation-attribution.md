---
name: content-translation-attribution
description: The line "Powered by Google Translate" at the end of a translated page's content: when it is drawn, where it stands, the switch of Settings › Languages, off once on updated sites
module: translate
---

## When does a page draw the line?
- While the switch "Show the "powered by Google Translate" attribution on pages with unreviewed Google output" of Settings › Languages › Translation Engines is on (`config.translation_attribution`, `TRANSLATION_ATTRIBUTION`) and the page holds Google output nobody has reviewed. A reviewed page, another engine's page and the source language draw none.
- "Unreviewed Google output" has one reader, `pg_tr_render_google_drawn()` (`includes/translate/render.php`): it writes the `-x-mtfrom-` mark of `<html lang>` and decides the line. Never write a second rule beside it.
- It is asked in `pg_tr_render_finalize()` after `pg_tr_render_db_texts()`. Asked before it, a page whose only Google text comes from the database (an article, a product) had neither mark nor line.
- The switch hides the line only; the mark stays.

## Where does it stand, and what is it?
- `includes/translate/attribution.php`, read only when a line is drawn. Behind the last `</main>`, else before the footer, else at the end of the body, found by `pg_course_blocks_place()`. A feed has no `<html>` and gets none.
- One `<p>` with inline styles (the site's stylesheet does not know it), the page's own font and colour, so it reads on light and dark. It is in the HTML from the start, so nothing shifts.
- Words through `lang()`; a language the software has no words for reads English and the line says `lang="en"`.

## What do Google's rules ask, and what is not done?
- Attribution page of Cloud Translation: "powered by Google Translate" near the result, a link to `http://translate.google.com`, the name unchanged. The official badge is a picture; the line is text, as nothing is loaded from Google.
- They also ask that Google's warranty disclaimer be available on the site. The software does not print it: the help line under the switch tells the administrator to put it on the site's own terms page, and links to Google's page with the wording (`https://docs.cloud.google.com/translate/attribution`, heading "Disclaimer").

## What does an update do?
- Step 11.0.459 (`upgrade_2026_11_0_translation_attribution()`) turns the switch off once on a running site and keeps `config_text` `translation_attribution_start` = `off`; with the mark there it does nothing, so the administrator's later choice stays.
- A new installation runs the 2026.11.0 steps too: it keeps `new` and the switch stays on. The decision: `decisions-made-product-465.md`.

## Does a page in the page cache follow the switch?
- Yes: saving Settings › Languages raises `page_cache_generation`, and the next view is drawn anew. Tried on a sandbox with `PAGE_CACHE_TTL` 600, on to off and back (confirmed 1, 2026-12-29).

## What did it fix?
- The switch was saved and read nowhere (#23513, PR #23554). Tests: `tests/translate_attribution_test.php`.
