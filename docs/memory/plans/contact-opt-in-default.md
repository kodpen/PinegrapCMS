---
name: contact-opt-in-default
description: Plan (owner 2026-12-01): Create Contact opens with "Opt-In Status" off; one step, OD1, done with CT1 of create-screens-first-use on the same screen
priority: 6
---

## What is asked?
- Create Contact opens with "Opt-In Status" on: a person staff type in is sent commercial campaigns unless the switch is turned off (`add_contact.php`).
- Owner (2026-12-01, agent channel poll 16): "Evet, kapalı gelsin". Decision: `workflow/decisions-made-product-136.md`.

## Which rule holds after it?
- Create Contact opens with "Opt-In Status" off. Under the switch one line: "Turn on only for a person who agreed to receive commercial messages."
- A form that comes back with a refusal keeps the position that was posted.

## What does not change?
- Saved contacts, Edit Contact, the list's opt-in actions, the per-group switches, import, the API, the checkout and the forms.

## Which steps?
- OD1 (S) Create Contact's "Opt-In Status" starts off. Same screen as CT1 of `create-screens-first-use.md`: one worker and one PR for both. Opened on a sandbox.

## OD1: what does it do?
- `add_contact.php`: the switch's starting position comes from one pure function: off on a first visit, the posted position after a refused save (CT1 brings the refusals back on the form). Red first.
- The line under the switch through `lang()`, its Turkish by `tools/tr_add.php`.
- Sandbox: the screen opened; one contact saved with the switch off and one with it on, each then counted on Create Campaign's group row ("opted in"); 1,440 and 390 px, light and dark.
- Memory: the file CT1 writes for the screen carries this rule.

## Close-out
- The architect deletes this file once OD1 has landed.

Related: docs/memory/workflow/decisions-made-product-136.md, docs/memory/plans/create-screens-first-use.md, docs/memory/ui/email-campaign-recipients-by-purpose.md
