---
name: subscription-skipped-month-closes
description: A skipped delivery closes the folder a subscription gives without days from the day left out until the next payment; who closes it, once, what opens it again
module: subscription_folder_access, subscription_skip_ends
---

## What happens to a folder without days when a delivery is skipped?
- Owner (2027-01-01): it closes in the skipped period. The folder is open to the end of the paid period, which is the day left out, and opens again with the next payment: the rule of the gap of access sold by days (`subscriptions-skip-ends-access.md`). Before, it stayed open, and a customer who skipped after every charge had seven months for four payments.
- A pause and a cancel keep their own rules (`subscription-folder-access.md`).
