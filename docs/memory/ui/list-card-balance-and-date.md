---
name: list-card-balance-and-date
description: What a phone card (390 px) says first: an ERP account its balance and who owes whom, a submitted form its date; the default column order behind it; a saved column order stays
module: erp_account_list, submitted_form_list
---

## What does the card of an ERP account say?
- Name, Type, Balance, Direction ("owes you" / "you owe", with "Over limit"), City; then the tax number and Contact. Before, the card held Type, Contact, the tax number and City: the balance was only in the details sheet, and two of the four are empty on many accounts.

## What does the card of a submitted form say?
- Custom Form, Submitted, Status, Reference Code, Contact; then User, Form Editor and Last Modified. Before, the date was the sixth column and never on a card, and Contact and User are empty for a visitor's form.

## Is the order of the desktop table another one?
- No. A list has one default order (`cardColumns()` in `assets/js/pg_list_table.js` takes the first four shown columns of it), so the card is changed by changing the list's column array.
- A person's own order and hidden columns are kept in the browser and win over the default (`columnsView()`): a changed default never rewrites them.

Related: docs/memory/ui/list-table-phone.md
