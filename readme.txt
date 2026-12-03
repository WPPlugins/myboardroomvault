=== MyBoardroomVault – HOA & Board Document Portal ===
Contributors: consultracloud
Tags: hoa, document portal, board, agendas minutes, members only
Requires at least: 6.3
Tested up to: 7.1
Requires PHP: 8.0
Stable tag: 1.0.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

A secure HOA and board document portal: members-only files, meetings with agendas and minutes, templates, requests and alerts. No coding needed.

== Description ==

MyBoardroomVault turns any WordPress site into a secure, professional document portal for HOAs, boards and community organizations. Members sign in to a branded portal to read governing documents, agendas and minutes right in the browser, send requests such as architectural changes or records requests, and get an email when something new is posted. Board members run everything from the same portal: upload and update documents, create agendas, minutes and notices from professional templates, set up meetings, answer requests and invite members, without ever opening the WordPress dashboard.

Most document plugins treat files like media: hide the page and the file is still open to anyone with the link. MyBoardroomVault stores every file in a protected folder and checks permission on every view and download.

**A portal your board can run**

* **One page for everyone** - visitors see the documents anyone can view; members sign in on the same page to see the rest. Full-screen design with your organization's name and logo, or inside your theme.
* **Members** - invite people by email, choose their role, send a new sign-in link and remove access, right in the portal.
* **Roles and permissions out of the box** - Members, Board Member and Library Manager are set up for you. Tick what each role can do on one screen, or add your own roles such as Treasurer or Architectural Committee.
* **Requests** - members send architectural change and records requests with attachments; reviewers reply and record decisions in an Inbox, and members are emailed at every step.
* **Email alerts** - members can choose to be emailed when a new document they can see is posted.

**Documents and meetings**

* **Meetings** - each meeting's notice, agenda, minutes and packet together, browsable by year.
* **Professional templates** - 12 ready-to-edit Word templates: notice of meeting, agenda, annual meeting agenda, minutes, sign-in sheet, written consent, architectural request, proxy, records request, courtesy notice, welcome letter and assessment letter. Add your own, with your organization's details filled in automatically.
* **View without downloading** - PDFs, images, Word and Excel files open right in the browser, with Print and Download.
* **Public, members-only and board-only** - set visibility for the whole library, a category, a meeting or a single document.
* **Versions** - upload a new version and keep the same link; every old version is kept.
* Instant search, filters and sorting, download counts, and hide-after dates for notices that expire.

**Safe and simple**

* **3-minute setup** - pick HOA, board, town, church, club or general; starter categories, meeting types and your portal page are created for you.
* **Library Health** - tests in plain English whether your files are truly protected on your server, with one-click fixes.
* Works with any theme, with a block for the block editor and shortcodes for page builders such as Elementor.
* Works with the WordPress privacy export and erase tools.
* No external services and no tracking. Your files and data stay on your own website, and emails are sent by your own website.

**Shortcodes**

`[myboardroomvault]` adds the portal to a page.

`[myboardroomvault_library view="both|documents|meetings" layout="table|grid" category="category-slug" search="yes|no" title="Library title"]` shows a document list on any page.

**Credits**

The library uses the Public Sans typeface by the U.S. Web Design System, bundled in assets/fonts under the SIL Open Font License 1.1 (see assets/fonts/OFL.txt).

