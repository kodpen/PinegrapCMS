---
name: workspace-channel-customer-contact-groups
description: A channel's customer saved from the panel: the user role names only a contact in its contact groups (ws_channel_customer_refusal()), as the API asks; the flows' lead step is left out (#14244, PR #14262)
---

## What is refused?
- A person with the user role (3) saving a channel about a contact outside their contact groups (`ws_viewer_contacts_open()`) is refused with "That contact could not be found.", as `ws_api_channel_customer_write()` refuses it over the API (`workspace-api-channel-customer.md`).
- A contact the channel already has may stay (`ws_channel_customer_of()`); other kinds and a clear are not asked.

## Where is it asked?
- `ws_channel_customer_refusal()` in `includes/workspace/channels.php`, after `ws_customer_input()`.
- Channel settings (Customer field): always, in `ws_channel_update()`.
- New channel and a note made a channel: `ws_channel_create()` asks only when its data carries `'contact_groups' => true`, which the `ws_channel_create` and `ws_note_channel` panel actions send.

## Why not in ws_customer_input() or always in ws_channel_create()?
- The lead step of flows (`ws_scheduled_lead()` in `scheduled.php`) opens its channel through `ws_channel_create()` as the flow's owner and sends no flag. Whether a role-3 owner's lead flow may open a channel for a contact outside their groups is an open behaviour question; it stays as it was.

## What was the symptom?
- Before PR #14262 (issue #14244) the picker offered only open contacts, but the save took any contact id: a hand-made request made a channel about a contact the user could not see.
