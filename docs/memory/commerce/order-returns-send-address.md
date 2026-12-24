---
name: order-returns-send-address
description: Send it to: the address a buyer of an approved return without a carrier or code reads, the approval form sentence, the note asked for when the site has no address
module: returns
---

## Where does a buyer read where to send the goods?
- An approved return with neither a carrier nor a return code (a return label writes its code there too) says "Send it to:" and an address, in the decision mail (`pg_return_decision_mail_body()`) and on the order page (`pg_return_how()`: the list, the designed order view's `__return_how`, the classic order view). With a carrier or a code the sentence names those, as before. The rule is `pg_return_needs_address()`; the form's script repeats it.
- Symptom: the buyer read only "You can send the goods back now", with no place to send them to.

## Which address is told?
- `pg_return_send_address()`: the default stock location's name and address when it has an address, else the organization's name and address of Site Settings. An organization without a street line has no address: a city or a country alone is nowhere to send a parcel.
- It is read when the text is made: the mail keeps the address of that day, the order page shows today's.

## What does whoever approves see?
- Under the carrier and code of **Answer the Request** (`view_return.php`), while both are empty: the address the customer will be told, so the note is needed only for what differs.

## What when the site has no address?
- An approval without a carrier, a code and a note is refused by `pg_return_staff_move()` (code `note_required`), so the screen, the API (`POST /returns/{id}`, 422 on `note`, a rehearsal too) and a change applied in the Workspace answer alike. **Approve Selected** leaves such a request as it is and names it in its errors.
- With a note, the mail and the order page show the note and no empty "Send it to".

## Why this way?
- Architect (2026-12-24): the stock location's address first, because goods come back there and buyers who pick up already read it; a note is required only where there is nothing to tell; no setting and no column.

## Tests?
- `tests/returns_send_address_test.php`.
