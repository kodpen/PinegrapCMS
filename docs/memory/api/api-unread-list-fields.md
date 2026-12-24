---
name: api-unread-list-fields
description: A field the site API does not read inside an item of a list is named in the answer (warnings, or a message on the item) and the call goes on; at the top of the body it stays a 422 unknown_field
---

## What happens to a field nobody reads inside a list item?
- The call goes on and the answer names it, such as `items[0].price` (#19204). Refusing it would stop clients that send such keys today. At the top of the body it stays 422 `unknown_field` (`api-field-errors.md`).
