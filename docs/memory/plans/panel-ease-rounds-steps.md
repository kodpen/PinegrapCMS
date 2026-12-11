---
name: panel-ease-rounds-steps
description: Steps ER1-ER12 of the plan panel-ease-rounds (claim as [plan:panel-ease-rounds] <step>): one screen a step with the job its round uses it for, and the close-out
---

## Which steps?
ER1 to ER11 run side by side: each has its own files. What every round does and never does: `panel-ease-rounds.md`. Each is a screen step.

- ER1 (M) Product, `product_builder.php`. Job: add a T-shirt in three sizes with a price, a picture and stock, then find where its barcode goes. Start: what sells the product first (name, price, tax, pictures, description); options and stock; catalogue and search; "Feeds and barcode" for today's "RSS Feed" card; what happens after the sale (membership, access, gift card e-mail, receipt messages) in place of "Advanced Settings".

- ER2 (M) Page, `includes/forms/page_form.php` with `add_page.php` and `edit_page.php`. Job: add a plain page, then a page of a type that has options. The 40 types become a choice a person can read (grouped, with one line each); only the chosen type's options are in the page. The card "Main Informations" is named by what it holds.

- ER3 (M) Contact, `includes/forms/contact_form.php`. Job: add a customer with a phone, an address and two groups. Name and reach first; work and home as two groups, the rarely used fields folded; the groups a list that can be searched; card names without "New Contact's".

- ER4 (M) User, `includes/forms/user_form.php`. Job: add a colleague who may see orders and nothing else. The rights grouped under names that say what each lets the person do; a line that says in words what the chosen role and rights add up to.

- ER5 (M) Shipping method, `includes/forms/shipping_method_form.php`. Job: add a courier with a flat price, free over an amount, not on Sundays. What it is called and costs first; when it runs; where it goes; the rest under "Advanced".

- ER6 (M) Product group, `add_product_group.php` and `edit_product_group.php`. Job: make a group and put five products in it. "Products to Include" becomes a list that is searched and shows what is chosen.

- ER7 (S) Campaign, `includes/forms/email_campaign_form.php` with `add_email_campaign.php`. Job: send a message to one contact group tomorrow morning. Card names and the purpose choice in plain words.

- ER8 (M) Site Settings › Accounting, `settings_accounting.php`. Job: set a shop up to issue invoices by itself. Every help text over one line goes behind "How does this work?"; a row's state line says what is on.

- ER9 (S) Marketplaces settings, `marketplace_settings.php`. Job: connect one marketplace and switch its orders on. The same for its help texts.

- ER10 (S) Featured & New Items, `edit_featured_and_new_items.php`. Job: put three products on the featured list. The screen draws a field for every product today.

- ER11 (S) The card name "Main Informations" on the file and theme screens (`create_file.php`, `edit_file.php`, `edit_design_file.php`, `edit_theme_file.php`): each card named by what it holds.

- ER12 (S) Close-out, after the others: the rounds' lasting rules into `ui/`, the list of what they left handed to the architect for the second round, this plan deleted. No changelog line: the open version's `[FIX]` line covers it.

Related: docs/memory/plans/panel-ease-rounds.md
