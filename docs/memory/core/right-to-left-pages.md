---
name: right-to-left-pages
description: How a page in Arabic, Hebrew, Persian or Urdu is drawn from right to left: dir, Bootstrap's own file, direction marks before phones and signed amounts, pg_rtl_isolate(), posted Arabic digits
module: text_direction, translate
---

## Which pages say `dir="rtl"`?
- Every page whose language is right to left by `pg_tr_known_languages()` (index 5), region codes too: `pg_tr_language_rtl()`, `pg_tr_dir_attr()`. The site's own language as well as a target one, with one language or several (#19828; before, only a target language).
- A `dir` the design wrote into its `<html>` stands.
- A script page with its own `<html>` prints `pg_tr_dir_attr($code)` after `lang`.

## What does the last pass add? (`pg_tr_rtl_page()`, from `pg_tr_finalize()`)
- Bootstrap 5 at jsdelivr becomes its `bootstrap.rtl` file: the usual one writes start and end as left and right. `integrity` goes; a design that links an rtl file itself keeps its links.
- `pg_rtl_html_marks()`: a left-to-right mark (U+200E) before a telephone number in groups and a number with a sign, in texts only (no attribute, script, style or text box). Without it "+971 50 123 4567" and "-$5.00" are turned round.
- Card number and expiry typed from left to right; a script that lets a number box take Arabic digits.
- A designed e-mail gets the same (`pg_tr_rtl_mail()`), and `dir` on `<body>`, since a mail program may drop `<html>`.
- A page read from left to right comes back as it was, byte for byte: keep it so.

## What does new code have to do?
- CSS: logical properties (`margin-inline-start`, `inset-inline-end`, `text-align: start`). `background-position` has none: a `[dir="rtl"]` rule. Icons and the software's own texts: [[right-to-left-texts-and-icons]].
- A script that writes a signed amount puts U+200E before it when `document.documentElement.dir === 'rtl'`.
- A customer's name or address on a panel screen or paper: `pg_rtl_isolate(h($value))`, a `<bdi>` when it holds right-to-left letters or the page is right to left ([[browser-prints-right-to-left]]).

## Arabic digits
- `pg_posted_digits()` (`init.php`, after `initialize_user()`) writes a visitor's posted value in 0-9 when the whole value is a number; a text with words, a password and a token stay, and so does what staff post. Full-width digits too: [[unspaced-text]].

## The visual designer
- `sdDesign.siteLanguages[0].rtl` makes the canvas and the preview `dir="rtl"` with the same Bootstrap file (`_sdDocRtl()`, `_sdDirSheet()`); the tree and the exported HTML keep the usual file.

## Where is it tested?
- `tests/text_direction_test.php`.

Related: docs/memory/commerce/right-to-left-shop-hunt.md, docs/memory/core/software-text-in-site-languages.md, docs/memory/designer/designer-canvas-page-parity.md
