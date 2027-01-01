@@section-replace chat
## Live Chat {#chat}

Live chat covers two kinds of talk, and one switch turns both on:

- **Direct messages** between the people who work in the control panel.
- **Site conversations** started by visitors from the chat bubble on your site. They go to the person chosen in the settings and are answered from the panel.

Everything runs on your own server: messages, attachments and visitor details are stored in your database and your File Manager.

> **Note:** Live chat is off until you switch on **Chat** in **Site Settings › Communication**. The site bubble has a switch of its own there, **Chat bubble on the site** (see [Chat Settings](/chat#chat-settings)).

### Who can chat with whom {#chat-permissions}

- Two members of the team write each other direct messages. Only those two can read them: not an Administrator, not an assistant, and no webhook or flow hears about them.
- Administrators, Designers and Managers can also write to accounts outside the team. Users outside the team can write to Administrators, Designers and Managers, but not to each other.
- Site conversations reach the person chosen under **Who answers visitors**. Administrators see every site conversation and can answer any of them; other staff see only the site conversations addressed to them.
- A direct message is never closed or deleted as a whole; each person edits and deletes their own lines. Any other conversation can be closed and deleted by the higher role, between equal roles by both sides. On site conversations the operator and Administrators can. Users cannot.

These rules are checked on the server for every message, so a change of role takes effect immediately.

### Where you find your chats {#chat-open}

- **With the Workspace on**, in the Workspace list: **Chats** holds the people you write with, and **Site visitors** stands under it while there is a visitor to answer.
- **With the Workspace off**, a **Chat** row in the main menu opens the same talks without the channels.
- **Outside the team** you have a **Chat** page of your own, from the **Chat** row in the main menu.
- From a person: **Send a direct message** in their menu, a name in the search, or the avatar of a colleague who is working on the same design in the Page Design Studio.
- From a notification about a message. It opens that conversation directly.

A red number on the menu row counts what you haven't read. On a phone it is a dot on the menu button.

@@section-replace chat-window
## Writing in the Panel {#chat-window}

Access: Administrator, Designer, Manager, User

A talk opens in the middle of the screen, with the list of your conversations beside it. On a phone one of the two fills the screen, and the arrow at the top goes back to the list.

### Direct messages {#chat-window-conversations}

**Chats** lists the people you have written with, the newest talk first, each with their picture, a presence dot and the number of unread messages. After twenty people, **Show all** opens the rest.

The head of a talk shows whether the other person is **Online** or when they were last seen. From there you can search the talk, start a voice or video call, and choose under **Notifications** whether you are told about every message or never.

The lines work as in a [Workspace channel](/workspace#messages): react to a line, **Reply** to it, **Copy text**, and **Edit** or **Delete** your own. Files you send go into a folder that only the two of you can open. Pins, tasks, tags and assistants stay in the channels. Should three people need to talk, make a private channel.

If the other person has left the team, the talk stays and can still be read.

### Starting a talk {#chat-window-users}

Press **+** beside **Chats** and choose a person in **New direct message**. Type to search; people who are online come first. Administrators, Designers and Managers also find the accounts outside the team under **Other accounts**. The talk is made with the first message, so opening a person and leaving without writing leaves nothing behind.

Online means active in the last two minutes, away in the last twenty. Members of your site see whether someone on your staff is online, but never when they were last there.

### Conversations with visitors and other accounts {#chat-window-messages}

These talks have a few rules of their own:

- Type in the message box and press `Enter` or click the send button; `Shift` + `Enter` starts a new line. A message can be up to 2,000 characters of plain text. Sending more than 30 messages a minute is refused for a moment.
- One tick beside your message means it was delivered, two ticks that the other person has seen it. A line tells you when the other side is writing.
- When you have the rights, the name in the head leads to the person's contact record and user account.
- **Make a support request** turns the talk into a case your team can follow.

#### Attachments and voice messages {#chat-window-attachments}

Attachments can be sent once the conversation has at least one message. Each file can be up to 5 MB, and only these types are accepted:

- Images: `jpg`, `jpeg`, `png`, `gif`, `webp`. Images are previewed in the conversation; click one to open it full size.
- Files: `pdf`, `zip`, `rar`, `7z`, `doc`, `docx`, `xls`, `xlsx`, `ppt`, `pptx`, `txt`, `csv`. Files are never displayed inline; they appear as a link labeled with their type.
- Audio: `mp3`, `m4a`, `ogg`, `oga`, `wav`, `weba`, `webm`, played with a small player in the conversation.

To record a voice message, click the microphone; recording stops by itself after two minutes, and you can stop or discard it at any time. The microphone button is shown only when the browser supports recording and the site is served over HTTPS.

Administrators, Designers and Managers can send any number of attachments. Users follow the visitor limits: one file per conversation, and the number under **Images per conversation** for images and, separately, for voice messages. Pictures that are not real images and files that contain scripts or programs are rejected. Every attachment is also filed in the folder chosen in the settings, so it can be found in the File Manager (see [Files](/files)).

### Closing and deleting conversations {#chat-window-close}

- **Close** ends the conversation: *Conversation closed.* is added to its history, the message box disappears on both sides, and it no longer counts as unread. It stays in the list and can still be read. To talk again, start a new conversation.
- **Delete conversation** permanently removes the conversation, all its messages and all its attachments, including the files in the File Manager, after a confirmation. Do not reuse chat attachments as site content, because deleting the conversation deletes them too.

Sixty junk conversations after a night of bots? Press **Select conversations** above the list. The rows turn into ticks, **Select all shown** takes everything the search leaves, and **Close** or **Delete** handles them in one go. A conversation with someone in it at that moment, or with a new message you haven't seen, is left out, and the result names it.

Both actions are recorded in the Site Log. The buttons are shown only to the people allowed to use them (see [Who can chat with whom](/chat#chat-permissions)).

>! **Important:** Conversations stay until somebody deletes them. To have old site conversations deleted on their own, turn on the **Site chats** rule in the [Privacy centre](/contacts#privacy-centre): it removes site conversations older than the period you set, with their messages and attachments. It is off until you turn it on. Conversations between colleagues are never touched by it.

### Notifications {#chat-notifications}

- The number on the menu row is refreshed every minute; the list refreshes every 15 seconds and an open conversation every few seconds.
- A direct message reaches the other person in the notification bell, like a mention in a channel, and follows their quiet hours.
- Device notifications: when push notifications are set up (see [System](/system#notifications-devices)), someone who has not read a new chat message within a minute receives a notification on their phone or desktop, which opens the conversation. The **Device notifications** scheduled job must be on. A server administrator can change the one-minute wait with the `PUSH_CHAT_DELAY` constant (in seconds) in `config.php`.
- When a visitor starts a site conversation while the operator is offline, the operator also gets a notification in the bell and, if enabled, an e-mail (see [Offline messages](/chat#chat-widget-offline)).
- On the new [dashboard](/introduction#welcome), the **Site chat** card lists the visitors who wait for an answer and for how long.

@@text
A visitor who is signed in to your site sees the same chat as the panel instead of the single-operator bubble: ==> A visitor who is signed in to your site gets more than the single-operator bubble:
Site conversations appear in the operator's chat window with a **Site** label, titled with the name the visitor gave, or **Visitor** and a number. ==> Site conversations stand under **Site visitors** in the operator's list, titled with the name the visitor gave, or **Visitor** and a number.
