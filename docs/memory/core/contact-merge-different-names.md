---
name: contact-merge-different-names
description: Contacts, All Duplicate Contacts: "Merge" leaves an address whose contacts have different first names (a family, an office); "Merge Selected" merges them and its question names them (#19096)
module: contacts
---

## Which addresses does "Merge" leave because of the names?
- The whole address, as soon as two of its contacts have different first names. Two contacts of one person and a third of somebody else: none of the three is merged, since the button takes an address as one group and a merge cannot be undone.
- The accounts count too: a second contact with a user account is never merged, but its name shows that the address has more than one person.
- Before, a father, a mother and a daughter who share an address became one contact.

## When are two first names different?
- `pg_contact_merge_names_differ()` (`includes/fn/contacts.php`): when `pg_person_told_apart()` says so ([[contact-of-person]]), and also when each name has a word the other lacks: a whole name typed in the first name field ("Ayşe Yılmaz", "Mehmet Yılmaz").
- No difference: an empty first name, accents, letter case, an initial ("A."), a second name ("Ayşe Nur" and "Ayşe").
- A doubt leaves the address: one name in two scripts ("Olga", "Ольга"), the family name in the first name field on one of two contacts, "Jürgen" and "Juergen", a short form ("Bob", "Robert").

## What does the person see?
- The notice counts these addresses under the reason `names` (`contact-merge-refused.md`) and points to Merge Selected.
- Merge Selected merges what staff tick by hand. Its question is asked of the server (`data-confirm-ask`, `edit_contacts.php`) and names the contacts of each ticked address whose first names differ, and those of each shared phone number ([[contact-duplicates-by-phone]]).
- `merge_contacts()` leaves such an address unless its third argument says that a person ticked the contacts, so a new caller is safe without knowing the rule.

Test: `tests/contact_merge_different_names_test.php`.

Related: docs/memory/core/contact-merge-refused.md, docs/memory/core/contact-of-person.md, docs/memory/core/family-shares-address-hunt.md
