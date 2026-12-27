---
name: assistant-past-address-mask
description: The asker's own earlier talk read from a channel while a guest reads: the note to the assistant that is the real guard, and the postal address mask that goes by the look (ws_contact_values_address)
---

## What keeps an address of the asker's past out of a guest's channel?
- The note to the assistant is the real guard: with a guest among the readers every `read_talk` and `read_card` from a channel, and Claude's two routes (`note` in their answer), says to write no contact value, whether anything was masked or not (`ws_contact_values_read()`).
- The recognition is the second one: `ws_contact_values_past()` puts "…" for an e-mail, a telephone, a bank account and what looks like a postal address in every text of a line or a card (its place label and title too). A file whose name held one is given without its address.

## How is a postal address known?
- By its look alone, nothing is looked up: `ws_contact_values_address()` (`contact_values_reads.php`), in Turkish, English, German, French and Spanish: street words, door, floor and flat numbers, a post box, a postal code beside a place.
- Architect (2026-12-27): in doubt it cuts. "No: 5" of a table and "Kat 2" of a price list go too; a plain place name, a date and a price stay.
- It is no promise that addresses are masked: a place named without a street word, a number or a code, or a street whose name holds no such word, is not caught. Never tell a user that the site leaves addresses out.
- The lines that must go and must stay stand as a table in `tests/workspace_contact_values_past_test.php`; a new form is added there first.

## Where is it not used?
- In any other read, among the team, in the person's own talk, and in a task or a job no guest reads.

Related: assistant-contact-values.md, assistant-talk-channel-consent.md
