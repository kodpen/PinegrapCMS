---
name: contact-of-person-names
description: How pg_contact_of_person() reads a name when several contacts share an e-mail address: family name first, one name alone, a company, another script, accents left out; when it answers the oldest
module: contact_of_person
---

## Which contact does a name find among those that share an address?
- The one whose name it is, in any usual way of writing it (Hungarian, Japanese and Chinese names begin with the family name; a marketplace leaves the accents out). When no name fits, or it fits two different people, the answer is the account's own contact, else the oldest: never a guess.

Related: docs/memory/core/contact-of-person.md, docs/memory/core/contact-of-address.md
