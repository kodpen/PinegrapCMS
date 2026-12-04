---
name: bug-hunt-areas-listen-block
description: The bug hunt of the Listen block (LS1-LS3: pg_listen.js, includes/fn/listen.php, the block family), 2026-12-04, #13144: six faults fixed; what read clean and what was left
---

## What was the area?
- The Listen block that reads a page aloud on the live site: `assets/js/pg_listen.js`, `includes/fn/listen.php`, `assets/js/style_designer_blocks_listen.js`, its call in `get_page_content.php` (#9914, #9924, #10445). Start files `designer/listen-script.md`, `designer/designer-blocks-listen.md`.

## What did it fix? (#13144, tests/listen_script_test.php)
- Pause, then Stop, then Listen (or another block's Listen) was silent while the buttons said it spoke: a paused synthesis stays paused after `cancel()`. Every cancel is now followed by `resume()`.
- A translated label holding `</script>` or `<!--` ended the labels' script on the page and in the editor: `pg_listen_labels_json()` escapes `<`, `>`, `&` and quotes.
- The group's name "Read this article aloud" stayed in the editor's language (saved by `_sdT()`): the script writes the page's one from `pgListenLabels`.
- The button showed where its article had nothing to read (a dead button), and was judged by the page's language, not the article's own `lang`: an English article on a Turkish page hid with an English voice and showed without one.
- Chrome drops an utterance nothing holds, with its end event, so the reading could stop after a sentence: the player holds it.
- Chinese and Japanese sentences (。！？ with no space after) were one piece cut at 200 characters mid-word.

## What read clean?
- What is left out: nav, header, footer, aside, form, buttons, labels, `hidden`, `aria-hidden`, styles' `display:none` / `visibility:hidden`, the block; a cookie banner or menu sits outside article and main. Visually hidden (screen-reader) text is read, as it is written to be heard.
- `-x-` tails, a part's own `lang`, `tr_TR` voices, the 200-character cut, one block at a time, `pagehide` and a hidden page, focus moved to the button that stands in place, real `<button>`s, the Turkish texts (Dinleyin, Duraklat, Devam ettir, Durdur, "Bu yazıyı sesli oku").
- `get_page_content.php` is no door here: the script makes no request, so a private, draft, member-only or noindex page reads only what that page already showed its visitor.

## What was left?
- A block on a page with neither `article` nor `main` never shows: memory and its test say "else nothing", and the designer prints no `main` on its own. A change of that rule is a behaviour question.
- Not tried in a browser: headless Chromium lists no speech voice, so the root stays hidden on a sandbox page; the paused-cancel and Chrome drop faults are checked on the fake synthesis that follows the Web Speech API.
