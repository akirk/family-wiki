# Familypedia — Your private family wiki

- Contributors: akirk
- Tags: family, wiki, genealogy, wpapps
- Requires at least: 6.0
- Requires PHP: 7.4
- Tested up to: 7.2
- License: GPL-2.0-or-later
- License URI: https://www.gnu.org/licenses/gpl-2.0.html
- Stable tag: 2.2.1

A private family wiki on your WordPress: preserve stories, photos and interviews, explore your family tree, and build your history together.

## Description

Who is in that old photograph? How did your grandparents meet? What do you remember about the last family reunion? Familypedia gives your family a shared place to collect the answers on your own WordPress site. Start with a few people and memories, or bring an existing family tree through GEDCOM and build on it together.

[Try Familypedia with the historical Habsburg family in WordPress Playground](https://playground.wordpress.net/?blueprint-url=https://raw.githubusercontent.com/akirk/family-wiki/main/demo.json).

### A family history you can explore and grow together

- **Put stories beside the facts.** Give each person a biography, portrait and structured family facts. Add related pages for the memories and stories that deserve more room.
- **See how everyone connects.** Follow relationships between relatives and explore descendant trees to put names and generations in context. On your person page, select “This is me”; then see “Related to you” in other people’s fact boxes and follow the link to explore your connection in the interactive family tree, including partners. You can remove your selection in Settings to choose a different person. The interactive tree starts from you by default, and its relationship view offers “Me” shortcuts and compares another starting person with you automatically. This does not change anyone’s editing permissions.
- **See how two people are related.** Choose **How are they related?** in the interactive tree, select two people, and follow the focused diagram through shared ancestors, partners and marriages. Copy a link to return to the same pair.
- **Explore connected family cards.** Family Tree links open the interactive view at `/familypedia/interactive-tree/`, or choose Interactive tree in the Family Tree block. Expand Parents and Children branches across generations, pan and zoom, and select a person for a short story and links to their family. Switch View to Fan chart to see ancestors in rings, with gaps for unknown parents; select a wedge for person details. The descendant outline remains available without JavaScript.
- **Keep family occasions close.** Browse birthdays and wedding anniversaries in the calendar, and collect reunions and visits alongside the people who took part.
- **Capture memories while you can.** Use guided interviews, notes and audio recordings to preserve your relatives' memories and turn their conversations into biographies.
- **Build on research you already have.** Bring in an existing family tree, exchange discoveries with relatives using other genealogy tools, and take your biographies and stories with you through content exports.
- **Contribute as a family.** Give relatives WordPress accounts so they can add people, upload photos and improve each other's pages.

### At home on your WordPress site

Familypedia is a [WP App](https://wpapps.kirk.at/): an app that runs on your own WordPress site, with its own interface for people, trees, interviews and calendars. Open it at `/familypedia/` and use your WordPress account to sign in.

It can live alongside your existing website. Keep your public homepage, blog or business site while your family wiki stays private: only signed-in users with wiki access can open its pages. The app's interface is independent of your site's theme.

A dedicated WordPress site for your family makes sense too. Give your family archive its own address, invite relatives to contribute, and optionally make the wiki the homepage for signed-in members. The wiki still requires an authorized account to access it.

### Get started

1. Install and activate Familypedia on a WordPress site running WordPress 6.0 or later and PHP 7.4 or later. For a GitHub installation, use the [`dist/main` branch](https://github.com/akirk/family-wiki/tree/dist/main), which includes the required dependencies.
2. Sign in as an Administrator and open `/familypedia/` on your site.
3. Choose **Add Person** to start with someone you know, or use **Import / Export** to bring in a GEDCOM family tree.
4. Invite family contributors with WordPress Editor accounts, then add stories, photos and interviews together.

Wiki access is restricted to users with the Editor role or above.

### Bring your family history to life

Start with what you know: add a relative, write down a memory, upload a photo and connect the people in it. Each contribution gives the next person something to build on. Your family wiki can grow a little at a time as relatives add their own stories and fill in the gaps.

Talking to family members is a useful way to discover what to add. Ask about a childhood home, a familiar tradition or the story behind an old photograph. Familypedia's interview feature helps you capture those conversations with suggested questions, written notes and audio recordings. You can return to them later and turn the memories into a biography, keeping the original interview as a source.

### Build on each other's research

If a relative is researching your family in another genealogy app, ask them to share a GEDCOM file. Familypedia can compare it with your family record, helping you spot missing dates and other details they have uncovered. Review the differences and choose which facts to bring into your wiki, filling gaps while keeping control over what changes.

You can also export your own family tree as GEDCOM to share your discoveries with them, so your research can grow together even when you use different tools.

### Back up your family archive

Include your WordPress database and uploads directory in your backups to preserve your family records, photos and recordings.

### Upgrading from Family Wiki 1.x

Familypedia no longer requires Advanced Custom Fields (ACF). Migration preserves your existing family facts, biographies, photos and relationships, retains the original ACF metadata, and redirects old person links to the app.

Back up your database, then open **Tools → Upgrade Familypedia** to review and select the people and related pages to move together. Ordinary pages you leave unselected stay on your WordPress site, and you can run the migration again later. Existing bio shortcodes and Family Wiki tree/calendar blocks continue to work. To undo a migration, restore your backup.

### Credits

Thanks to Paul Maiorana for [Agentree](https://github.com/pmaiorana/agentree), whose MIT-licensed relationship engine and chart layouts power Familypedia’s relationship diagrams and ancestor fan chart.

### Development

Development happens on `main`. Dependencies in `vendor/` are ignored by Git; run `composer install --no-dev` before using a source checkout. For development checks, run `composer install` followed by `composer test`. The migration tests use an in-memory fixture and do not connect to WordPress or its database.

Every push to a source branch builds an installable `dist/<branch>` branch with production dependencies and appends the source commit to the plugin version. The build can also be run manually for a source branch from GitHub Actions. Use `dist/main` for installations. WordPress Playground loads the source directly and installs WP App from its `main` branch before activating Familypedia. PR previews use the exact source commit, including for forks, without waiting for a distribution build.

`demo.json` installs the app, signs in and imports the historical family from `demo/demo.ged`, adds the biography in `demo/demo-content.xml`, and places a descendant tree on the homepage. The seed data ships with the plugin so the gallery demo can also load it from a WordPress.org installation. The development-only generator can refresh the GEDCOM from Wikidata with `php demo/generate-demo-gedcom.php`; the XML includes its biography attribution and portrait source.

For a visual check of apostrophes in the interactive tree, select Louise d'Orléans in the person picker. She is Stéphanie of Belgium's paternal grandmother; her name should display as Louise d’Orléans rather than showing an HTML entity.

## Screenshots

1. The demo homepage with the Habsburg family tree and family highlights.
   ![Demo homepage](.wordpress-org/screenshot-1.png)
2. Elisabeth von Bayern’s biography, portrait, facts and family relationships.
   ![Biography and family facts](.wordpress-org/screenshot-2.png)
3. The descendant tree rooted at Franz Karl von Habsburg.
   ![Descendant tree](.wordpress-org/screenshot-3.png)
4. The family calendar showing birthdays and anniversaries in December.
   ![Family calendar](.wordpress-org/screenshot-4.png)
5. The alphabetical index of people in the demo family.
   ![All pages](.wordpress-org/screenshot-5.png)
6. GEDCOM and content import/export tools.
   ![Import and export](.wordpress-org/screenshot-6.png)
7. A person’s page on mobile with the fact box expanded.
   ![Mobile biography with expanded facts](.wordpress-org/screenshot-7.png)

## Changelog

### 2.2.1
- Improve relative selection with faster autocomplete, clearer labels, and birth-date filtering.

### 2.2.0
- Add free-form Contact blocks and a searchable family contact directory.
- Add pinning, shuffling and an option to exclude yourself from the family history widget; show personal relationships, stub status and recorded facts.
- Add interactive tree display controls, fullscreen, touch panning and pinch zoom, and reveal siblings from ancestor branches.
- Improve descriptions of distant relatives and former partners using recorded relationship endings.
- Allow selecting “This is me” when creating a person and finding Familypedia entries in the editor’s link search.
- Fix interactive tree controls after panning and HTML entities in people’s names.

### 2.1.0
- Add an interactive family tree with expandable family cards, plus relationship diagrams and an ancestor fan chart powered by [Agentree](https://github.com/pmaiorana/agentree).
- Connect your account to a person with “This is me” and explore how relatives are related to you.
- Add a family history widget with filters for stub pages and portraits.
- Improve homepage guidance, imported biographies, stub notices and review tools.
- Validate family relationships, distinguish people with the same name and synchronize marriage details between spouses.

### 2.0.0
- Adopt the Familypedia app interface.
- Add reviewed migration of existing wiki pages, settings and legacy URLs.
- Add an optional wiki homepage for signed-in members.
- Preserve whole-site privacy, existing bio shortcodes and saved wiki blocks.

### 1.2.0
- Add automatic infoboxes with structured marriages data.
- Add cross-wiki settings, allowing infoboxes to link to the same person or page on peer wikis.
- Add a Family Wiki menu and virtual calendar pages.
- Add citizenships and cache family wiki data for performance.
- Add wedding anniversaries to the family calendar.
- Add a Family Tree block.
- Add GEDCOM import and export support, including a review step for large files.
- Add a content export/import alongside GEDCOM, carrying related child pages along with a person.
- Fix a cross-wiki privacy leak.

### 1.1.9
- Translated family fact fields to German.
- Lots of translation fixes.
- Fix translation loading to translate.wordpress.org.
- Redirect to the front page after logging in.
- Improve output escaping.

### 1.1.0
- Update metadata storage.

### 1.0.0
- Initial version

### Contact details

Add a **Contact** block to a person’s page for addresses, phone numbers, email, links and notes. Its contents are ordinary paragraphs and lists, with no required fields or format rules. Select existing paragraphs and choose the Contact transform to wrap them.

**Contacts** in the app menu lists contact blocks from published person pages in name order. Search by name or any contact text. Changes on the person’s page appear in the directory automatically. The directory uses the app’s family access requirement and excludes password-protected pages until unlocked.

### Shared family views

Administrators can open **Sharing** in the Familypedia menu to see a table of
saved views. Search for a person to find views that include them. Click a view’s
name to edit it, use **Copy password** to copy its password, or choose **New shared view** to create a password-protected, read-only
view without WordPress accounts. Choose a base person to position the selectable tree. Your own person page is the default base
when you have selected “This is me.” Changing the base never changes which people
are shared.
The selectable tree starts from the base person, and checkboxes show who is shared.
Each person has a compact actions menu to add or remove their ancestors or descendants,
and Undo restores previous selection changes. Filter by name, show only selected
people, or collapse branches without changing who is shared. Adjust individual
people before saving. The base person can remain unchecked.
A live interactive tree below the selector previews the checked people. Saving
stores exactly the checked people.

The editor displays the share password so you can send it to relatives, with a
Show/Hide control and guidance for longer passphrases. Passwords saved before
this display was added must be entered once (or replaced) to make them visible.
Retrievable passwords are encrypted with the site secret; visitor login still
uses the password hash. Saving an unchanged password keeps existing sessions.

Save the view, then send relatives the normal `/familypedia/` address and the
view’s password. Logged-out visitors enter the password there; it selects their
shared view. Every share must have a different password. Signed-in editors keep
the regular full app. Open the address in an incognito window to try a share.
Visitors can browse the existing tree, profiles,
related pages, contacts, calendar, and reunions attended by included people.
Shared pages use wp-app’s existing logged-out header with only Familypedia’s
read-only navigation, its usual app icon, and **Close shared view** in the menu.
The shared homepage uses the standard highlights, family tree and recent updates
for the selected people. Older generated share URLs continue to work and move
to the normal app address.
Use **Pause all sharing** on the overview to block all shared links, including
existing visitor sessions, while keeping the saved views. **Enable sharing**
restores access. **Delete shared view** in the editor removes that view and
disables its link. Changing the password invalidates existing sessions. Browser sessions last one week and can be closed from the shared view.

The selection controls which records are browsable. Article text, photos, and
reunion descriptions are shared as written, including references to other people;
this feature does not redact content or protect direct WordPress upload URLs.
