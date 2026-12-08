---
name: bug-hunt-areas-email-design-copies
description: Bug hunt of the pages offered as copies of a new e-mail design (includes/fn/email_design_copies.php): what was checked, fixed and left
module: email_design_copies
---

## What was read?
- `includes/fn/email_design_copies.php` whole, its callers (`messages_templates.php`, `add_system_style.php` read only: held by an open PR), `tests/email_designs_test.php`.
