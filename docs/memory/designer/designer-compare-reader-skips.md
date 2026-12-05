---
name: designer-compare-reader-skips
description: What Compare's change reader (pg_compare_changes.js) does not count as a change, how it reads a text's words under Before and Now, and why the window says "Page header"
---

## Which props are never a change?
- Props only the editor reads (`EDITOR` in `pg_compare_changes.js`): labels, notes, locks, `_expanded`, and since #13148 the editor's own marks `_stylesInit` (the style panel's one-time move of an inline style into `_styles`), `_libraryUnbound` (a library copy's amber mark) and `_sketch` (a sketch page's link on its root).
- Before #13148 these were listed as "Other changes": a style edit on an element with an old inline style gave "Text look changed" and "Text changed".

## How are a text's words read?
- `plain()`: markup dropped, runs of spaces made one; numeric entities and the common named ones of imported text (`&rsquo;`, `&mdash;`, `&eacute;`, Turkish letters) read as their characters, `&amp;` last (#13148).
- So the same words written with entities and with characters are a look change, not a words change, and "Before" never shows `&rsquo;`.

## Why does the window say "Page header"?
- Turkish gives "Header" and "Heading" the same word, "Başlık": a row read "Başlık metni değişti · Başlık: Top içinde". The window hands `kind_header` as `_sdT('Page header')`, "Üst Bilgi" beside the footer's "Alt Bilgi" (#13148). The reader's English fallback stays "Header".
