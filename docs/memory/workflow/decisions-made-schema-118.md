---
name: decisions-made-schema-118
description: Decisions made, schema part 118 (2026-12-25): owner poll 523, what a form with a fee gives when paid waits in a column of the record, forms.gives_waiting
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-schema-117.md`.

## Where does what a form with a fee gives wait for its payment? (owner, 2026-12-25, agent channel poll 523, message 8227)
- Before: a form with a fee gave everything at the send, paid or not. The fix gives at the payment (`decisions-made-product-368.md`); what is to be given, by the settings as they stood at the send, has to be kept until then.
- How it came up: the fix was written with the wait as a line of the audit trail. A coordinator asked the architect; a column is the owner's to decide.
- Asked with two choices: a column of the record, or the line in the audit trail kept at least three years with an exception in the trail's clean-up.
- Owner: "Kaydın kendi sütununda".
- Decided: `forms.gives_waiting` TEXT, NULL while nothing waits. Written at the send with the setting ids, days and flags as they stood; no name, address or answer in it. Emptied in the step that gives.
- No line of the audit trail carries the wait and the trail's clean-up gets no exception; the trail may still say that something was given.
- A record with nothing in the column is given nothing at its payment. That tells apart the records sent before the change, which got theirs at the send.
- Copies, the export and the privacy erasure of a record treat the column as part of the record. The API does not show it.
- Why the column: the trail is a log with a retention setting and a clean-up, and a site restored without it would give a payer nothing; the record goes wherever the record goes.
- Running sites: one column added, empty on every record; nothing given earlier is taken back.

Related: docs/memory/workflow/decisions-made-product-368.md, docs/memory/designer/custom-form-payment.md
