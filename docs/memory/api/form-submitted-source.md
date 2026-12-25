---
name: form-submitted-source
description: The form.submitted event says where the record came from (source) and, for a record an order made, the order and its line; which doors announce it and what each sends
module: order_completion
---

## Does a record an order makes announce form.submitted?
- Yes, once, when the order completes and the record is created: `pg_order_complete_line_form_create()`. Before, only the form's e-mail campaign profiles started, so a flow, a webhook or a survey on the form never heard of it.
