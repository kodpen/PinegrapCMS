---
name: listen-script
description: The "Listen" block's script pg_listen.js and its two doors: what it reads, in which language, when the button shows, the markup it expects
module: listen
---

## How does the script reach a page?
- `get_page_content.php` loads `includes/fn/listen.php` only when the drawn page holds `data-pg-listen` (not in an e-mail) and calls `pg_listen_inject()`: `window.pgListenLabels` (Listen, Pause, Resume, Stop and the group's name "Read this article aloud" through `lang()`) and `assets/js/pg_listen.js` deferred, once, before the last `</body>`.
- The labels are printed with `pg_listen_labels_json()` (`<`, `>`, `&`, quotes as `\u` escapes), on the page and in the editor: a translation holding `</script>` cannot end the script (#13144).
- The mark is found with `pg_listen_pattern()` (`\sdata-pg-listen(?=[\s=>\/])`, so `data-pg-listen-play` alone is no mark). The Preview's `_SD_PAGE_SCRIPTS` row uses the same expression; `tests/designer_page_scripts_test.php` compares them. The Preview gets the same `pg_listen_labels()` before the script: `designer_screen.php` prints them as `window.sdListenLabels`, `_sdPreviewListenLabels()` writes them as `window.pgListenLabels` ([[designer-blocks-listen]]).

## What markup does it expect?
- A root `[data-pg-listen]` with `hidden`; buttons `[data-pg-listen-play]`, `[data-pg-listen-pause]`, `[data-pg-listen-stop]` (the last two `hidden`), each with a `[data-pg-listen-text]` element the script fills with its label; a button without one gets `aria-label`. The root gets `data-pg-listen-state` idle / speaking / paused; Pause carries `aria-pressed` and reads "Resume" while paused.
- The root's `aria-label` is replaced with the page's "Read this article aloud": the block saves it in the editor's language (#13144).

## What is read, in which language?
- The nearest `article` around the block, else the page's `main`, else nothing (`scopeFor()`). Left out: nav, header, footer, aside, form and controls, label, button, script, style, svg, iframe, media, dialog, `hidden`, `aria-hidden="true"`, the block, and what the page's styles hide.
- `pieces()` (pure) gives `{text, lang}` in order: a new piece at every block element and every change of language, then sentences (a mark followed by a space or the end; "3.5" stays whole; a full-width 。！？ ends one with nothing after it, #13144), each at most 200 characters cut at a space.
- The language is `<html lang>` with everything from `-x-` cut (`langOf()`: `en-x-mtfrom-tr` is `en`); a part's own `lang` wins inside it.

## When does the button show?
- Only with `speechSynthesis`, a page language, and per block: something to read in its article (`read()` not empty) and a voice for the language that article is read in, its own `lang` or the page's (`hasVoice()`: same tag, else same language in another region); asked again on `voiceschanged`. Otherwise the root stays hidden (#13144).
- One block speaks at a time; Stop, the end, `pagehide` and a hidden page put the button back and move the focus to it. No request, storage or cookie.
- Every cancel is followed by `resume()`: by the Web Speech API a paused synthesis stays paused after `cancel()`, so Listen after a Stop pressed while paused was silent. The player holds the utterance being spoken (`player.utterance`): Chrome drops an unheld one with its end event, and the reading stopped (#13144).

## Where is the block?
- The palette block that carries this markup, its rule, the canvas and the Preview: [[designer-blocks-listen]].

Tests: `tests/listen_script_test.php` (under Node, `tests/fixtures/listen/dom.js`).
