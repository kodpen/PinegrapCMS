---
name: secure-screens-forced-colours
description: The visitor screens of output_header_secure() in forced colours (high contrast) and in print with scripts off: what was seen, and why a full-page screenshot shows them in the wrong colours
module: output
---

## Can a secure screen be read in forced colours and in print without scripts?
- Yes, with no rule of its own (looked at in #20019, scripts off, 1440 and 390 px): sign-in, forgotten password, two-step verification, a booking's page, the Address Book's Remove question. Forced colours paint text, borders and links in the system's colours; paper is light in a dark system and leaves the buttons out (`panel-printed-pages.md`).

## Why does a screenshot show a screen without forced colours?
- Playwright's `fullPage: true` drops `forcedColors: 'active'` when the page is taller than the window: the picture shows the ordinary light page. Make the window as tall as the page, or shoot the window alone.

## How is the built-in screen opened on a sandbox?
- The starter site has designed pages of the types `login` and `forgot password`, which `index.php` and `forgot_password.php` open instead. Set their `page.page_type` to `standard` meanwhile.

Related: docs/memory/ui/secure-screens-without-script.md, docs/memory/core/address-book-remove-asks.md
