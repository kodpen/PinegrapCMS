---
name: flow-whatsapp-box-hunt
description: Bug hunt of the flow Send a WhatsApp message box (2026-12-19): a run's reason that named SMS, the fallback e-mail blamed on a missing address; what read clean, what was left
---

## What was fixed?
- A WhatsApp box to the record's person read the number with `ws_step_sms_person()` and passed its reason on as it was, so a run and a Try said "…so no SMS was sent." or "…no mobile number an SMS can be sent to." `ws_step_whatsapp_person_error()` now gives the WhatsApp wording; a reason naming no channel stays.
- With the e-mail in its place on, a run about no record, or one the owner may not read, added "The person of the record the run is about has no e-mail address either." `ws_step_whatsapp_fallback_to()` now takes the person's `email_error` (`ws_flow_mail_person()`): only a missing address says so; otherwise "No e-mail could go in its place either."
- Tests: `tests/workspace_flow_whatsapp_box_hunt_test.php`.

## What read clean?
- Template: gone, not APPROVED (PAUSED, REJECTED; REINSTATED is stored as APPROVED, `platform/whatsapp-hunt.md`), a media header, a copy-code button with no offer code, over 20 variables, an empty setting: refused at publish, or the e-mail goes when it is on. The key is `name|language`, so two languages of one name are two templates.
- Typed number: read by `pg_sms_number()` (0532…, spaces, +90, 00, a landline refused); a `{{…}}` thread is refused at publish and `to` is never filled at run.
- Values: line fields lose control characters after the fill; `pg_whatsapp_message_value()` folds every run of whitespace (newline, tab, NBSP, U+2028, five spaces) to one space and cuts at 1000 (header 60); a moment is written in the site's zone (`ws_step_values_local_times()`).
- Consent: `pg_whatsapp_enqueue()` asks SMS marketing consent for a MARKETING template (category read again at the run); a utility template is not asked. The e-mail of a marketing template needs e-mail marketing consent.
- Retry: reference `flow:<run>:<pass>:<box>` is unique (box ids are at most 32 characters) and a second enqueue answers duplicate, so nothing is queued twice. Sending hours hold before the box writes anything.
- Offered list: approved and fillable only; labels drawn with `textContent`.

## What was left?
- A variable whose value comes empty at the run (a contact with no first name) stops the message ("needs a value for variable N"), while the WhatsApp layer would send "-" for it. Sending or not is a product question for the architect.
- On a site where WhatsApp was switched off, a box already on the canvas says "The WhatsApp account has no approved template the box can fill yet." rather than that WhatsApp is not set up (`whatsappFields()` in `workspace_flow.js`): a screen change, left for a step that opens the canvas on a sandbox.
- A variable of 1000 characters can push the message past Meta's 1024 for the whole body; Meta then refuses the send (WhatsApp layer).

Related: docs/memory/workspace/workspace-flows-whatsapp-box.md, docs/memory/platform/whatsapp-hunt.md
