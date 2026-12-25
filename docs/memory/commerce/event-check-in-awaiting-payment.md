---
name: event-check-in-awaiting-payment
description: Ticket check-in marks a ticket whose order awaits its payment (#20509): the list, the answer to a code, the file, the API's order_awaiting_payment; check-in is as before
module: event_check_in, event_check_in_list
---

## Is the door told that a ticket's order is not paid?
- Yes: "Awaiting payment" beside the guest on Ticket check-in (`event_check_in.php`), so that the door can say it and the office does not find the open amount days later (#20509).
