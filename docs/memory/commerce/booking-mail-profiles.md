---
name: booking-mail-profiles
description: The four booking e-mails (confirmed, reminder, moved, cancelled) a site is given once: when each profile is made, how it is remembered, the language of its words, how the screens name what goes
module: booking_mail_profiles, booking_messages, design_template_booking, booking_settings
---

## Which booking e-mails is a site given, and when?
- `pg_booking_mail_profile_ensure($action)` makes the campaign profile of one booking action: on, Transactional, plain text, at once, from the site's name and address, its name and words in the site's own language (#20197, Direction 2; the name since PR #23458, [[stored-names-language]]).
- Publish of a template with the booking widget: all four actions.
- A running site: "Booking Rescheduled" and "Booking Cancelled" just before the first such message to a customer with an address (`pg_booking_message_send()`), so that first message goes too. Before, such a site told nobody.
- The reminder never by itself on a running site: Settings › Bookings › Messages has the button "Save and make the reminder e-mail" while Reminders holds hours and no reminder profile exists.

## When is none made?
- The site has a profile of the action, on or off, or once had one: a profile that is made or deleted is remembered in `config_text` `booking_mail_profiles` (a comma list of actions). Off or deleted is the site's choice; only the reminder's button makes one again.
- A live flow mails the person of the event (`pg_booking_flow_mails()`): a profile would be a second mail.
- The site has no e-mail address in its settings: nothing could send it.
- Two saves at one moment: one `GET_LOCK` for all four actions; the second waits, then finds the first one's profile and sends by it.

## In which language does the customer read it?
- The built-in words follow the reader: `pg_booking_mail_words_read()` gives the words of the language spoken now while the stored text is still the built-in one of the site's language or English, also the one without the room's line ([[booking-resources-told]]). A text the site wrote stays as written ([[translation-automatic-mails]]).
- The customer's own move or cancel: the language of their page. A staff member's: the booking's last mail or deposit order (`pg_booking_guest_language()`). The refresh of a waiting mail knows it by its link or its built-in subject.

## Who knows what will go?
- `pg_booking_message_ways_now($event, $row)`: `mail`, `text`, `flow`. A profile that would be made on this change counts; a commercial one only for an opted-in address. `pg_booking_message_ways_made()` reads what was made after it. No second reader: the Workspace card asks the first one too.
- Before a change `pg_booking_message_ahead_text()`, after it `pg_booking_message_told_text()`: e-mail and text, one of them, a flow, or nothing, then with a link to Messages for who may open Settings.
- The customer's page names an e-mail after a move or a cancel only when one was made.
- Text messages stay off until the site turns them on.

Test: `tests/booking_mail_profiles_test.php`.

Related: docs/memory/commerce/booking-messages.md, docs/memory/commerce/booking-untold-customer.md, docs/memory/designer/design-template-booking-mail.md, docs/memory/ui/booking-settings-messages.md
