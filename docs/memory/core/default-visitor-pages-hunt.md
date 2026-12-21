---
name: default-visitor-pages-hunt
description: Bug hunt of the visitor pages a site shows without a design of its own (email preferences, membership and registration entrance, redrawn in #17147), 2026-12-21: one fix, what read clean, what was left
module: auth
---

## Which area was read?
- `get_email_preferences.php`, `get_membership_entrance.php`, `get_registration_entrance.php`: the default screens #17147 drew on look A (`pg_secure_cards()`, `pg_email_preferences_default_form()`) and the system and custom layouts of a page of each type.
- On a sandbox at 1,440 and 390 px, light and dark, signed in and out: each default screen, "Continue as a Guest", a refused sign-in, a refused sign-up (passwords differ, CAPTCHA on), a wrong Member ID, an e-mail preferences link with a 60-character address and five lists, a refused address, a wrong signature, a wrong id; the three pages on the system layout too.

## What was fixed?
- A Membership Entrance page on the system layout (desktop and mobile) printed only `output_errors()`, so after a Google or other provider sign-in that matched no account the visitor saw the prefilled form without the notice saying why. Both branches print `get_messages()` now, as the default screen does since #17147. Test: `tests/default_page_type_screens_test.php`.

## What read clean?
- No PHP warning, console error or sideways scroll in any state above; the lists of e-mail preferences show when the e-mail box is ticked.
- `send_to` as a list (`?send_to[]=x`) is emptied by `init.php` before any of the three screens, on the page addresses too.
- A refused submit keeps what was typed and prints no password back, on every layout of both entrances.
- A wrong signature or id on an e-mail preferences link ends on the site's error page; the link has no expiry.

## What was left?
- The membership entrance holds its Login and Register halves in one liveform: after a refused sign-in the Register half shows "Send me offers" and "Remember Me" unticked, where a first visit ticks them. Harmless (the visitor chooses), not changed.
- A signed-in visitor who opens someone else's e-mail preferences link sees and saves their own account's preferences; the link's id rides along unused.

Related: docs/memory/core/member-registration-hunt.md, docs/memory/designer/membership-entrance-hunt.md, docs/memory/core/newsletter-hunt.md
