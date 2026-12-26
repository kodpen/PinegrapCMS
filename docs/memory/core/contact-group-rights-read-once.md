---
name: contact-group-rights-read-once
description: A User's rights on contact groups are read once, not once a group: which functions ask, how long the reading is used, what drops it, queries before and after a screen
---

## How often are a User's rights on contact groups read?
- Once for a list, whatever its length: `validate_contact_group_access()` and `validate_contacts_access()` (`includes/fn/auth.php`) answer from the reading of the user's `users_contact_groups_xref` rows. Before, one query a group, on some screens several times a group. Roles 0 to 2 cost none.
