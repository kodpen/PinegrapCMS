---
name: api-customer-affiliate-part
description: Customer.affiliate and GET /customers?affiliate=: how an application sees who applied to the affiliate program and who is in it, when it is null, why no GET /affiliates (#19719)
---

## How does an application see who applied and who is an affiliate?
- `Customer.affiliate` on every Customer answer (`GET /customers`, `GET /customers/{id}`, the writes): `approved`, `affiliate_name`, `affiliate_code`, `commission_rate`, under the names the `Affiliate` object of the approval has. `api_customer_affiliate_present()`, `includes/api/resources/customers.php`; OpenAPI component `CustomerAffiliate`.
- `GET /customers?affiliate=approved` or `affiliate=not_approved` lists them (`api_customer_affiliate_sql()`), with the other filters, the cursor and `include_count`. The id goes to `POST /affiliates/{id}/approve`.
- Before, an application could approve an affiliate and had no way to find one that waits (#19719).

## When is it null?
- While the affiliate program is off, as Edit Contact draws no Affiliate Information then; the filter answers 409 `affiliate_program_off`, as the approval does.
- For a contact that is not approved and has no Affiliate Name, Affiliate Code or commission rate of its own: Edit Contact says "Not an affiliate" of the same one.

## Why "not_approved" and not "waiting"?
- The database keeps no mark of an application: a contact that applied and an affiliate whose Approved switch was turned off look the same, and Edit Contact says "Not approved" of both. The word "waiting" would invite a client to approve everyone listed, the switched-off ones too. The filter's text says so (`commerce/affiliate-switched-off.md`).

## Which commission rate is it?
- Per cent, what the affiliate's orders earn: its own, or the program's default while it has none, by the approval's rule (`api_affiliate_rate()`, `includes/api/resources/commissions.php`). Edit Contact shows the same two.

## Who may read it?
- `customers:read` and the customers row rule: Edit Contact shows the part to everyone who may open the contact, with no further right.
- Reading only: the name, the code and the rate are written on Edit Contact.

## Why no GET /affiliates?
- The commissions routes and the approval already send a client to `GET /customers/{id}` for the affiliate's record, an affiliate is a contact with these columns, and a second list would repeat the row rule, the search and the cursor and add an MCP tool to every tool list.

## Is an application announced?
- Yes, by `affiliate.applied`; the form's automatic approval is `affiliate.approved` (`api-affiliate-events.md`).

## Tested?
- `tests/api_customer_affiliate_test.php`. The select and the filter ran on MariaDB with the installer's contacts table: each value lists the contacts whose part says the same.

Related: docs/memory/api/api-affiliate-approve.md, docs/memory/api/api-user-role-rows.md
