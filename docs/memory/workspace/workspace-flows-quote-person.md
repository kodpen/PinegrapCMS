---
name: workspace-flows-quote-person
description: A flow's e-mail, SMS and WhatsApp box writing to an ERP sales quote's customer: address and phone, the owner's right, marketing only with a contact's yes, language
---

## Whom does a box write to in a run about a sales quote?
- `ws_flow_quote_person()` (`includes/workspace/flow_quote_person.php`, loaded only by the `erp_quote` branches, #21395): the address is the one the quote's "Send to the customer" e-mail starts with (`erp_quote_mail_defaults()`), the phone the one its paper prints (`erp_quote_document_source()`). Never a second reading of the account, so an account that gets several people changes there alone.
- No address (or phone): the box ends done with `sent` 0 and the run says why.
- Only a sales quote. A purchase order, an invoice and every other ERP document have no person here.

## Which right does the flow's owner need?
- To open the quote: `erp` of `ws_change_viewer_for_id()`, asked at each send after `ws_person_ask_again()`, so a role lowered during the job is seen. `ws_rights_for_id()` answers only the Workspace's rights and never carries `erp`: reading it there refused every owner.
- Staff hold the ERP by role, and a role-3 member's flow may not hold these boxes at all. So the refusal is met when the ERP is switched off or the owner's role is lowered.

## Marketing?
- An account with no contact, or not known to be its contact's (`pg_contact_of_account()`), gets information only: a yes is kept with a contact (`ws_flow_quote_marketing_line()`). With a contact the usual consent rules decide: `ws_flow_mail_marketing_refusal()`, `pg_sms_marketing_permission()`.
- `pg_sms_marketing_permission()` takes the bare digits. Asked with a leading +, it finds no contact and reports no consent.

## In which language?
- The box's own text is sent as written, values as for the other kinds. What the software adds (unsubscribe line, the marketing SMS's label, a page's own words) is in the account's language (`erp_account_language()`), as the quote's own e-mail; the site's when none is set or the site does not serve it. `ws_flow_mail_in_language()`.

## Try?
- Says what the run says, the consent refusal of a WhatsApp message included (`ws_step_whatsapp_refusal_said()`). Tests: `tests/workspace_flow_quote_person_test.php`.

## Which ready setups use it?
- Quick setup: `quote_thanks` (`flow_recipes/carts.php`). Template: `quote_two_ways` ("A quote asks for a change", `workspace-flows-template-quote-change.md`).
