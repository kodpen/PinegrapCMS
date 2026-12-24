---
name: secure-screen-direction
description: lang and dir of the screens output_header_secure() draws (feedback, jurors, launch summary, confirmations) and secure_rtl.css, linked on a right-to-left one only
module: output, lang
---

## Which way does a screen of `output_header_secure()` read?
- `lang` and `dir` on its `<html>` come from one place, `pg_guest_page_html_attrs()`: the language `lang()` answers in on that request, `dir="rtl"` for Arabic, Hebrew, Persian and Urdu (#19767, #19917). Before, only `lang` was written: an Arabic feedback page was laid out from left to right.
- A page opened by a mailed link speaks the language of its address, else the site's ([[guest-page-language]]), so it turns with them.
- A panel screen of the same frame (print views, sending a campaign, an error, the installer) speaks the software language: no `dir` unless the panel itself is in a right-to-left language.
- A screen a customer also reaches from the site (booking, tickets, sign-in, privacy request) keeps the language it had and gets the direction of that language only.

## Where are the panel sheet's left and right turned round?
- `assets/css/secure_rtl.css`, linked by `pg_secure_rtl_stylesheet()` after the panel's sheets and only when `<html>` says `dir="rtl"`: a left-to-right page loads nothing more.
- It holds the arrow of a list, back/previous/next icons, the close button of a message, the status pill, the files sent on a line, the switch, and the gap in a sign-in button.
- A new part of such a page: write logical properties (`margin-inline-start`, `text-align: start`); what has none (`background-position`, an icon with a direction) gets a `[dir="rtl"]` rule in this file.
- An icon that points along the reading direction must be in the file's list of `.bi-*` classes; a clock, a tick or a brand's mark is not turned.

## How is it checked?
- `tests/guest_page_language_test.php` prints the frame in another process for an Arabic, Hebrew, German and US site, and for a screen of the staff.
- In a sandbox: `config.translation_source_language` = `ar`, then open a feedback link; there is no Arabic language file, so the texts are English and only their side changes.

Related: docs/memory/core/guest-page-language.md, docs/memory/ui/secure-screens-without-script.md, docs/memory/ui/visitor-screen-title.md
