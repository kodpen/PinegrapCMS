---
name: one-notice-five-ways-hunt
description: Bug hunt of one piece of news on its five ways to a person (bell, e-mail, push, SMS, daily digest), 2026-12-23: the table of ten kinds, what was fixed, what read clean, what was left
---

## Which way does each kind of news take to a member of staff?

| News | Bell | Push | E-mail | Digest |
|---|---|---|---|---|
| New order | who manages orders | yes | the product's Order Receipt BCC only | while it waits for payment or shipping |
| Submitted form | who may open it | yes | the form's administrator address | while unread |
| Mention | the person | yes, after a minute while they look at the Workspace | no | no |
| Task due | its people, else its creator | yes | yes | due today, overdue |
| Approval that waits | who is asked | yes | only somebody outside the team | yes |
| Customer's e-mail or SMS | the conversation's holder, else the people of the box | yes, once an hour a conversation while nobody holds it | no | unanswered ones |
| Customer's WhatsApp message | as an e-mail; without a conversation who may open the contact | yes, as an e-mail; once an hour while unread | no | no |
| Return asked | who manages orders | yes | no | no |
| Booking | nobody (#19190) | no | no | no |
| Sold out, low stock | order right; ERP right | low stock only | no | yes |
| Payment with a problem | operations alert, manager and above | Site Settings switch | Site Settings switch | no |
| Guest's message | the room's members | yes, once an hour until the room is read | no | no |

- SMS: no kind of news goes to staff by SMS; a flow's SMS box can send one.

## What was fixed? (all in the push way, `device-notifications.md`)
- A chat message's wake-up drew three old bell rows, never the message, once three rows were unread.
- With two devices, the one whose push service was down lost the news when the other got it.
- A push subscription the browser renewed never reached the site: the worker sent no form token and was refused, so the device went silent.
- A banner swiped away came back with every later one.
- An operations alert or the overdue digest with its device notice off was drawn by the wake-up of an order.
- Runs of the queue at the same moment each woke the device: one order, four banners.
- A tapped banner left its bell row unread on every other device.
- At a shared computer "Notifications on this device" read on for a colleague, whose news never came.

## What read clean?
- A right taken away before the send: not woken. A switched-off account: no push, no reminder e-mail; its task's reminder goes to the creator.
- Links opened signed out come back to the record after signing in, on a phone too.
- Read in the bell is read in the Workspace and back; a queued banner of a line read meanwhile is dropped.
- Bell, banner and e-mail take their words from the same record at reading time; quiet hours hold the Workspace's lines.

## What was left?
- An order, a return or a comment opened from its list stays unread in the bell (#19192).
- The reminder e-mail's date in the site's format: #19060.
- `GET /push/config` of the API still answers `known` for any person's endpoint: `account.php` was held.
- Not tried: a real phone and push service, a real SMS or mail provider.

Related: docs/memory/ui/device-notifications.md, docs/memory/workspace/notifications-hunt.md, docs/memory/workspace/quiet-hours-hunt.md