The Word viewer uses docx-preview 0.4.1 by Volodymyr Baydalka (Apache License 2.0, https://github.com/VolodymyrBaydalka/docxjs) and JSZip 3.10.2 by Stuart Knightley (MIT or GPLv3, https://github.com/Stuk/jszip), bundled unmodified and unminified in assets/vendor with their licenses. Documents are drawn into a sandboxed frame where scripts cannot run.

== Installation ==

1. Install and activate MyBoardroomVault from Plugins, Add New.
2. The setup screen opens. Choose who the library is for, who should see documents, enter your organization's name, and create the portal page.
3. Open your portal page, sign in, and add your first document from Manage documents, or invite members from the Members tab.

**Protecting files on nginx hosting**

Apache and LiteSpeed servers protect the storage folder automatically. On nginx, Library Health tells you if the folder can be reached directly and writes the one-line rule to send your host.

== Frequently Asked Questions ==

= Who are "members"? =

Anyone who can log in to your WordPress site. Add residents or members under Users, Add New. Use the "Board Member" role (created by setup) for board-only documents.

= Can I make one document public in a members-only library? =

Yes. Every document, meeting and category has its own "Who can see it" setting.

= What happens to links when I upload a new version? =

Nothing. The link always opens the latest version. Old versions stay in the document's history and can be made current again.

= Which file types are allowed? =

PDF, Word, Excel, PowerPoint, OpenDocument, RTF, text, CSV, JPG, PNG, GIF, WebP, ZIP, MP3 and MP4. Scripts and executable files are never accepted.

= Can people view documents without downloading them? =

Yes. PDFs, images, Word (.docx) and Excel (.xlsx) files open in a viewer on the page with Print and Download buttons. Word and Excel files are displayed in the visitor's browser, so they never leave your website. PowerPoint and older .doc/.xls files can be downloaded. For the most exact result on every device, upload a PDF.

= What are the templates? =

Under MyBoardroomVault, Templates you will find professional Word templates for meetings, owner forms and letters, plus any templates you add yourself. "Use template" creates a draft document filled in with your organization name and, for meeting templates, the meeting's date, time and location. Finish it in Word, upload the new version and publish. Templates are a starting point: check the notice and minutes requirements in your governing documents and state law.

= What is the portal? =

A page where members sign in to see member documents and meetings, send requests to the board, and manage their alerts and profile. Board members and managers can also add and edit documents and meetings there, without using WordPress. Library Health can create the page for you.

= How do I control who can do what? =

Under MyBoardroomVault, Roles you will find a grid of roles and permissions: send requests, email alerts, add documents, manage all documents, manage meetings, review requests, manage templates and manage members. Tick what each role may do, or add your own roles. Each person has one role. Who can see each document is still set on the document, its category or its meeting.

= Where are the files stored? =

In a folder with a random name inside your uploads folder, protected so files can only be opened through the library, which checks who is allowed to see each one. Files get random names, so their web addresses can't be guessed.

= What if my server ignores the folder's protection file? =

Some nginx servers don't honor it. Library Health checks this for you. If the folder can be reached directly, it writes a short message with the one-line rule to send your hosting company. Until then, files can still only be found through the library, and their random addresses are never shown.

= How do I add people? =

Open the portal's Members tab (people with the "Manage members" permission see it). Click Invite someone, enter their name and email and choose a role; they get an email with a link to choose their password. From the same tab you can change someone's role, send a new sign-in link or remove access. Each person has one role. Administrators and editors are managed under Users in WordPress, never from the portal, and board members can't remove or demote each other.

= Is my data sent anywhere? =

No. MyBoardroomVault makes no external requests. The only request it makes is to your own website, to test that the storage folder is protected.

== Screenshots ==

1. The portal as visitors see it: public documents, with a sign-in button for members.
2. Meetings by year, with notice, agenda, minutes and packet together.
3. Word documents open right in the browser, with Print and Download.
4. Board members manage documents in the portal, including drafts.
5. Twelve professional templates for meetings, owner forms and letters.
6. The request Inbox, where reviewers reply and record decisions.
7. The Members tab: invite people, choose their role, see who hasn't signed in.
8. Roles and permissions: tick what each role can do.
9. Library Health checks in plain English that files are protected.

== Changelog ==

= 1.0.1 =
* The plugin's full name now describes what it does: MyBoardroomVault – HOA & Board Document Portal.
* New MyBoardroomVault icon.

= 1.0.0 =
* First public release: member portal with full-screen design, Members, roles and permissions, requests with an Inbox, email alerts, meetings, 12 professional Word templates, in-browser viewing of PDF, image, Word and Excel files, protected storage with version history, Library Health, a 3-minute setup, and privacy tools support.
