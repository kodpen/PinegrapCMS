---
name: bug-hunt-areas-whatsapp-designer
description: The bug hunt in the WhatsApp template designer (area 102, 2026-12-05): what was fixed, what was read clean, what is left
---

## Which area was it?
- The WhatsApp template designer: `includes/fn/whatsapp_design.php`, `whatsapp_template.php`, `assets/js/whatsapp_template.js`, `tests/whatsapp_design_test.php`. Given by Koordinatör Beta.

## What was fixed?
- The header's file list offered files outside Files (a form's upload, a volunteer's document, an ERP PDF), and Send for approval uploaded the chosen one to Meta: now `attachment = 0` and `folder > 0` (`platform/whatsapp-template-header-files.md`).
- Positional examples and test parameters went in the order the variables appear, not by number: "{{2}} … {{1}}" got swapped values (`platform/whatsapp-template-parameter-order.md`).
- A rejected template's LOCATION header was dropped by Save and the template sent without it: now kept and named by the check.

## What was read and found clean?
- The draft check: name, type, language, body length, `{{n}}` numbering, gaps, start and end, samples and labels, footer. Header text and media limits, the button kinds and counts, the link's variable and sample.
- Editable and deletable rules and their SQL twins; Save's guard and its taken-name check; Delete's guard; CSRF on every post; the test send's status, settings, number and hourly limit.
- The preview's formatting and its JS twin, the sample rows following the chips.

## What is left?
- Save or Delete posted from a screen opened before the template was sent is ignored without a message (the screen shows it read-only).
- The header's file list still shows files in the Recycle Bin.
