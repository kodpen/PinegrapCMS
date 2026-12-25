---
name: design-template-all-templates-rules
description: What one test holds in every shipped design template: the confirm link in the welcome e-mail, My Tickets, a comment's photo, real gift cards
module: designer
---

## What does the test over all templates hold?
- `tests/design_template_all_templates_test.php` loads every file of `includes/design_templates/`, so a new template is read without being named. Craft Brewery alone is left out (`_tpl_all_ids()`) until it carries these parts; the change that adds them ends that exception, in `tests/design_templates_account_emails_test.php` too.
- Welcome e-mail (Account E-mail widget): a link bound to `__confirm_address_url`, in an element shown while `can_confirm_address`, after the sign-in button, with the words of the widget's starter layout ([[confirm-my-address]]).
- My Account of a template with a `gives_tickets` product: the `tickets` section with its heading under `has_tickets`, above My Orders ([[account-tickets-requests-open-blocks]]).
- Every Comments thread outside an e-mail (reviews, questions, blog, bookings, tickets): the photo node, shown while `comment_has_image`, `__comment_file_url`, 160px at most, because the widget's own layout draws it on any thread; an e-mail card names the file ([[product-review-photos]]).
- A product called a gift card has `'gift_card'`: Gift Card on, not taxed, not shipped, the code in the e-mail that goes out when the order completes. No text says that a person writes the code. A voucher for a service (Hotel, Restaurant, Bike Shop) is not one: a person arranges it, and its text says so.

## How do the texts say that the members' pages open?
- In the account the term was bought with, or with the member number from the shop's e-mail. The buyer's address alone opens nothing: the days of an order without an account wait on the order's contact (seen in the Craft Brewery template, #20582).

Installed sites keep their pages: a template is copied at the install.

Related: docs/memory/designer/design-template-brief.md, docs/memory/designer/account-email-pages.md
