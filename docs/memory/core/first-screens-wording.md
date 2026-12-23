---
name: first-screens-wording
description: First screens in German, Spanish and French: the run row ("statements"), the Design step's template texts, the checkout consent line joined from pieces, the sample shipping methods
module: widgets_express_order
---

## Why did the installer's run row speak of bank statements in German?
- The row "Version 2026.11.0" of the run screen ends with `{var:1} statements`: SQL statements (`includes/migrations/runner.php`, the key's only use). German said "Kontoauszüge", bank statements; it says "Anweisungen", as `sql.sql · {var:1} statements` does. The ERP's bank statements have keys of their own.
- The line before it is the version's own `[SCHEME]` line of `changelog.txt`: English in every language ([[upgrade-changelog-rules]]), so it is not translated.

## How is the consent line above the order button joined?
- From three keys, read one after the other: `By completing my order I accept`, the link `the sales agreement and the terms of use`, `and confirm I have read them.` No list of names is put in; one link names both documents. The link's words stand in the case the first piece asks for: German accusative, "den Kaufvertrag und die Nutzungsbedingungen".
- The document boxes put one name at a time into `I have read and accept {var:1}` and `I have read and approve {var:1}`. The words around it must fit a name of any gender: German "Ich habe … gelesen und bin damit einverstanden", never "akzeptiere sie".
- `the Personal Data Notice` stands only in `How your personal data is processed is explained in {var:1}`: German dative, "in den Datenschutzhinweisen".

## Which template texts does the installer's Design step show?
- Each template's `name`, `description` and `highlights` (the "What this template has" list). A new template adds all three to de, es and fr with `php tools/tr_add.php --lang=…`; `tests/first_screens_wording_test.php` fails for one left out. Other template texts wait for a top-up ([[lang-pack-german]]).
- A phone (390 px) shows two tiles a row and its buttons do not wrap: a one-word name fits up to about 17 letters ("Hilfsorganisation"), the classic sample site button up to about 52. A longer one is cut or makes the step scroll sideways.

## What do the sample shipping methods say?
- "Your order will arrive …" and "We will ship your order …" (`includes/install/regions/`). They said "gifts" to every buyer before; stored rows of running sites are not changed.

## Which product screen texts were English in German, Spanish and French?
- The products list's saved filter "On Sale Without a Picture", the note that a new catalog name breaks the product's (or group's) old address, the texts of the placeholder picture and of the "on sale without a picture" notice: added in the three languages. A placeholder picture is "Platzhalterbild", "imagen provisional", "image provisoire".
