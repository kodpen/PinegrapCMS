---
name: secure-screen-direction
description: lang and dir of the screens output_header_secure() draws (feedback, jurors, launch summary, confirmations, sign-in): the language lang() answers in; a panel screen is unchanged
module: output, lang
---

## Which way does a screen of `output_header_secure()` read?
- `lang` and `dir` on its `<html>` come from one place, `pg_guest_page_html_attrs()`: the language `lang()` answers in on that request, `dir="rtl"` for Arabic, Hebrew, Persian and Urdu (#19767). Before, only `lang` was written: an Arabic feedback page was laid out from left to right.
- A page opened by a mailed link speaks the language of its address, else the site's ([[guest-page-language]]), so it turns with them.
- A panel screen of the same frame (print views, sending a campaign, an error, the installer) speaks the software language: no `dir` unless the panel itself is in a right-to-left language.
- A screen a customer also reaches from the site (booking, tickets, sign-in, privacy request) keeps the language it had and gets the direction of that language only.

Related: docs/memory/core/guest-page-language.md, docs/memory/ui/secure-screens-without-script.md, docs/memory/ui/visitor-screen-title.md
