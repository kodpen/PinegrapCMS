---
name: shipment-mail-recipient-names
description: The mail-merge field recipient_names of the "Order Shipped" and "Order Delivered" e-mails: whose parcel an e-mail speaks of, when it is empty, which addresses count, which name is written
module: shipping, install_first_day
---

## Whose parcel does an "Order Shipped" or "Order Delivered" e-mail speak of?
- `^^recipient_names^^` names the recipients of the addresses that e-mail is about, only when the order goes to more than one address. With one address it is there and empty, so `[[...^^recipient_names^^...||...]]` takes its else part.
- Why: a company that sends one order to thirty people got thirty e-mails with one subject, apart only by the tracking number (#19432).
- Owner's choice A of #19432: the field, and a line with it in the text a new installation gets; texts already on a site stay as they are.

## Which addresses count as "more than one"?
- The mail's own addresses always count; another address of the order counts when a line of it has units that were not refunded before sending (`pg_shipment_sent_addresses()` over `pg_orders_units_to_send()`: ordered above refunded). Sent already or still waiting, both count; a pickup address too.
- An address whose lines were all refunded before sending, or that holds no line or no quantity, does not count: with only one address left the field is empty.
- An e-mail about several addresses at once needs no such look: it names all of them, in the order of the order page (`ship_tos.id`), joined with ", ", none cut off in the body.
- Every sender goes through `pg_shipment_mail_fields($ship_to_ids)`, so the order screen, ShipWorks, the API, the shipping screen and a Workspace approval name alike.

## Which name is written?
- `pg_shipment_recipient_name()`: first and last name as typed, else the company, else the "ship to" name ("Mum"). Two people of one name stay two; an address with none of the three adds nothing.
- "myself" is stored in the buyer's language and written as stored, only when neither a person nor a company was typed.
- Line breaks, tabs and control characters become one space, so nothing gets into a header; `replace_variables()` escapes it for HTML.
- `email_campaigns.subject` holds 255 characters: a subject that uses the field for thirty recipients is cut there, the body is not.

## Where is it offered, and where not?
- New installation's "Order Shipped" text: "For: …" on its own line (`new-site-shipping-mail.md`). A new installation gets no "Order Delivered" text, so there is no line to add.
- Add / Edit Campaign Profile lists the six fields under Action for Order Shipped and Order Delivered (`pg_email_campaign_profile_shipment_fields()`, row `#shipment_fields_row`, shown by `change_email_campaign_profile_action()`).
- Not in `pg_shipment_event_values()`, so not in the webhook or a flow's start box. "Turn into a flow" leaves a profile that uses the field as it is ("No value of its start fills ^^recipient_names^^."), so a new installation's untouched "Order Shipped" profile too.
- Tests: `tests/shipment_recipient_names_test.php`, `tests/shipping_test.php`, `tests/install_first_day_test.php`.
