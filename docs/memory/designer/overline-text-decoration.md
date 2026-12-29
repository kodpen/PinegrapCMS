---
name: overline-text-decoration
description: The Overline choice of Text decoration: Bootstrap has no text-decoration-overline class, so the page, the canvas and the Preview get one rule of their own when an element carries it
module: overline_text
---

## Why does Overline need its own rule?
Bootstrap 5.3 and 6 ship `text-decoration-underline`, `-line-through` and `-none`, and no overline. The Studio writes the class `text-decoration-overline`, so until #23525 the choice was saved and drew nothing.

## Where does the rule come from?
- Page: `pg_overline_text_inject()` in `includes/fn/overline_text.php` puts `<style id="pg-overline-css">` at the end of the head. `get_page_content.php` loads the file only when the page's HTML names the class, so other pages carry neither the file nor the rule.
- Canvas and Preview: `_SD_OVERLINE` in `style_designer.src.js`, the same text; `tests/overline_text_test.php` holds the two together.
- It sets `text-decoration-line` alone, so a colour or a thickness the design gives stays.

## What if another choice writes a class Bootstrap does not have?
The same way: a rule only for the page that uses it, with its twin for the canvas and the Preview.
