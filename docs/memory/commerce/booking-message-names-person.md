---
name: booking-message-names-person
description: Two people booked under one e-mail address or phone number (a parent, two children): the built-in booking texts name whose visit it is, only then; a text the owner wrote is never touched
module: booking_messages
---

## When does a built-in booking text name the person?
- Architect (2026-12-24): only when the same address or number has another booking ahead under another name. Otherwise the text stays as it is to the letter, and a text the owner wrote is never touched.
- Symptom before: a parent of two children got two reminders that differed by the time alone.

## Which texts, and how is it written?
- After the service, in brackets: "Checkup (Ayşe Yılmaz)", in a text message with the room after it ([[booking-resources-told]]). No translation key of its own, so it is the same in every language.
- The four built-in SMS texts (confirmed, reminder, moved or handed over, cancelled): `built_in` values of `pg_sms_message_text()`, read only while the event's own text is empty.
- The subject of the confirmation mail Publish makes (`pg_booking_mail_subject()`), known by its wording in any shipped language. Its body greets the person already.
- The title (SUMMARY) of the .ics, attached and downloaded; UID and SEQUENCE stay.
- The booking's own page (`booking_manage.php`), in the Service row, and My Account's bookings (#23053): there each of a member's bookings names whom it is for once they are in more than one name, past ones too, whatever address they carry (`pg_booking_customer_persons()`). Before, a parent changed or cancelled the wrong child's lesson.
- A new request tells the customer nothing; no WhatsApp template is sent for bookings; the staff's bell line names the customer already.

## What is "another booking ahead"?
- `pg_booking_message_person()`: starts after now, `requested` or `confirmed`, the same address or the same number however written. One query a message, over `idx_start` (`phone` has no index); 1,000 reminders among 5,000 bookings ahead take about 3 s for it.
- It is asked when the message is written, and for a waiting mail again at the send (`campaign_present_text.php`): a second child booked or cancelled meanwhile counts. A text message keeps what it was queued with.

## When are two names one person?
- `pg_booking_names_differ()`: letter case, Turkish İ/ı, accents, word order, an initial, a middle name left out, a first or last name alone. A booking without a name is nobody else.

## Why is the name cleaned first?
- `pg_booking_person_text()`: the form is open to anybody and the text goes to the number typed there. Only letters, marks and up to three digits in a row stay, "evil.com" becomes "evil. com", 40 characters at most.

## What does it cost?
- About 14 more characters. A letter outside the GSM alphabet (ş, ı, ğ) turns a German or Spanish text to UCS-2, so 2 parts become 4; French and Turkish texts are UCS-2 already.

## In which language is a built-in SMS?
- The reader's page language, else the site's (`pg_site_lang(…, true)`), also when a member of staff with another panel language moves or cancels.

Test: `booking_message_person_test.php`.

Related: docs/memory/commerce/booking-messages.md, docs/memory/commerce/booking-calendar-uid.md
