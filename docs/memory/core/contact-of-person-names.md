---
name: contact-of-person-names
description: How pg_contact_of_person() reads a name when several contacts share an e-mail address: family name first, one name alone, a company, another script, accents left out; when it answers the oldest
module: contact_of_person
---

## Which contact does a name find among those that share an address?
- The one it fits best (`pg_contact_of_person_fit()`, #19669), best first: the same words; the same words turned or with other spaces; the same first and last word with nothing different between them; two words or more, all in the other name; a first name alone.
- When no name fits: the account's own contact, else the oldest. A part of a name (the last three) that fits two different people counts as no fit: "Ana" beside Ana García and Ana Ruiz is nobody.
- Of two that fit as well, the account's own.

## What does each kind of name find?
- Family name first ("Nagy László", "山田太郎" without a space, "Doe, Jane"): the contact with that given and last name. A contact in the order as written goes before a turned one ("Ali Can" and "Can Ali").
- Another middle name is another person ("Nguyễn Văn An", "Nguyễn Thị An"); a missing one or its initial is not.
- One name alone: the only contact with that first name. A last name alone is the whole family's and finds nobody, nor does an initial ("J. Doe").
- Letters left out: "Ayse", "Erdos", "Muller" and "Mueller", "OBrien", Greek capitals without accents, Russian е for ё. "Michal" and "Michael" stay two names: only a real ü, ö, ä, ø or å is read as two letters.
- Another script ("Мария" for "Maria"): not read across, the oldest.
- A company in the person's place: the contact that has only that company as its name. Somebody who works there is not it: several may.
- `pg_person_name_words()` uses `Normalizer` where the server has `intl`; without it a list of European letters does the same, and Vietnamese or Arabic marks must be written alike.

## Which records changed with it?
- Edit Booking's "Customer card", a marketplace order (its person, else its company) and a new mail conversation (the sender's name, only when the address passed authentication).
- Orders and conversations made before keep the contact they were given: nothing tells a wrong tie from one a person made. A booking stores none, so its card is right at once.
- A buyer or sender whose name fits nobody still lands on the oldest contact; no contact is made for them.

Test: `tests/contact_of_person_test.php`.

Related: docs/memory/core/contact-of-person.md, docs/memory/core/contact-of-address.md
