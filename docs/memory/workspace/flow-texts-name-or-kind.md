---
name: flow-texts-name-or-kind
description: How a ready setup's or a template's text is worded around {{record_title}}, so that it reads well with a name and with the kind's word ("an invoice") alike; the test that refuses the kind said twice
---

## What must a ready text get right?
- `{{record_title}}` reads a name ("Deniz Kaya", "Invoice 12") or, where the flow's owner may not read the record, its kind's word ("a contact", "an invoice"). The label of an order, an invoice and a quote begins with the kind too.
- So the sentence never names the kind itself. "Collect the overdue invoice {{record_title}}" read "the overdue invoice an invoice"; it is "Overdue, collect it: {{record_title}}".
- What the record is about, when that is another thing than its kind (a sales question that came as a form, an application of a contact), stands before a colon: "Answer the sales question: {{record_title}}".

## And in the other languages?
- Turkish: no suffix hangs on the value and no noun follows it that would need one ("bir kişi ortaklık başvurusu"): "Ortaklık başvurusu incelenecek: {{record_title}}".
- German: the word comes as "ein …" or "eine …" and takes no case, so no preposition stands before it ("von eine Bestellung") and no verb that needs "einen": use the colon.
- French writes "de une commande" in a few texts still: the word does not elide.

## What holds it?
- `tests/workspace_flow_texts_kind_once_test.php` goes over every ready setup and every template, each kind of record that can start it, in every language the panel has, and fails when a text says the kind beside the word.
- A flow already made keeps the text it was made with.

Related: docs/memory/workspace/workspace-flows-recipe-format.md
