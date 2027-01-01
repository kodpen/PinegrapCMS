@@text
The editor has three more system widgets, **Comments**, **Google Reviews** and **Order Form**, and ready layouts to start any widget from. Add a system widget ==> This section holds the system widgets that are not on the [first page](/visual-page-editor#widgets-types), and the ready layouts any widget can start from. Add a system widget
without a label it is not drawn. When orders can ship ==> without a label it is not drawn. **Order by a list of codes** adds a box under the form for regular buyers: they paste one code and quantity a line, see what was understood, and put it all into the cart. It finds every product they may buy, also outside the form's group. When orders can ship
@@part-after widgets-more-order-form
### The checkout in steps {#widgets-more-checkout}

Express Order does it all on one page. If you would rather ask for one thing at a time, build four pages and put one widget on each. They post to the same checkout as the classic pages of these names, with the same prices, methods and rules.

| Widget | What it asks, and its settings |
| --- | --- |
| **Shipping Address and Arrival** | The address of one recipient and the requested arrival date. **Next page** is the shipping method page. **Address type** draws the residential or business choice and requires it; **Address type help page** links an explanation. Choose this page as the cart's **Next Page (with shipping)**. |
| **Shipping Method** | The methods that can bring this recipient's items to the address by the date they asked for, with their costs. **Next page** is the billing page. |
| **Billing Information** | Billing address, e-mail and phone. **PO number** draws a purchase order box, and two **Custom field** rows add boxes of your own. Leave a custom field's label empty and it is not drawn. **Next page** is the order preview. Choose this page as the cart's **Next Page (without shipping)**. |
| **Order Preview** | Recipients, items, totals and billing details once more, the payment method and the button that places the order. **Next page** is the receipt. **Terms page** adds a box the customer has to tick, **Security code help** links a page about the card's code, **Order receipt e-mail** is a page sent to the billing address, and **Offline payment** works as in [Express Order](/visual-page-editor#widgets-express-order). |

Leave a next page on **— The page's own setting —** and it follows what is saved on the page, which is what you want on a classic page you converted. An order with several recipients passes the two shipping pages once for each of them. Opened by hand, without a recipient, those two show only the block made for that case.

### Favourites {#widgets-more-favourites}

The page behind the hearts in your catalog: the products a visitor saved, newest first. A member sees the list of their account. Someone who is not signed in has a list in their browser, and it moves to the account when they sign in. Bind a button on the card to **Add to Cart** or to **Remove from Favourites**.

Settings: **Products to list**, **Sign-in page** and **Shop page**, the page an empty list points to. The heart itself is described under [Commerce](/commerce#products-storefront).

### Account E-mail {#widgets-more-account-email}

Two of the e-mails members get first can look like your site: the welcome and the password reset. Make an [e-mail page](/visual-page-editor#email-pages), put this widget on it and bind the member's name, the site's name and the links. Then choose the page where the e-mail starts:

- **Welcome e-mail**, in a Registration Entrance or Membership Entrance widget. With nothing chosen, no welcome e-mail goes out.
- **Password reset e-mail**, in a Forgot Password widget. The page needs a link bound to **Reset Password**; without one, or while the page is still a draft, the built-in text e-mail is sent, so nobody is left without a link.

The values are filled in when the e-mail is sent. If a visitor opens the page itself, they see them empty.

### Folder View and Photo Gallery {#widgets-more-folders}

**Folder View** lists what is in the page's own folder and the folders below it: folders first, then pages with their title and description, then files. **Include Pages** and **Include Files** choose what shows; files are off to begin with. It lists only what the visitor may see, and leaves out checkout steps, confirmation pages and drafts. To list another folder, move the page there.

**Photo Gallery** turns a folder of pictures into albums. Each sub-folder is an album with its first photo and the number of photos, and the pictures of the folder follow. An album opens on the same page, with a link back. **Folder** chooses the top folder, or leave it on **— The page's folder —**. You add photos in the [File Manager](/files) and the gallery follows. If the chosen folder is deleted the gallery shows nothing until you pick another or restore it.

### Menu, Menu Sequence, Ad Region and Tag Cloud {#widgets-more-regions}

These four draw classic content in a layout of your own. What they show is still edited on its own screen, by the same people.

- **Menu**: one of the site's [menus](/design#menus), with as many levels as you lay out. Put the list **Sub-items of a menu item** inside a row for the level below. Who sees an item is decided by the menu.
- **Menu Sequence**: links to the page before and after the one being read, in the order of a menu. Good for a manual or a course. After the last page the next link starts again from the first.
- **Ad Region**: the ads of one [ad region](/design#ad-regions). A static region shows one at random, a dynamic one all of them in turn.
- **Tag Cloud**: the 25 keywords used most on your products or pages, each linked to the **Search Results Page** you choose. Heavier use gives a word more weight, which the layout shows by size.

### Affiliate Sign Up Form {#widgets-more-affiliate}

Lets a member apply to your [affiliate program](/pages-cont#affiliate-signup-form-setup) with their business address, website and the affiliate code they would like. The form opens with what their contact record already holds. Someone who is not signed in sees a message and a sign-in link that brings them back.

Settings: **Submit button**, **Terms page** (with one, the terms box has to be ticked), **Next page** (its content is also the e-mail the applicant gets), **Confirmation message** for when there is no next page, **Sign-in page** and **Signed-out message**.

### Accessibility Statement {#widgets-more-accessibility}

The statement the European Accessibility Act asks for. Your organisation, contact and enforcement texts come from [Site Settings](/site-settings#visitors-and-privacy-statement); the conformance and the known limitations come from the nightly [accessibility report](/seo#accessibility-check), so the page does not claim more than the last check found. The widget has no settings of its own.
