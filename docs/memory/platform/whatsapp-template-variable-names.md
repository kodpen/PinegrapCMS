---
name: whatsapp-template-variable-names
description: Which name a WhatsApp template's variable row shows (the designer's label from the samples column), matched to the body's variables in the order they stand in the message (#14360)
module: whatsapp_messages
---

## Where does a variable row's name come from?
- From the template's `samples` column, written by the WhatsApp template designer (`pg_whatsapp_design_samples_json()`): `{"body":[{"label":…,"value":…},…]}`. A template made in WhatsApp Manager has none, and its rows read "Value 2".
- `pg_whatsapp_message_slot_names($samples, $components)` in `includes/fn/whatsapp_messages.php` turns it into `body:<variable>` => label; `pg_whatsapp_message_offered()` keeps it as `labels`.
- The chip is drawn by `pg_whatsapp_message_slot_chip()`: on the WhatsApp Messages card (an order moment's template) and the satisfaction survey's WhatsApp template; the reply box (`whatsapp_reply.php`) reads the same `labels`.

## Which variable does the n-th name belong to?
- The n-th variable of the BODY text in the order the variables first stand there, not `{{n}}`: the designer writes the column in that order. "Order {{2}} is ready for {{1}}" with names "Order number", "Customer's name" gives `body:2` => Order number, `body:1` => Customer's name.
- A name past the body's last variable is left out; an empty name is left out. Named variables (`{{first_name}}`) are matched the same way.
- Without components the names are read as `{{1}}`, `{{2}}` … in turn.

## What did it fix?
- #14360 (issue #14352): the names were keyed by position (`body:<n>`), so a template holding its variables out of number order showed swapped chips and the shop filled the customer's name where the order number goes. The flow WhatsApp box has its own reader, `ws_step_whatsapp_sample_labels()`.

## How is it tested?
- `tests/whatsapp_messages_test.php`, `test_whatsapp_message_slot_chips()`: swapped numbers, named variables, the offered list.

Related: docs/memory/platform/whatsapp-order-messages.md, docs/memory/platform/feedback-whatsapp.md, docs/memory/platform/whatsapp-template-designer.md
