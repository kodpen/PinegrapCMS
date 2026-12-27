---
name: js-replace-typed-text
description: JavaScript String.replace() reads a dollar sign in a replacement text, so a typed value goes in as a function answer; the Preview lost CSS with content:"$"; what is searched and what is left
---

## What went wrong?
- The Studio's Preview put the design's CSS in with `html.replace('</head>', css + '</head>')`. A rule `content:'$'` holds `$'`, which means "the text after the match": the page's whole body was written into the style block and the rule was lost. The canvas and the site were right.

## What is the rule?
- A replacement that holds something typed (CSS, markup, a message, a name) is a function's answer, which is not read: `s.replace('{name}', function () { return name; })`. `_sdT('… {var}', value)` does so itself.
- The text that is searched is safe: a page text with `$&` in it was never at risk.
- PHP's twin: docs/memory/core/preg-replace-replacement-escaping.md.

## How is it kept?
- `tests/js_replace_typed_text_test.php`: the Preview's document run in Node, and a search of `assets/js/*.js` that fails a replacement with `esc(…)` of anything but a fixed sentence. A sentence filled with a bare value is not found by it.

- Sentences that name a file, a layer, a folder, a product or a person fill the name in the same way, one call at a time: no helper is loaded on every one of those screens, the image editor among them.
- `$100` and `$A$1` were never at risk where the pattern is a text: only `$$`, `$&`, `$'` and `` $` `` are read there.
