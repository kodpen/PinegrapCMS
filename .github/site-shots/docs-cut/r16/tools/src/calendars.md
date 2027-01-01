@@text
This screen lists every calendar you can add events to. Open it from the **Calendars** item in the main menu. ==> This screen lists every calendar you can add events to. Open **Calendars** in the main menu and choose **Calendars** in its panel.
@@part-replace calendars-list
### What is listed {#calendars-list}

Administrators, Designers and Managers see all calendars. A User sees only the calendars selected for them under **Calendars** on their user screen (see [Create / Edit User](/users#create-edit-user)). The table has these columns:

- **Name**: the calendar's name. Click it to open the calendar on the [View Calendars](/calendars#create-edit-calendar) screen.
- **Appears on these pages**: the pages of your site that show this calendar, with their access control when they are not public.
- **Created** and **Last Modified**: when, and by whom, the calendar was created and last changed.

Click a column heading to sort by it; by default the most recently modified calendar is first.
@@part-replace calendars-menu
### The Calendars menu {#calendars-menu}

**Calendars** in the main menu opens a panel with **Calendars**, **All Calendars** (all your events in one monthly view), **Create Calendar**, **Event Locations** and **Create Calendar Event Location**. The last three are there for Administrators, Designers and Managers. **Visitors by kind**, **Bookings** and **Queue** join them once you use tickets, bookings or the walk-in queue. The Dashboard also has a **Calendars** card (see [Dashboard](/introduction#welcome)).
@@part-replace calendars-close-day
### Closing a day {#calendars-close-day}

A storm, a power cut, a guide with the flu. Open [View Calendars](/calendars#create-edit-calendar), point at the day and open its **…** menu (on a phone it is always there), then choose **Close this day**. The window lists the dates that begin on that day, ticked, with their reserved places and the number of buyers who will hear from you. Edit the message, untick what still takes place, and click **Close the day**.

The ticked dates are taken off the calendar and every buyer gets one message, however many dates they had. Nothing is refunded. The orders are listed afterwards, together with the buyers who left neither an e-mail address nor a phone number, so you know whom to call. Bookings of services are not touched; the window counts the open ones and links to them. If the connection drops halfway, a line above the calendar names the day and **Go on** finishes it.
@@part-replace create-edit-calendar-events
### Reading the calendar {#create-edit-calendar-events}

- The month is drawn in whole weeks. An event that lasts several days stands on each of them, and its time is written on the first. Click the name to edit the event; for a repeating event, the date you clicked is the one you open.
- Past four events a day shows the rest behind **N more**, which opens in place.
- An asterisk (`*`) before the name marks an event that is not published. Unpublished events are hidden from all calendar pages on the site.
- For published events that accept reservations, a dot before the name shows availability: green when spots are left, grey when the event is full, in the past, or its product is out of stock.
- A date of a repeating event has a small button, seen when you point at it, that takes off only that one date, for example a class that is cancelled on a holiday. A removed date stays here struck through, and the same button brings it back; on the site it is hidden.
- In the weekly view each event has its hours and its short description.

> A User without the **Publish events** right can open and change only unpublished events, and can remove or bring back dates only of unpublished events. Published events are shown to them without a link.
@@part-replace create-edit-calendar-event-main
### Name and description {#create-edit-calendar-event-main}

| Field | Description |
| --- | --- |
| **Event Name** | Required. The title shown on calendar pages (up to 100 characters). Short words wrap better when the calendar is shown in a small area. |
| **Short Description** | One line (up to 255 characters) shown under the event in the weekly listing and used in site search results. |
| **Full Description** | Rich text shown on the event's detail page, for everything visitors need to know: agenda, directions, a map, pictures. |
| **Notes shown on the event's page** | Rich text notes, for staff as a rule, such as setup or catering instructions. They appear only on calendar event pages whose **Show Notes** property is on (see [Calendar Event View](/pages#calendar-event-view)). Place such a page in a private folder so that only authorized users can read the notes. |
@@text
The edit screen also has a **Duplicate** button and, when the Workspace is enabled, a **Workspace** button ==> The edit screen also has a **Duplicate** button, **Guests and check-in** once tickets are on and, when the Workspace is enabled, a **Workspace** button
Required with reservations. Where the visitor goes after the product is added, usually your shopping cart page. ==> Required with reservations. Where the visitor goes after pressing the button, as a rule your shopping cart page.
@@part-after create-edit-calendar-event-reservations
### Ticket kinds {#create-edit-calendar-event-kinds}

A museum sells adult, child and family tickets for the same hour. Under **Reservations**, press **Add kind** and choose a product for each:

- **Product**: the ticket is sold as this product, through the cart. For a free ticket choose a product priced 0.
- **Places per piece**: how many of the date's places one ticket takes. A family ticket may take 4. A kind with 0 places, for a child in arms say, is sold only together with another ticket.
- **Most per date**: the most tickets of this kind on one date. Leave it empty for no limit.

All kinds share the places of the date. On the event's page the visitor sees a row for each kind, with its own quantity. Drag a kind to change the order.

**Bookings close** ends the sale some minutes, hours or days before the start, a year at most. Leave it empty to sell until the event ends. After that the page says closed, not full.

Once places are sold, **Manage Reservations Separately for each Repeating Instance** can no longer be changed.
@@text
**Delete** (edit screen) removes the event permanently, with all of its occurrences, removed-instance markers and reservation counts. ==> **Delete** (edit screen) removes the event permanently, with all of its dates and reservation counts.
@@part-append create-edit-calendar-event-save
When places are reserved on dates still to come, the screen says how many, and a switch appears: **Notify the people who reserved**. It is off until you turn it on. Then everybody who holds places gets one e-mail with the old and the new time and place, or with the news that the date will not take place. It goes out only when the time or the place has really changed. People who left no e-mail address get a text message where you have set that up; the others are listed for you to call. The same switch stands in the question before you delete the event or remove one of its dates. Nothing is refunded by it.
@@part-replace create-edit-calendar-event-instances
### Removing a single occurrence {#create-edit-calendar-event-instances}

To skip one date of a repeating event, point at it on the [View Calendars](/calendars#create-edit-calendar) screen and press its **Remove** button. The same button, now **Unremove**, brings the date back. Pinegrap then checks the event's locations again and refuses if another event uses the same location at that time.

To show events on your site, add a calendar page or the calendar widgets of the Page Design Studio (see [Calendar View](/pages#calendar-view), [Calendar Event View](/pages#calendar-event-view) and [Page Design Studio](/visual-page-editor)).
@@text
The screen lists all locations with their **Name**, **Created** and **Last Modified** columns; click a heading to sort. Click the pencil button to edit a location, or **Create** to add one. ==> Open it from the **Calendars** panel of the main menu. The screen lists all locations with their **Name**, **Created** and **Last Modified** columns; click a heading to sort. Click a location to edit it, or **Create** to add one.
@@part-replace ticket-check-in-door
### Checking in at the door {#ticket-check-in-door}

Open an event and press **Guests and check-in**, or open the panel address that ends in `event_check_in.php` and bookmark it on the door phone.

- Choose the date or the ticket product. The list holds only what you may check in; a date that is over comes last, marked **Ended**. A counter shows how many of the sold tickets are checked in, on every phone at the door.
- Click **Scan with camera** and hold the QR code in front of it, or type the code into **Ticket code** and click **Check**. If the camera can't be used, the screen says why.
- The guests of the date stand below, with **All**, **Not checked in** and **Checked in** and a search by name, phone or order number. Press **Check in** on a row for somebody who left the ticket at home. An order that is not paid yet is marked **Awaiting Payment**; the ticket works all the same.
- A whole member number in the same search shows the member's name and whether the membership is still valid.

**Today, all entries** is the first choice when something begins today. It takes the tickets of every event of the day, so a museum with an entry each half hour does not change the date all day long. **Entries of the day** counts each of them, and the answer adds **Early** or **Late** when a guest comes at another hour than booked. Nobody is refused for that.

A repeating event whose dates share their places (**Manage Reservations Separately for each Repeating Instance** off) gives one ticket for the whole series, checked in once on each date: choose the date before scanning.
@@text
Once a service exists, open **Bookings** from the Calendars menu. ==> Once a service exists, open **Bookings** from the **Calendars** panel of the main menu.
**Customer card** opens the matching contact. The time is not moved here: the customer moves it from their link, or you cancel and create a new one. ==> **Customer card** opens the matching contact.
@@part-after bookings-edit
### Move a booking or hand it over {#bookings-move}

Somebody is ill, or the customer rings and asks for Thursday. Open the booking and press **Move or hand over**. Pick another staff member who gives the same service, another day and time, or both; only free times are offered. The booking keeps its number, its notes and its deposit.

**Tell the customer** is ticked, and the line under it says what will go out: an e-mail, a text message, both, or nothing. Afterwards the screen says what was really sent. A member who sees only their own bookings can move them in time but not hand them to a colleague.
@@text
Mails go through [campaign profiles](/campaigns#create-edit-campaign-profile) with the actions **Booking Confirmed**, **Booking Reminder**, **Booking Rescheduled** and **Booking Cancelled**: no profile, no mail. ==> Mails go through [campaign profiles](/campaigns#create-edit-campaign-profile) with the actions **Booking Confirmed**, **Booking Reminder**, **Booking Rescheduled** and **Booking Cancelled**. The design templates with a booking page bring all four. On any other site the mails about a moved or cancelled booking are made by themselves the first time one is needed, and the reminder when you press **Save and make the reminder e-mail** under **Site Settings › Bookings › Messages**. You can change their words, switch one off or delete it.

@@part-replace create-edit-calendar-views
### Choosing what to show {#create-edit-calendar-views}

The bar above the calendar has these controls:

- **<**, **This Month** / **This Week**, **>**: move one month or week back, jump to the current one, or move forward.
- **Calendar pick list**: appears when you have access to more than one calendar. Choose one calendar, or **-All Calendars-** to overlay the events of all your calendars.
- **Monthly** / **Weekly**: the monthly view is a grid of days; the weekly view lists the week's events day by day, with each event's short description.
- **Status**: **-All-**, **Published** or **Not published**.

Pinegrap remembers your choices while you work, so you return to the same calendar, view and month.
