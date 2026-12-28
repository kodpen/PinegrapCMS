---
name: assistant-past-address-mask
description: Contact values in the asker's own talk read from a channel: with a guest the note and the postal address mask (ws_contact_values_address), without one the leave to write them
---

## What keeps an address of the asker's past out of a guest's channel?
- The note to the assistant is the real guard: with a guest among the readers every `read_talk` and `read_card` from a channel, and Claude's two routes (`note` in their answer), says to write no contact value, whether anything was masked or not (`ws_contact_values_read()`).
- The recognition is the second one: `ws_contact_values_past()` puts "…" for an e-mail, a telephone, a bank account and what looks like a postal address in every text of a line or a card (its place label and title too). A file whose name held one is given without its address.

## What is the assistant told of a "…"?
- When a value was taken out, the note also says (`WS_CONTACT_VALUES_LEFT_OUT`) that "…" stands where the site left a value out, that the person did write it where the words are theirs, that the answer says so, and that it is not asked for again there. Every reading of `ws_contact_values_read()` has it; with nothing taken out it is not given.
- Without it two of three answers told the person that they never wrote the number and the address, and one asked for both again where the guest reads (#22394).
- It names no kind, count or length of what was left out. A field that is not given may be an empty one, so the sentence speaks of "…" alone.
- A card may lose its values before that function sees it: a stored proposal told to others (`ws_ai_card_read_for()`), and Pinegrap AI's `read_card`, masked whole before it is cut into parts. Both say so with the key `values_left_out`, which `ws_contact_values_read()` takes out again; it never reaches an assistant.

## How is a postal address known?
- By its look alone, nothing is looked up: `ws_contact_values_address()` (`contact_values_reads.php`), in Turkish, English, German, French and Spanish: street words, door, floor and flat numbers, a post box, a postal code beside a place.
- Architect (2026-12-27): in doubt it cuts. "No: 5" of a table and "Kat 2" of a price list go too; a plain place name, a date and a price stay.
- It is no promise that addresses are masked: a place named without a street word, a number or a code, or a street whose name holds no such word, is not caught. Never tell a user that the site leaves addresses out.
- The lines that must go and must stay stand as a table in `tests/workspace_contact_values_past_test.php`; a new form is added there first.

## What is the assistant told while no guest reads?
- After "Remember", in a channel no guest reads, `ws_talk_channel_told_lines()` says that an e-mail, a telephone or an address the read gives may be written when the person asks for it, and that the memory's rule against repeating one is about the memory alone.
- Without it Pinegrap AI read the whole line and still withheld the values in six of nine answers, "the channel is public" (#22301). Nothing about the read changed.
- The sentence is given only where the request's place is known and nobody outside the team is among its readers (`answers_in`, the place the mask asks too); with a guest, or no place, it is not said at all. A note in a read's own answer, for a guest who came meanwhile, goes before it.

## Where is it not used?
- In any other read, among the team, in the person's own talk, and in a task or a job no guest reads.

Related: assistant-contact-values.md, assistant-talk-channel-consent.md
