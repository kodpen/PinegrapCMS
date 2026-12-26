---
name: volunteer-message-reach
description: Which channels reach a volunteer: the number the SMS provider can text, SMS or WhatsApp not set up, the fall to e-mail, what the volunteer's page and Set-up promise
module: volunteer_messages
---

## What happens when the SMS provider does not text a volunteer's number?
- The call or reminder goes by the volunteer's next channel the programme allows, the e-mail as a rule (#21249). `pg_sms_reachable()` answers before the queue: a message queued to a number the provider refuses is found refused only by the general job, too late for the next channel. Before, such a volunteer (Netgsm and a number abroad) was counted as told and heard nothing.
- The same with SMS switched off or no provider set up.
- A programme that allows only SMS tells nobody it cannot text: its choice of channels is kept, and Set-up says why SMS does not go.

## Which function answers?
- `pg_volunteer_person_channels($person, $allowed, $provider)`: the channels that reach one volunteer, in the order tried. The provider is asked once for a batch (`pg_volunteer_sms_provider()`).
- `pg_volunteer_channel_refusals($channels, $kinds)`: why the site sends nothing by a channel, whoever it is for (`pg_sms_site_refusal()`, `pg_whatsapp_messages_refusal()`). `pg_volunteer_calls_sendable()`: the channels left for a call.
- The send itself does not filter WhatsApp: a refusal at its queue falls on to the next channel and is logged.

## Who is counted as asked?
- "Call volunteers" and the job ask and count only whom a sendable channel reaches (`pg_volunteer_shift_call_ids()`). The others are not marked called, so they are asked once an address, a number or the channel is there.

## What do the screens promise?
- The volunteer's page and My Account offer only the channels a call can reach them by (`call_channels` of `pg_volunteer_self_view()`); with none, no Shift calls switch. With one there is no list and no channel is posted, so the choice stored comes back into use when its channel does.
- Set-up, Calls and reminders: a channel the site cannot send by says why under its box, with a link to its settings, and is left out of the row's line. The box stays usable.
- The API and MCP give the programme's `call_channels` as set, no promise about a person.

## What goes by e-mail alone?
- The welcome, the waitlist, swap and document notices.

## How was it checked?
- `tests/volunteer_message_reach_test.php` runs the send in a process of its own with the real SMS module and an SQLite queue. On a sandbox the job's calls and reminders ran with a stand-in Netgsm account and WhatsApp template; nothing was sent to a provider.
- The volunteer's page asks the site's settings: 13 to 20 queries for its view where there were 10 or 11, the same with 2 or 42 shifts.

Related: docs/memory/core/volunteer-messages.md, docs/memory/platform/sms-provider-layer.md, docs/memory/commerce/walk-in-queue-notices.md
