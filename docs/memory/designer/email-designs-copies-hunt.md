---
name: email-designs-copies-hunt
description: The bug hunt of the pages offered as copies of a new e-mail design (2026-12-18): template pages lost after a Software Language change, two designs of one template indistinguishable; what read clean
module: email_design_copies
---

## Which area was hunted?
- `includes/fn/email_design_copies.php` and the copies part of the Templates tab's E-mail designs card (`pg_messages_template_email_card()`): the template's e-mail pages, the campaigns' pages, "Make a copy" (`add_system_style.php?start=email&copy=`). The ready designs were hunted before (`email-designs-ready-hunt.md`).

## What was fixed?
- A site installed in one language whose Software Language (Site Settings) was changed later listed none of its template's e-mail pages: they were looked for by the name the template gives in the current language ("e-posta-bulten-hosgeldin"), while the site holds the install's ("email-newsletter-welcome"). Now the English names and their wording in every offered language are tried too (`email-designs-copies.md`).
- A template installed in two designs listed each of its e-mail pages twice under one name; the row's line now names the design ("From the template · Bakery").

## What read clean?
- A campaign whose page was deleted (inner join on `page`) or binned (folder left out), a page sent by many campaigns (once, under the latest subject, picked in SQL), a campaign page that is now an e-mail design or in the designs folder.
- A page that is no designer page (no tree: not offered), a page placing a system widget, nested or not (forms, orders and comments are widgets, so a copy carries no form of the original); node ids kept, as ids are per page; shared components stay placed, being global rows.
- A `copy=` of any other page id goes through the same source check; the list and the button are for role <= 1 only; the Turkish texts ("Şablondan", "Bir kampanyadan", "Kopyasını oluştur").

## What was left, and why?
- A template's e-mail page renamed by hand is no longer found: the template marks no page as its own other than by name, and a stored mark would be a schema change.
- A campaign row keeps the campaign's subject as its name, variables (`^^first_name^^`) as written: it names the campaign the user sent.
