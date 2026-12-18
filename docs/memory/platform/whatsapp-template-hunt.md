---
name: whatsapp-template-hunt
description: Bug hunt of the WhatsApp template designer (2026-12-18, #16304): rejection at once, unnoted Meta id, preview button order, JS twin letters; read clean, left
module: whatsapp_design
---

## What was fixed?
- Meta can answer a new template with status REJECTED (its automatic check). The screen said "sent to WhatsApp for approval … up to 24 hours" in green. `pg_whatsapp_design_submit_outcome()` (pure) now gives an error: "WhatsApp rejected the template at once. Change it and send it for approval again."
- After Meta took a template, the row's UPDATE (meta id, status) was not checked: a failed write still read as success while the row stayed a draft. Now it says the site could not note it and to Refresh; the refresh matches the draft by name and language (`whatsapp-templates.md`).
- The phone preview drew buttons in row order, but the template carries quick replies after the others. `pg_whatsapp_design_button_order()` (pure) orders both the components and the PHP preview; `drawButtons()` in `whatsapp_template.js` is its twin.
- `pgWaFormat()` read `\w` as ASCII only, PHP's `/u` as any letter: "ş*a*" was bold in the JS preview only. The JS now uses `\p{L}\p{N}_` with the `u` flag. A pasted `\x01n\x02` naming no mark gave a PHP 8 warning; it is dropped now.

## What read clean?
- CSRF (`validate_token_field()` on every POST), role (`validate_area_access('manager')`), test send limit (ten an hour), delete and save only under the editable SQL condition.
- Draft save and reload: samples by order of appearance, labels, link sample read back from `example`, header file from `samples.header_file`; a `?` in text bound (`data/db-q-placeholder-helper.md`).
- Check: name, type, language, body length and variables (gap, more than 20, start or end), footer, header text and file, button kinds and counts, link variable only at the end with a sample. Preview escaping (marks escaped, text escaped before formatting, footer as text).
- Driver: upload start needs an `upload:` id, the bytes need a handle; a new template needs a numeric id, an edit `success`.
- PHP 8 odd input: list-valued fields read as empty, JSON columns of the wrong shape ignored.

## What was left?
- Copy-code sample length: Meta's components page says 15 characters, its coupon page 20; the designer keeps 20 (`whatsapp-cloud-api-facts.md`).
- `{{ 1 }}` with spaces passes the check; the chips' editor always writes `{{1}}`, so only a hand-made body could carry it.
- A tab in a sample is not refused; Meta refuses tabs in parameters, and the test send shows Meta's error.

Related: docs/memory/platform/whatsapp-template-designer.md, docs/memory/platform/whatsapp-template-approval.md
