---
name: comment-email-subject-names-record
description: The e-mail about a new answer or comment names its record in the subject and the text, in every shipped design template; what a member's title may hold and where it is cut (#19364)
module: comment_mail_subject
---

## How does the e-mail name what it is about?
- Subject: the template's sentence, then the record's field: `pg_comment_mail_subject(lang('New comment on the blog'), 'title')` gives `New comment on the blog[[: ^^title^^]]`. The sentence stays one key of its own; the colon is written as the language does ("{var:1}: {var:2}", French with a space before it).
- Text: `pg_sw_part_comment_mail_about()`, one bold line over the comment, bound to `__comments_item_name` and left out when empty.
- Before, somebody who followed forty topics got forty e-mails with one subject and had to open each to learn its topic.
- A site already made from a template keeps its stored pages and subjects; it can write `[[: ^^title^^]]` into "E-mail subject" itself.

## Which field names a record?
- Its title or name; for a request the thing asked for (service, tour, room, course). A field that may be empty has a second one, always answered: `'company', 'reference_code'`.
- What tells of health or a legal matter stays out of a subject, which a locked phone shows: a clinic's and a pharmacy's request is named by its day, a law consultation and a question to the pharmacist by the reference code.
- A lesson of the Courses template has page comments: its title is in the stored subject.

## What does `__comments_item_name` give in an e-mail?
- `pg_comment_mail_item_name()`: a product, group or event by its name; a record by the field its page's comment subject names, else by the title its record page gives it; a page by its title. On the page itself it stays '' for a record or page ([[comments-widget-item-threads]]).

## What may a member type as a title?
- A bare date field is written as the e-mail's text writes it, in the subject and the name: `pg_comment_mail_subject_dated()` at sending, so a stored subject too (#23280). Before, the subject said 10/1/2027 and the text 10.01.2027.
- `pg_comment_mail_line()` makes one line: line breaks, tabs and control characters are a space, marks that turn the text's direction (U+202A-202E, U+2066-2069) go. Quotes, `<`, `^^` and `[[` stay as typed and are never read as a field ([[mail-merge-values-once]]).
- One rule for the length: the whole subject, and the name in the text, are at most 150 characters (`PG_COMMENT_MAIL_LINE_MAX`), cut after the last whole word with "…". A single word longer than that is cut between characters, never inside an emoji. This holds for a site's own subject too. PCRE's `\X` is not used: 10.42 takes a run of emoji for one character.
- A title of blanks alone leaves the sentence without its colon.

## What does the staff's e-mail about a comment name?
- `pg_comment_admin_mail_subject()` and `_about()`, used by `add_comment.php` and `send_comment_email_to_administrators()`. With no subject set on the page: the sentence, then a record's reference code ("A message has been added and published: WI3VX0BU2Z"), else the product's or page's name; the text has "About: Door repair (WI3VX0BU2Z)" in every case.
- A record's name stays out of that subject for the reason above. Until #23097 every request's message came with one and the same subject and the text named no request.

## Which tests cover it?
- `tests/comment_mail_subject_test.php`: the line, and every template's comment pages (the field is in the form, the last one required, the e-mail's card names it, the sentences in four languages).

Related: [[comments-watcher-mail]], [[comment-email-pages-system-region]], [[design-template-social-true-texts]]
