---
name: form-limit-mail-held
description: What a form submission does and does not do when the typed e-mail address has used up its day (cfr): the message is stored and staff are told, nothing goes to the address (#19138)
module: custom_form
---

## What happens to a submission whose typed address is over its limit for the day?
- It is stored and staff are told. Nothing is mailed to, subscribed with or registered for the typed address that day. The visitor's own hourly limit (`cfi`) still refuses.
- Before (#19138): three submissions with a customer's address typed in by a script refused the customer's own message on every form for the rest of the day, and nobody was told.
