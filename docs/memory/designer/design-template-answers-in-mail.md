---
name: design-template-answers-in-mail
description: Where the answers of a design template's form are read: the staff e-mail and the signed-in detail screen both; which kinds of answer an e-mail never carries, and what it says instead
---

## Where does an answer of a template's form stand?
- In both places: the staff e-mail (the form's `notify_page_id`) and the detail screen (the `submitter_only` record view of the form). An answer in one place alone was lost for whoever reads the other (#20520, PR #20535).
- `tests/design_template_answers_in_mail_test.php` walks every template's forms. A field in one place alone fails, unless a list of the test names it with its reason.
- Agreement boxes (consent, legal age, rights) are no answers and are left out by their kind.

## Which answers does no e-mail hold?
- Health (illness, medicines, allergies, the reason of a visit to a doctor), a date of birth, a document number (an insurance policy, a prescription) with the insurer, a paper that proves an address (Library), a bank detail. A mailbox is copied, forwarded and kept.
- The staff e-mail prints "Answered, see the record" beside the field's name; the sender's copy, a mailbox too, prints "Your answer has reached us". An empty field prints no line.
- They stand in full on the detail screen, which the staff e-mail links to (`{{page:…}}?r=^^reference_code^^`). A new field of these kinds fails the test until it is on the withheld list; a field that only sounds like one goes on the harmless list with its reason.
- What a team prepares for the day (a meal choice, a ramp, a seat) stays in the e-mail.
- A free-text note or message stays in the e-mail, whatever its sender writes there, unless its label asks for one of these kinds (Restaurant's "Allergies and wishes"); whether a note should leave the e-mail is open.

## How is the withheld line written?
- `$mail_answered($label, $field, $word)` beside the template's mail helpers: the word is bound with `show_if` (`not_empty`) to the field, never to its value, so neither the answer nor a file's name is in the e-mail's HTML.

## How is a file shown?
- The detail screen links it: `href` bound to the field, `text` to `<field>__file_name`. The e-mail prints the name alone and links nothing; the record is where it opens.
- The Gym's health note is a file and is not named in the e-mail either. The Veterinary's `records` are an animal's papers, named like any file.

## Which forms have an answer in one place only?
- Article texts of Forum, Magazine and News: the e-mail names the title, the text is read on its page.
- Six forms have no detail screen: Cafe careers, Forum new topic, Museum volunteer, News tips, School visit, Sports Club sponsor enquiry. Their whole answer is in the staff e-mail and in the panel's submitted forms.

## What does a running site get?
- Nothing by itself: its e-mail and screen are its own pages. New sites and an updated template carry this. No switch on a form field withholds an answer of a site's own form.
