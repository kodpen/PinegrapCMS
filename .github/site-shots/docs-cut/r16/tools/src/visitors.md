@@text
Right-click the **Visitors** menu item for shortcuts: **Visitors**, **Create Visitor Report** and, when set, **Website Analytics**. If you may view order reports, the same menu also leads to ==> The **Visitors** panel of the main menu also has **Create Visitor Report**, **Lead sources** and, when set, **Website Analytics**. If you may view order reports, it leads to
This screen lists the saved visitor reports. Open it from the **Visitors** item in the main menu. ==> This screen lists the saved visitor reports. Open it with **Saved reports**, in the **Visitors** panel of the main menu or on the Visitors screen.
Click the eye button at the start of a row to run and view that report. ==> Click a report to run it.
To delete a report, open it, click **Edit** and then **Delete**. ==> To delete a report, open it, click **Report settings** and then **Delete**.
Open it from the **Visitors** item in the main menu, under **Google Search Console**. ==> Open it with **Search Console settings** in the **Visitors** panel of the main menu.
@@section-intro create-edit-visitor-report
This screen defines a report and shows its results. The data is always live: every time you open a saved report, it is calculated from the visits recorded up to that moment.

A new report opens with results for the last 30 days. **Ready reports** under the head open one made for you: **Visitors over time**, **Visitors by source**, **Visitors by landing page** and **Visitors by country**. To build your own, or to change a saved one, click **Report settings**. **Save** keeps what you see as a report.

@@part-replace create-edit-visitor-report-layout
### Report settings {#create-edit-visitor-report-layout}

Give the report a **Visitor Report Name** of up to 100 characters; it must be unique. **Summarize by** then groups the visits by up to three levels: the first, **and then by** and **and finally by**. Each level has an **order by** choice: **alphabet**, **number of visitors**, **number of page views** or **order total**. Choose **-None-** to use fewer levels. A new report is summarized by **Year**, then **Month**, then **Day**.

You can summarize by these attributes of a visit:

| About | Options |
| --- | --- |
| The visit | **Year**, **Month**, **Day** (when it started), **Site Search Terms** (what the visitor searched for on your site), **Device**, and **Currency** when several currencies are enabled. |
| Where it came from | **URL** (the full address of the page the visitor came from), **Host Name** (its domain), **Search Engine**, **Search Terms** (the words entered at the search engine), **Pay Per Click / Organic**, **First Visit**, **Landing Page**, **Tracking Code**, and **Affiliate Code** when the affiliate program is enabled. |
| UTM | **Source**, **UTM medium**, **Campaign**, **Term**, **Content**. |
| What they did | **Page Views**, **Custom Form Submitted**, **Custom Form Name**, **Order Created**, **Order Retrieved** (an order or saved cart was retrieved from the My Account page or a saved-cart link), **Order Checked Out** (the visitor started checking out), **Order Completed**. |
| Location | **City**, **State**, **Zip Code**, **Country**, taken from the billing information of an order. |

A visit counts as **Pay Per Click** when its tracking code contains the **Paid tracking code mark** from the visitor tracking settings, as **Organic** when it was referred by a recognized search engine, and as neither otherwise. **Device** splits the visits into desktop, mobile and tablet, from the browser's user agent.

@@text
Below the layout (under the heading **Order Report Filters**), click **Add Filter** to limit the report to certain visits. Each filter row has: ==> Under **Filters**, click **Add Filter** to limit the report to certain visits. Each filter row has:
Fields with fixed values offer a pick list, for example **First Visit** / **Return Visit**, **Submitted** / **Not Submitted**, **Pay Per Click** / **Organic** / **Neither**, or the list of search engines and currencies. ==> Fields with fixed values offer a pick list, for example first or return visits, or the list of search engines and currencies.
@@part-replace create-edit-visitor-report-results
### Results {#create-edit-visitor-report-results}

Above the results you choose the period: **Today**, **Yesterday**, **Last 7 days**, **Last 30 days**, **Last 90 days**, **This month**, **Last month**, or two dates of your own. When the report has a **Date** filter, the filter decides the dates and the period control is hidden.

A few figures and a chart come first, then the table. Each group row, and the **Grand Total** row at the bottom, shows:

- **Visitors** and **Visitors %**: the number of visits and their share of all visits in the report.
- **Page View** and **Page Views %**.
- **Custom Form Submitted %**, **Order Created %**, **Order Retrieved %**, **Order Checked Out %** and **Order Completed %**: the share of the group's visits that did each.
- **Order Total**, **Order Total %** and **Order amount per visitor**.

Totals are always calculated over every matching visit. With detail on, the visits are listed 500 at a time: when there are more, a pager appears together with **Export All to CSV**, which downloads every matching visit (groupings, visitor number, date, page views, the action columns and order total) as a UTF-8 CSV file that spreadsheet programs open directly.

For days older than the retention period (see [How long visitor records are kept](/visitors#visitor-retention)) the report reads the daily summary. It can do that for a report run from the date selector, without filters, grouped by year, month and day plus at most one other grouping, and it says so above the table. Any other report (with filters, or grouped by the full referring URL, ZIP code, page views or order steps) shows only the days that still have their records and says that the older days are left out. Single visits from summarized days are no longer listed.

@@text
**Keep a daily summary before records are removed** (on by default) ==> **Keep a daily summary of every day** (on by default)
