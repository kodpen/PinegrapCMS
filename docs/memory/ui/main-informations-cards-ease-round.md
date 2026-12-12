---
name: main-informations-cards-ease-round
description: Step ES1 of the second ease round: the last six "Main Informations" cards (key code, campaign profile, calendar event, product attribute, short link, contact group) named by what they hold
---

## What stopped the job?
- Six forms still opened on a card titled "Main Informations" ("Temel Bilgiler"), a name that says nothing of what it holds (`panel-ease-round-rules.md`).

## What is each card called now?
- Create/Edit Key Code (`includes/templates/edit_key_code.php`): "Key code and offer code" (quantity on create, key code, offer code).
- E-mail campaign profile (`includes/forms/email_campaign_profile_form.php`): "Name and trigger" (name, action and the action's calendar event, form, campaign, product or group).
- Calendar event (`includes/forms/calendar_event_form.php`): "Name and description" (name, short and full description, notes).
- Product attribute (`includes/forms/product_attribute_form.php`): "Name and label".
- Short link (`includes/forms/short_link_form.php`): "Short Link Name".
- Contact group (`includes/forms/contact_group_form.php`): "Contact Group Name".
- New keys: `Key code and offer code`, `Name and trigger`, `Name and label` (tr and de). The others are existing keys used in the same sense. No PHP screen uses `Main Informations` any more; the key stays in the language files.

## What pins it?
- `tests/main_informations_cards_test.php`: the field names each of the six sources posts (markup, liveform `'name' =>`, `pg_picker_field()`), and each card's name.

## What was left or not verified (#15186)?
- Left: the Key Code status column's "Other Options" card has a generic name too; the contact group card's title repeats its one field's label ("Contact Group Name").
- Not verified: Edit Key Code, Edit Calendar Event and Edit Short Link with a stored record (none on the sandbox; they print the same card from the same source); the German labels on a German panel.

Related: docs/memory/ui/panel-ease-round-rules.md, docs/memory/ui/file-screens-ease-round.md
