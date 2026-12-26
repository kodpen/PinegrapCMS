---
name: order-returns-send-address
description: Send it to: the address a buyer of an approved return without a return code reads, the approval form sentence, the note asked for when the site has no address
module: returns
---

## Where does a buyer read where to send the goods?
- An approved return without a return code (a return label writes its code there too), with a carrier's name or not, says "Send it to:" and an address, in the decision mail (`pg_return_decision_mail_body()`) and on the order page (`pg_return_how()`: the list, the designed order view's `__return_how`, the classic order view). With a code the sentence names the code, as before.
- Who pays for it follows ([[shop-return-shipping-payer]]). The address rule is `pg_return_needs_address()`; the form's script repeats it.
- The address ends with a full stop of its own (`pg_return_address_text()`), none added after one it already ends with. Symptom: "Send it to: Main warehouse, 12 Harbour road You pay nothing for sending the goods back." on the order page (#20977).
- Symptom: the buyer read only "You can send the goods back now", with no place to send them to.

## Which address is told?
- `pg_return_send_address()`: the default stock location's name and address when it has an address, else the organization's name and address of Site Settings. An organization without a street line has no address: a city or a country alone is nowhere to send a parcel.
- The sample street line an installation wrote ("1234 Any Street", in Turkish "1234 bir mahalle ve sokak") counts as none: `pg_return_sample_address_line()`.
- It is read when the text is made: the mail keeps the address of that day, the order page shows today's.

## What when the parcel came back uncollected?
- Every parcel of the delivery is returned (`pg_return_came_back()`): the mail and the order page say there is nothing to send, no carrier, code or address, and the approval needs no note.

## What does whoever approves see?
- Under the carrier and code of **Answer the Request** (`view_return.php`), while there is no code: the address the customer will be told, so the note is needed only for what differs.

## What when the site has no address?
- An approval without a carrier, a code and a note is refused by `pg_return_staff_move()` (code `note_required`), so the screen, the API (`POST /returns/{id}`, 422 on `note`, a rehearsal too) and a change applied in the Workspace answer alike. **Approve Selected** leaves such a request as it is and names it in its errors.
- A carrier's name alone is enough to approve there: the mail names the carrier and no address.
- With a note, the mail and the order page show the note and no empty "Send it to".

## Why this way?
- Architect (2026-12-24): the stock location's address first, because goods come back there and buyers who pick up already read it; a carrier's name does not say where to, so the address is told beside it; a note is required only where there is nothing to tell; the sample address of a new site is no address; no setting and no column.

## Tests?
- `tests/returns_send_address_test.php`.
