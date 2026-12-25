---
name: right-to-left-texts-and-icons
description: pg_rtl.css of a page read from right to left: the software's English texts take the direction of their first letter, sideways icons are mirrored, pg-no-flip-rtl keeps one; canvas, preview, e-mail
module: text_direction
---

## Why does ".Fields marked with *" not appear any more?
- The software's texts stay English on an Arabic or Hebrew site ([[software-text-in-site-languages]]); laid out from right to left their full stop went to the left end (#19849, PR #19992).
- `assets/css/pg_rtl.css` lists the containers the software writes into (labels, buttons, notices, form messages, table heads, hints, empty states, CAPTCHA, cookie window, site chat): `unicode-bidi: plaintext`, the direction of the first strong letter. An Arabic text stays as it is.
- `lang()` returns no direction character: it would reach attributes, subjects, JSON and comparisons.
- Architect (2026-12-24): by the page, not by the text. A language file for Arabic and Hebrew is a plan of its own; the count of texts is in #19849.

## What does a new text of the software need?
- A container of that list, or its class in it (one list, first rule of the file). `.pg-sw-empty` is the class of an empty state.
- Not on the list on purpose: headings, plain paragraphs, `.text-body-secondary` outside a form. An owner's Arabic sentence that begins with a Latin name would be turned round there.
- `text-align` stays `right`, inherited from `<html>`: `start` would follow each text's own direction. Software CSS that says `text-align: start` needs a line there (the cookie window and the chat have one).
- A line with an icon in it (`:has(> .bi, > svg)`) keeps the page's direction, or a mirrored arrow stands on the wrong side of the words. So does a button that is a sign alone ("<").

## Which icons are mirrored? (#19850)
- Bootstrap Icons that point sideways: arrow, box-arrow, chevron, caret with left or right in the name, reply, forward, indent, unindent, text-indent, backspace, send. Not media signs, clocks, brands, telephones, checks, digits, letters, road signs.
- Said twice, in `pg_rtl.css` and as `_SD_ICON_SIDEWAYS` in the designer; `tests/text_direction_test.php` holds both against the icon font's names.
- `::before` is turned (`--pg-icon-turn`), so a design's own transform on the `<i>` stays.
- `pg-no-flip-rtl` on the icon or around it keeps it as drawn: the "Keep as drawn on right-to-left pages" switch of the designer's Icon card, shown for a sideways icon. It takes `pg-flip-rtl` off.
- What turns its arrows by a rule of its own (`pg-flip-rtl`, `.pgl-nav`, `.pg-proto-nav`) is in the "turn: 1" list, or it is turned twice.

## Where is the file loaded?
- First in the `<head>` of every page whose `<html>` says rtl (`pg_tr_rtl_page()`), and in the designer's canvas and preview (`_sdRtlSheet()`, `sdDesign.rtlSheet`). A page read from left to right is byte for byte as before.
- An e-mail carries the text rule in a `<style>` (`pg_rtl_mail_css()`, plain selectors alone). Google lists `unicode-bidi` for Gmail; a program that does not know it shows the text as before. Icons are not drawn in mails.
- Fancybox takes `Carousel:{rtl:true}` (`pg_fancybox_rtl_option()`).

## Where is it tested?
- `tests/text_direction_test.php`; by hand in a browser `node tests/js/rtl_page.js` (English and Arabic side by side; `--without` shows the fault).

Related: docs/memory/core/right-to-left-pages.md, docs/memory/commerce/right-to-left-shop-hunt.md
