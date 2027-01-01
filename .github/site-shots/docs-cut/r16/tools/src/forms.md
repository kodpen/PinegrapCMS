@@text
Open **Forms** in the left menu. The screen lists ==> Open **Forms** in the main menu. Its panel has **All Forms**, **Add Form** and, where you use them, the [Application programmes](/forms#application-programmes). The screen lists
@@part-replace submitted-forms-list
### The list {#submitted-forms-list}

Click a column heading to sort by it, or use **Sort by** for more than one column. More rows load as you scroll.

| Column | Description |
| --- | --- |
| **Custom Form** | The name of the form the submission belongs to (its form name, or the page name when the form has none). |
| **Reference Code** | The unique code given to the submission. |
| **Status** | **Complete** or **Incomplete** (saved for later). |
| **Payment** | For a form with a fee, whether it is paid. |
| **Contact** | The contact the submission is connected to. |
| **User** | The user account of the submitter, when they were signed in. |
| **Form Editor** | The user who may edit this one submission (see [Form Editor](/forms#edit-submitted-form-form-editor)). |
| **Submitted** | When, and by whom, the form was submitted. |
| **Last Modified** | When, and by whom, the submission was last changed. |

Open a row to see and edit the submission; see [Edit Submitted Form](/forms#edit-submitted-form). Click rows to select them, with `Ctrl` or `Shift` for several, or press **Select all**: the bar above the list then sets the **Form Editor** or the **Status** of all of them, or deletes them. **Quick edit** in the same bar turns those two columns into fields you change in place.

@@part-replace submitted-forms-filters
### Choosing what is listed {#submitted-forms-filters}

- **Custom Form**: the pick list in the toolbar shows **[All]** or one form, each with its number of submissions.
- **Unread**, **Not answered** and **Unpaid**: press one to see only those, press it again to see everything. Whether a submission is unread is yours alone; opening it marks it read for you, not for your colleagues. **Not answered** is for forms with **Waits for a reply** on.
- **Period**: at first the list shows about the last month. Press the calendar button for **Today**, **This week**, **This month** or **This year**, and use the arrows to step back and forward. The dates in effect stand beside it. The period is measured by the last change of a submission.
- **Search**: the search box looks for your words in the form name, the reference code, the contact, the user and the answers themselves. To look into one particular field, use the advanced filters.

Your choices are remembered while you work, so returning to the list shows the same selection.

#### Advanced filters {#submitted-forms-advanced-filters}

Click the funnel button (**Add Advanced Filters**) to open the filter panel. It chooses the forms itself, so the pick list in the toolbar rests meanwhile. Click the button again (**Remove Advanced Filters**) to close it.

- **General**: **Reference Code**, **Status** (**[Any]**, **Incomplete**, **Complete**), **Tracking Code**, **Affiliate Code**, **Referring URL**, **Contact Name**, the member ID (under the label your site uses for it), **IP Address**, **Username** and **Form Editor**. Text fields match any part of the value.
- **Custom Forms**: choose one or more forms (**Select All** takes all of them); each shows its number of submissions.
- **Custom Form Fields**: for every chosen form, a box per field (information and file upload fields excepted), to list only submissions whose answer contains what you type.
- **Date Range**: **From** and **To** dates.

Click **Update** to apply the filters.

@@text
Narrow the list to the submissions you want, then click **Export**. You receive a CSV file (`forms.csv`) that opens in any spreadsheet program, with every submission that matches the current selection: all result pages, not only the one on screen. ==> Narrow the list to the submissions you want, then click **Export** for a CSV file (`forms.csv`) or **Export to Excel** for a workbook. The file holds every submission that matches the current filters, also those you have not scrolled to yet.
Check the submissions you want to remove and click **Delete Selected**. The form page itself is not deleted. ==> Select the submissions you want to remove and click **Delete Selected** in the bar above the list. The form page itself is not deleted.
It deletes every submission that matches the current filters, on all result pages. ==> It deletes every submission that matches the current filters, whether you have scrolled to it or not.
**Create** adds a submission by hand; see [Add Submitted Form](/forms#add-submitted-form). ==> **Create › Add a submission** adds one by hand; see [Add a submission](/forms#add-submitted-form). **Create › New form**, for Administrators and Designers, starts a form in the Page Design Studio.
**Import** loads submissions from a CSV file; see ==> **Import** loads submissions from a CSV file or a workbook; see
Click **Create** on the Forms screen to enter a submission yourself, for example an application received on paper or by phone. ==> Choose **Create › Add a submission** on the Forms screen to enter a submission yourself, for example an application received on paper or by phone. Managers and Users see it as a single button.
Click **Import** on the Forms screen to load submitted form data from a spreadsheet saved as a CSV file, a format that almost every spreadsheet and database program can read and write. ==> Click **Import** on the Forms screen to load submitted form data from a spreadsheet. A CSV file works, and so does an `.xlsx`, `.ods` or `.xls` workbook; a workbook with more than one sheet asks which one to import.
The CSV file on your computer with the data to import. ==> The file on your computer with the data to import, up to the size the screen names.
@@part-replace import-submitted-forms-format
### Preparing the file {#import-submitted-forms-format}

- The first row holds the column names. Each one must be the **Name** of a field of the chosen form, or its label as the form shows it. Columns that fit no field are left out. At least one column must match.
- The columns can be in any order.
- In a CSV file, commas, semicolons or tabs separate the values. If letters come out wrong, choose the set the file was saved in under **Character set**.
- A file written by **Export** can be imported as it is. Its `status` column says whether each submission is complete.
- For a pick list that allows multiple selections, or a check box field, separate several answers with commas, for example `Apple, Banana, Pear`.

Use these formats for dates and times:

| Field type | Format | Example |
| --- | --- | --- |
| Date | `yyyy-mm-dd` | `2026-02-14` |
| Time | `hh:mm` (24-hour, no AM/PM) | `17:15` |
| Date and time | `yyyy-mm-dd hh:mm` | `2026-02-14 17:15` |

The screen also says how it reads dates written with slashes, day first or month first.

@@text
Every imported submission is **Complete**; incomplete submissions cannot be imported. ==> Imported submissions are **Complete**, unless the file has a `status` column that says **Incomplete**.
