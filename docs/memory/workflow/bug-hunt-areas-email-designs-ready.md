---
name: bug-hunt-areas-email-designs-ready
description: The bug hunt of the ready e-mail designs (2026-12-08): two faults fixed (greeting "Hello ," with no first name, a stock photo as logo), what read clean, the palette Greeting left as an issue
module: email_designs_ready
---

## Which area was hunted?
- `includes/fn/email_designs_ready.php`: the five trees and their parts, "Use this design" (`add_system_style.php?start=email&ready=`), the Templates tab's previews (`messages_templates.php?preview=`) through the mail pass, the sample recipient, the site's palette and logo, the texts in Turkish, access per role.

## What was fixed?
- Welcome e-mail and After an order greeted with "Hello ^^first_name^^,": a recipient with no first name (a subscriber with no contact name) got "Hello ,". The greeting is now `[[Hello ^^first_name^^,||Hello,]]` (`pg_mail_part_greeting_text()`), which `replace_variables()` resolves at send; the preview resolves it with its sample.
- The header always carried a stock photo as "Your logo", though the site had its Organization Logo set. A new design and the previews now take the site's logo (`pg_email_site_logo()`); a site with none, or one in a format mail clients do not show (WebP, AVIF, SVG), keeps the sample.

## What read clean?
- Trees from mail blocks only, header first, footer last; Turkish texts (`%30'a`, the apostrophe in the address line) escaped once; the mail pass (colours as hex, head style, no script).
- Widths (552 px picture, the product picture's 240 px fits a column in Outlook, which ignores the card's padding).
- The preview frame (sandboxed, same-origin frame rule, images allowed by the built-in CSP); "Use this design" for role <= 1 only, the editor behind the designer area check; an unknown key gives the plain starter.

## What was left, and why?
- The palette's E-mail: Greeting part (`style_designer_blocks_mail.js`) writes the same "Hello ^^first_name^^,": outside this hunt's files, so a `bug` issue.
- No dark-mode colours in the mail look: the look map is `email-designs.md`'s, decided there; Apple Mail keeps a light mail without a colour-scheme meta.
- A new design's name stays "E-mail design" whichever ready design it starts from (architect, `email-designs.md`).
