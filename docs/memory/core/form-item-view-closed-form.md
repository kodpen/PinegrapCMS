---
name: form-item-view-closed-form
description: While a form is switched off its sent answers stay as they are: nobody but staff edits or deletes one, on any page, over any API; what the page says and what is not covered
---

## Who changes a sent answer while its form is switched off?
- Owner (2026-12-25): a closed form always refuses it. There is no setting, column or migration step for it.
- Staff alone (whoever manages the form), in the panel, on Edit Submitted Form and with an API key that has the right.
- Both edit rights of the Form Item View page are refused, "Allow submitter to edit" and "Allow any registered user to edit", on every page that shows the record.
- A deletion by the sender is a change too and is refused the same way.
- Switching the form on again gives the edit back as it was; nothing is stored about the time it was off.

## What does the person see?
- One sentence in place of the edit; a posted save is refused with the same sentence.
- The form's settings say at the "Enable Form" switch that senders cannot change their answers while it is off, so a site that keeps ads or profiles on a closed form learns why the edit is gone.

## What is not covered?
- A request to erase personal data goes through its own door as before.
- Comments and other things that are not the answer stay as they are.
- A saved draft has its own rule: it is not sent after its form was switched off.

Related: docs/memory/core/form-item-view-edit-access.md, docs/memory/core/form-item-view-offered-fields.md
