=== ShelterKit Pets ===
Contributors: jeromewincek
Tags: pets, adoption, animal shelter, rescue, animals
Requires at least: 6.9
Tested up to: 7.2
Requires PHP: 8.1
Stable tag: 3.5.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Adoptable pet listings and printable kennel cards for animal shelters — add pets by hand, from a spreadsheet, or sync from Petstablished.

== Description ==

ShelterKit Pets puts your shelter's adoptable animals on your own website as a custom post type, then gives you a full set of blocks to display and filter them on the front end — so the listings live on your domain, get indexed by search engines, and match your theme, rather than sitting inside a third-party embed.

Add animals by hand from the WordPress editor, import them from a spreadsheet, or connect a Petstablished account and have them imported and kept up to date automatically. All three work the same on the front end, and they can be mixed — a sync only ever touches the pets it imported itself.

Kennel cards print straight from the same records, so the card on the kennel and the listing on your website never disagree — and nobody retypes an animal's details into a word processor.

Built on the modern WordPress stack — the Abilities API, Block Bindings, and the Interactivity API — so the front end is reactive (favorites, compare, filters, galleries) with no build step required.

Petstablished is the supported platform today; support for additional shelter-management platforms (such as Shelterluv) is planned. No platform account is required — the plugin works standalone.

ShelterKit Pets needs a block theme, such as Twenty Twenty-Five, for its pet pages. On a classic theme, pet blocks placed on a page and kennel cards still work, but a pet's own page shows only its description; see the FAQ.

**Features**

* Printable kennel cards: pick the animals, choose a size, print. Four to a sheet, two to a sheet, or one per page. A bonded pet's card names the animal it must be adopted with.
* The card's design is a block template part — rearrange it once in the Site Editor and every card follows.
* Choose which details each card carries: every attribute and health field has its own switch, so a card read from a corridor can drop what a web page has room for.
* Add pets by hand in the WordPress editor — adoption fee, health, and compatibility details in grouped sidebar panels.
* Import a spreadsheet, photos included, with a preview of every row before anything is written. Export to CSV or JSON in the same format, for editing or as a backup.
* Optional batched sync from Petstablished, with an admin progress UI and WP-Cron scheduling.
* Pet blocks: cards, listing grid, slider, filters, gallery, attributes, health, compatibility, comparison, favorites, adoption CTA, and more.
* Patterns for an adoptable pets page and a "Meet our pets" section, with favorites and comparison ready to use. The pets page is offered whenever you create a page.
* Adoption call-to-action links to the pet's Petstablished application form, an internal page of your choice, or a downloadable PDF application.
* Taxonomy filtering (species, breed, age, size, sex, color, coat and status) plus URL-driven compatibility filters (good with dogs/cats/kids, house-trained, hypoallergenic, declawed). A breed or color link anywhere on the site opens the pet archive with that filter applied.
* Block Bindings connect block attributes to pet data.
* Anonymous favorites and side-by-side comparison that work without a login.
* A pet you no longer list keeps its address: an adopted pet's page says it found a home, any other says only that the pet is no longer listed, and search engines are told the page is gone.
* Toast notifications confirm favorites, comparison, and sharing actions — visible on screen and announced to screen readers.

This plugin is not affiliated with, endorsed by, or sponsored by Petstablished, Adopt-a-Pet, RescueGroups.org, Shelterluv or Petfinder. Those names are trademarks of their respective owners and are used here only to describe compatibility.

Of the shelter platforms named above, only Petstablished is ever contacted. The plugin ships field mappings describing how other platforms name their data, so that support for them can be added later, but nothing in this release sends a request to any of them.

== External services ==

This plugin uses up to three external services, described below, and downloads photos from addresses you give it in a spreadsheet. Without a Petstablished API key, your site's server contacts another site only when you import a spreadsheet with photo addresses, and the only thing a visitor's browser loads from elsewhere is a YouTube video you have added to a pet.

= Petstablished =

The plugin can connect to the Petstablished public API to import your shelter's adoptable pet listings. The connection is **optional** — it is used only if you enter a Petstablished API key.

* **What it does:** retrieves your organization's pet records (name, photos, breed, age, description, and adoption status), and learns which of the pets that left your listings Petstablished has marked adopted.
* **What is sent and when:** your Petstablished public API key, pagination parameters and, if you have chosen **Species to sync**, those species are sent to `https://petstablished.com/api/v2/public/pets`. Requests are made only when you click **Sync Now** in the admin, or on the schedule you configure for the automatic sync (WP-Cron). When a pet you published has left your listings, the sync also sends the same key, pagination parameters and species, with the status Adopted, to the same address, to learn whether it was adopted. Petstablished's answer includes the adopters' details. The plugin keeps only each pet's ID, status and adoption date from it, and stores only the status and date. No visitor data and no personal data from your site are ever sent.
* **Where it goes:** Petstablished (petstablished.com).

Review Petstablished's terms and privacy policy before use:

* Terms of Service: https://petstablished.com/tos
* Privacy Policy: https://petstablished.com/privacy

= Pet photos from Petstablished (Amazon Web Services) =

Petstablished keeps pet photos on Amazon Web Services (currently `s3.us-east-1.amazonaws.com`), and the plugin uses them in two ways. Pets added by hand use only photos from your own Media Library and are not affected.

* **During a sync:** your server copies each imported pet's main photo into your Media Library, so cards and listings are served from your own site. Nothing from your site is sent except what WordPress includes in every request it makes, which names your site's address, and a photo that has not changed is not downloaded again.
* **On a pet's page:** the Pet Gallery block shows an imported pet's other photos directly from Petstablished's storage, so the visitor's browser loads them from Amazon Web Services, which receives the visitor's IP address and browser details.
* **Where it goes:** Amazon Web Services, hosting the photos on Petstablished's behalf. The photos themselves are covered by Petstablished's terms above.
* AWS Privacy Notice: https://aws.amazon.com/privacy/

= Photo addresses in an imported spreadsheet =

A spreadsheet imported under **Pets → Import** can give each pet's photos as web addresses, in `image` and `gallery` columns. Your server downloads each photo into your Media Library so it is served from your own site.

* **What is sent and when:** a request for each photo address in the file, made only after someone who can import pets confirms the import, a few at a time in the background. A photo already in your Media Library, or downloaded by an earlier import, is not requested again. Nothing from your site is sent except what WordPress includes in every request it makes, which names your site's address.
* **Where it goes:** wherever each address points, which is chosen by whoever prepared the spreadsheet, not by the plugin. Only public `http` and `https` addresses ending in an image file are accepted. An address on your own network is refused, and the preview lists any address that will not be downloaded.

= YouTube =

When a pet has a YouTube video — imported from Petstablished, or added by hand in the editor — the Pet Gallery block shows it in an embedded player from `youtube-nocookie.com`, YouTube's privacy-enhanced mode.

* **What is sent and when:** the visitor's browser loads the player from YouTube as the video scrolls into view, which gives YouTube the visitor's IP address and browser details. Pages for pets without a video load nothing from YouTube.
* **Where it goes:** YouTube (Google).
* YouTube Terms of Service: https://www.youtube.com/t/terms
* Google Privacy Policy: https://policies.google.com/privacy

== Installation ==

ShelterKit Pets needs a block theme for its pet pages. If yours is a classic theme, **Tools → Site Health** says so and explains what still works.

1. Upload the plugin folder to `/wp-content/plugins/`, or install it through the Plugins screen in WordPress.
2. Activate the plugin through the **Plugins** screen.
3. Go to **Pets → Add New** and enter your first animal — name, photo, description, and the species/breed/age/size details in the sidebar panels.
4. Add the pet blocks to your pages and templates from the block inserter.

Using Petstablished? Instead of step 3, go to **Pets → Settings**, enter your public API key under **Petstablished**, save, and click **Sync Now** to import your listings. Optionally enable scheduled syncing to keep them current.

Until the first pet is added, the **Pets** list shows these steps as a checklist, linked to each screen, with a button that makes a ready-to-publish pets page. Once there are pets, the steps still to do stay above the list until they are done or you dismiss them. They are also under **Help** on every plugin screen, next to a link to the support forum.

== Frequently Asked Questions ==

= Do I need a Petstablished account? =

No. You can add pets by hand from the WordPress editor — name, photo, description, species, breed, age, size, sex and color, plus adoption fee, health and compatibility details. Every block works the same either way.

If you already keep your animals in a spreadsheet, **Pets → Import** will take it in one pass rather than making you retype it. And if you do use Petstablished, connect it and your listings are imported and kept up to date automatically.

= Does it work with my theme? =

With any block theme, such as Twenty Twenty-Five: each pet gets a page of its own with its photos, details and adoption button, the pets page lists them all with filters, and visitors can compare pets side by side. These pages are block templates, and only a block theme uses them.

On a classic theme, some things still work: pet blocks placed on a page, including the **Adoptable pets page** pattern, and printing kennel cards. But a pet's own page shows only its description, the pets page is the theme's plain list of posts, and **Compare** leads to that list instead of a comparison. **Tools → Site Health** tells you which kind of theme you have.

= Can the blocks use my shelter's colors? =

Yes. Set a **Brand color** under **Settings → Shelter Details**, and every pet block uses it for buttons, links, selected filters and highlights, as other ShelterKit plugins do. To give one block a different color, select it and choose **Accent** on the block's **Styles** tab; a color from your theme's palette follows the theme if the palette changes later. With neither set, the blocks use your theme's button colors, and on a classic theme a blue.

Text on buttons in your Brand color is white or black, whichever is easier to read on it. A block's own Accent always gets white text, so pick a shade dark enough to read: its Accent panel warns you when white text on it falls below the usual contrast guideline.

= Can I make the text in a block bigger or smaller? =

Yes, in the five main blocks: Pet Listing Grid, Pet Slider, Pet Details, Pet Comparison and Pet Card. Select the block, open its **Styles** tab and choose a **Font size**; all the text in the block follows it, in proportion. The blocks inside Pet Details, such as its gallery and buttons, follow Pet Details' size.

= I have a spreadsheet of animals. Can I upload it? =

Yes. Save it as CSV ("CSV UTF-8" in Excel is best, but Excel's older CSV format and semicolon-separated files work too) and go to **Pets → Import**. Photos come in too: put each pet's photo address in an `image` column, and more in a `gallery` column separated by `|`; they download after the import, in the background. Column headings are matched loosely, so "Good with dogs?" finds the right field and you do not have to rename anything; only a name column is required. You get a preview showing how each column will be read, which you can change, and exactly what will be added, changed or skipped. Nothing is written until you confirm, and what you confirm is the file you previewed.

Re-uploading a corrected sheet updates the animals already on the site rather than duplicating them, matching on microchip number or, in a file exported from this site, on each pet's id. Imported pets count as hand-entered, so a later sync from a connected platform will never overwrite or unpublish them. A pet synced from a platform is never changed by an import; edit it on the platform.

**Pets → Export** produces a file in the same format, so an export can be edited in a spreadsheet and imported straight back. Descriptions come out as plain paragraphs, and a pet's several breeds or colours are separated by `|`. To keep a complete backup, include unpublished pets: each keeps its post status, so importing the file into an empty site does not publish drafts. Each pet's main photo travels as its address in an `image` column.

= Can I mix pets from a platform, a spreadsheet and the editor? =

Yes. Each pet records where it came from. A sync only ever updates the pets it imported itself, so hand-entered pets are never overwritten and never removed when an animal leaves the platform. Fields on imported pets are read-only in the editor, because the platform is the source of record for them. A synced pet is shown only if its status is one you choose under **Pets → Settings** (Available, Adoption Pending and On Hold by default), and only available pets offer the adoption application. To take a synced pet off the site, hide it on the platform: the next sync republishes one drafted in WordPress. **Species to sync**, on the same screen, limits which animals are synced; empty syncs every species.

= Can I print kennel cards? =

Yes. Go to **Pets → Kennel Cards**, choose the animals and a size, and print. Cards are built from the same records that drive your website, so they cannot drift out of step with what visitors see.

The design is a block template part. Open **Edit card design** to rearrange it in the Site Editor — move the photo, add or remove details, put your shelter's contact information in the footer — and every card printed afterwards follows the new layout.

= Can volunteers update pets without access to the rest of the site? =

Yes. Give them the **Pet Staff** role under **Users**. Pet Staff can add and edit every pet, upload photos, set breeds and the other pet details, and print kennel cards. They cannot edit pages or posts, moderate comments or change settings. Spreadsheet import and export, Settings and Shelter Details stay with administrators.

Pets have permissions of their own, separate from posts. When you update from 3.0, each role keeps the pet access it had: Editors edit every pet, Authors add pets and edit their own, and Contributors submit pets for review. A role editor plugin can change that, or give pet access to any other role.

= Something on my kennel cards is cut off. What do I change? =

A card prints in a fixed space, so if an animal's details run longer than that space the bottom of the card is trimmed — and because the shelter's contact line sits at the foot of the card, that is usually the first thing to go. Long breed names and long age wording are the common causes.

The fix is to show fewer things rather than to make them smaller. On the print screen choose **Edit card design**, select the **Pet Attributes** block, and switch off the details you do not need on a card someone reads from a corridor — Coat Pattern and Weight are the usual candidates. The **Pet Health** block has the same switches, plus two settings that save more room than anything else: **Which to show**, set to "Only what is true", and turning off **Show Yes/No wording** so the tick and cross stand on their own. Neither affects screen readers, which read the answer either way.

Every card printed afterwards follows the change. If you would rather keep all the detail, printing one animal per page gives roughly twice the room.

= I edited the card design. Why do card fixes in an update not reach me? =

Because the design is now yours. The moment you change the kennel card in the Site Editor, WordPress saves your version to the site's database and stops using the one shipped with the plugin — that is what lets your layout survive every future update.

The trade-off is the other direction: improvements we make to the shipped card, including fixes to how it fits the page, do not reach a card you have customised. If you have edited the design and an update's notes describe a printing fix you are not seeing, that is why.

If an update changes the shipped card after you edited yours, **Pets → Kennel Cards** and **Tools → Site Health** say so. To take the new version, click **Restore the shipped design** on Kennel Cards: your edited design moves to the trash and the shipped one comes back. Note anything you want to redo first. To keep your design as it is, click **Keep my design**, and the reminder stops until the shipped card changes again. Your shelter's contact details are stored separately under **Settings → Shelter Details** and are not affected.

= Can I choose which health details appear on a pet? =

Yes. Select the **Pet Health** block and use the sidebar: Spayed/Neutered, Vaccinations, House Trained, Special Needs, Hypoallergenic and Declawed each have their own switch. Declawed only ever shows for cats, whatever the switch says.

**Which to show** decides how unanswered questions are treated. "Known answers only" hides anything not recorded, which is the default. "Everything" shows those as unknown, which is useful on an intake sheet. "Only what is true" lists just the answers that apply to that animal, which reads well on a printed card because everything on it is a fact about the animal in front of you.

= Does the sync run automatically? =

You can enable automatic syncing on a schedule under **Pets → Settings**. It runs through WP-Cron. You can also sync on demand at any time with the Sync Now button.

= Will syncing delete pets that are no longer in Petstablished? =

No. A pet that is no longer in Petstablished's listing is unpublished (set to draft) on the next sync, and the Pets list says why. If it comes back, the next sync publishes it again. Nothing is deleted, and pets added by hand or from a spreadsheet are never touched by a sync.

= What do visitors see at the address of a pet we no longer list? =

If the pet was adopted, a page saying it found a home, under its name, with the pets still waiting. For any other pet you have published, one neutral page, "This pet is no longer listed", the same for every pet: it does not name the pet or say whether it was returned, transferred or euthanized. Both tell search engines the page is gone (410), so the address drops out of search results, and a pet listed again gets its page back. Edit them in the Site Editor as the **Adopted Pet** and **Unlisted Pet** templates; a classic theme shows its own "page not found" instead.

A pet counts as adopted only if its status says so. When a pet synced from Petstablished leaves your listings, the sync asks Petstablished whether it was adopted, and gives it that status only if Petstablished says so. Every other pet gets the neutral page. A pet you never published, a private pet and one in the trash get the ordinary "page not found". You see the pet itself while signed in, so sign out, or use a private window, to see what visitors see.

= Can another website show our adoptable pets? =

Yes. Published pets are public through the WordPress REST API, so a supporter's site can feature them and link to each pet's page here. When one of those pets stops being listed, that site can ask whether it was adopted, and say it found a home only if it was. It learns nothing else about a pet you no longer show: not whether it was returned, transferred or euthanized. A pet you never published is never reported at all. Developers: see the `petsync/check-adoptions` ability. The `petsync_adopted_statuses` filter turns it off, or adds statuses of your own that mean adopted.

= Is a build step required? =

No. The blocks use the WordPress Interactivity API and ship as ready-to-run source — no compilation needed.

= How should I back up my pets? =

Back up the database as often as the rest of your site. Every pet's details live there. A sync can recreate the pets it imports from Petstablished, but nothing can recreate the ones you added by hand or from a spreadsheet.

Back up your Media Library folder (`wp-content/uploads/`) too. Photos you uploaded yourself, gallery images included, exist only there. A synced pet's main photo is a file there as well, but if it goes missing, the next sync downloads it again from Petstablished for as long as your account is active.

**Pets → Export**, with unpublished pets included, gives you a spreadsheet of every pet that imports straight back into an empty site. It records each pet's main photo by its address, so an import on a new site downloads them again while the old site is still online. Gallery images are not in the export.

= What happens to my data if I delete the plugin? =

By default, deleting the plugin keeps your data — imported pets, settings, and template customizations all stay in place, so you can delete and reinstall without losing anything. Only temporary state (the sync schedule and caches) is cleaned up. To remove the plugin's data on deletion instead, enable **Delete all data when this plugin is deleted** under **Pets → Settings** first. That deletes every pet however it was added, the pet categories, your kennel card design changes, the plugin's settings, the Pet Staff role and the pet permissions, and visitors' saved favorites and comparisons. Imported pets can always be re-fetched with one Sync Now; pets you entered by hand or from a spreadsheet exist only in WordPress, so keep the default unless you mean it.

Pet photos are kept either way. They are ordinary Media Library items and may be in use elsewhere on your site, so delete any you no longer want from **Media → Library**, where they show as unattached.

== Screenshots ==

1. Your adoptable animals on your own site, indexed by search engines and matching your theme. Visitors filter by species, breed, age, size and temperament.
2. Kennel cards printed straight from the same records that drive the website, four to a sheet. Nothing is retyped, so the card on the kennel and the listing online cannot disagree.
3. Choose the animals, choose a size, print. Cards for a whole run of kennels in about a minute.
4. Every animal gets a full page: photo gallery, health, temperament, and a way to apply.
5. Add an animal by hand — adoption fee, health and temperament in grouped panels in the editor. No platform account is needed for any of it.
6. Already keep your animals in a spreadsheet? Upload it and see exactly what will happen before anything is written — every row checked, every column matched, nothing changed until you say so.
7. Compare animals side by side, so a family can weigh up two dogs without losing track of either.
8. Already using Petstablished? Connect it and your listings are imported and kept current on a schedule you choose.

== Changelog ==

= 3.5.0 =
* Changed: pet blocks use the accent every ShelterKit plugin shares: your Brand color under Settings → Shelter Details, or with none your theme's button colors. The Adopt card on a pet's page follows it too, including saved cards whose colors nobody changed.
* Changed: the search engines setting has moved to Settings → Shelter Details, and stays on if it was. Shelter Details also takes your social media profiles now, for core's Social Icons block.
* Changed: Site Health's contact details check and the kennel card's contact line come from Shelter Details. An edited kennel card design shows a one-time notice that the shipped design changed.
* Fixed: text on and in the accent color is readable whatever the Brand color, the kennel cards' "Adopt me!" banner included, and form field edges are easier to see.
* For developers: `Petsync_Blocks`' color helpers and `Petsync_Site_Health`'s contact check are deprecated; use `ShelterKit_Profile`'s. `Petsync\Schema\Animal_Shelter` is removed.

= 3.4.0 =
* Fixed: in the editor, a Pet Card in a Query Loop of pets said "Block rendered as empty". It now previews its pet, and says what it needs when there is no pet to show. Pet Slider's similar pets mode previews the same way.
* Fixed: status and species badges were hard to read on most themes. Their text now meets the usual contrast minimum, in darker shades that keep their meaning: Available is still green, Adopted still blue.
* For developers: `Petsync_Blocks::NAMESPACE` is deprecated, because PHP 8.6 warns about a constant with that name. Use `Petsync_Blocks::BLOCK_NAMESPACE`, which has the same value. The old name goes in the next major release.

= 3.3.0 =
* Security: updating trims Petstablished records stored before 1.0.0, which for an adopted pet held the adopter's name, email address and phone number.
* New: the address of a pet you no longer list answers 410 Gone: an adopted pet gets a page saying it found a home, any other pet a neutral "no longer listed" page. Edit them in the Site Editor as Adopted Pet and Unlisted Pet.
* New: the sync marks a pet adopted, with its adoption date, when Petstablished lists it as adopted.
* New: a Brand color in Shelter Details, and an Accent color and a font size on the main pet blocks' Styles tab.
* New: paragraphs, headings and buttons can show the shelter's name, address, phone, email, website or Tax ID, with three Shelter patterns. Shelter Details gains a Tax ID field.
* Changed: Shelter Details is now Settings → Shelter Details, shared by every ShelterKit plugin. The old address leads there.
* Changed: greys, borders and panels follow the theme, so pet blocks suit dark styles, and there is one default blue.
* Changed: Pet Slider's card gap and corners use the standard Block spacing and Radius settings. Existing sliders look the same.
* Fixed: a synced pet with a quote in its name or special needs lost its Petstablished details, and backslashes were removed from names, descriptions and terms. The next sync puts affected pets right.
* Fixed: a removed pet's address could redirect to a different pet with a similar name.
* Fixed: saving Shelter Details with ShelterKit Donations deactivated erased the Tax ID.

= 3.2.0 =
* New: a Help tab on every Pets screen, explaining what the screen is for and what on it is easy to miss. Pet Staff see only what they can do.
* New: block patterns: an "Adoptable pets page" with the grid, filters, compare bar and favorites button, and "Meet our pets" for a home page.
* New: the getting-started checklist can create the pets page and print a test card, and stays as a "Next steps" box after the first pet until the shelter's details and pets page are done.
* New: Site Health checks for missing shelter details, a failing or stalled Petstablished sync and a classic theme, and a ShelterKit Pets section under Site Health → Info for support requests.
* New: Kennel Cards says when an edited card design is missing changes from an update, and can restore the shipped design in one click.
* New: a Live Preview of the demo shelter on this page, and a short "What's new" note on the Pets screens after an update like this one.
* Changed: ShelterKit Pets says it needs a block theme. On a classic theme a pet's own page, the pets page and the comparison never worked.
* Changed: the Sync Log shows its trigger, outcome and counts in words, and several setting descriptions are clearer.
* Fixed: on a site with a page cache, visitors' favorites and comparisons were mixed up between visitors or lost, and Favorite and Compare failed on day-old cached pages.
* Fixed: the Pet Filters block filtered nothing, and its counts included adopted pets.
* Fixed: Favorite and Compare did nothing in a post, on a classic theme's page or in a footer.
* Fixed: favorites and comparisons kept counting pets that were removed, and two quick clicks kept only the second pet. Adopted pets stay on both lists, labeled.
* Fixed: the Pets menu, the pet editor's fields, the templates and the text the front-end scripts write stayed in English on a translated site.
* Fixed: Pet Staff were offered the card design they cannot change.

= 3.1.0 =
* New: a Pet Staff role, for volunteers who add pets, upload photos and print kennel cards without access to the rest of the site. Pets now have permissions of their own, and every existing role keeps the pet access it had.
* New: Mark adopted and Print kennel card on each row of the Pets list.
* New: a getting-started checklist on the empty Pets list, and a Getting started Help tab on every plugin screen.
* Changed: Pets → Sync Settings is now Pets → Settings, with a General and a Petstablished section.
* Changed: every block has a description and an icon, and all 21 are listed under Pet Blocks in the inserter. Blocks now offer the style options they already applied.
* Changed: code that checks `edit_posts` to decide who may work with pets should check `edit_vcps_pets`.
* Removed: Pet Details' Layout Style setting, which changed nothing on the page. Pet Details saved with it keep working.
* Fixed: an index-size kennel card could print without the shelter's contact details. The footer now always prints, and a card too long for its cell leaves off its last rows and is marked on screen.
* Fixed: in a wide window, the kennel card preview was drawn taller than the printout.
* Fixed: the Kennel Cards screen took on the theme's fonts.
* Fixed: a typo in Quick Edit could create a new status. Status and Species are now dropdowns.
* Fixed: a pet with no photos showed no badges on its own page.
* Fixed: default button, heading and link texts stayed in English on a translated site.
* Fixed: Pet Listing Grid's filter switches did not save, and parts of Pet Details could not be added back once deleted.
* Fixed: Pet Breadcrumb's labels and separator, and Pet Tagline's separator, could not be changed in the editor.
* Fixed: pet pages loaded their scripts twice.
* Fixed: Kennel Cards' prompt to add the shelter's details linked to a screen some people could not open.
* Tested with WordPress 7.2.

= 3.0.0 =
* Removed: updating straight from a version before 2.2.0. Install 2.2.0 first and open any admin page, then update to 3.0.0. A site that skips that step keeps its pet data as it was, and administrators see a notice saying what to do.
* Fixed: on WordPress 7.2, the favorites window opened empty.
* Fixed: the "Continue viewing" link on the comparison page could be made to point at another site. It now goes only to one of your published pets. Comparison links shared before this version still open, without that link.
* Fixed: a PDF adoption application kept off the server, as with offloaded media, no longer shows an empty "()" where its size goes.

= 2.2.0 =
* Fixed: on a site where another plugin uses a `pet_*` taxonomy, such as `pet_breed`, installing this plugin could move that plugin's terms into its own. A new install now runs no upgrade steps, and deleting the plugin leaves other plugins' taxonomies alone.
* Changed: when another site asks whether a pet was adopted, it gets an answer only for pets your site has published at some point.
* Changed: `wp shelterkit-pets export` prints to the terminal only, and the `--file` option is gone. Redirect the output instead: `wp shelterkit-pets export > pets.csv`.

= 2.1.0 =
* New: another site that features your pets, such as a supporter's blog, can ask whether a pet that is no longer listed was adopted, so it says the pet found a home only when it did. Nothing else about an unlisted pet is shared, and the `petsync_adopted_statuses` filter turns it off.
* Fixed: a bad request to the plugin's REST routes is answered as the caller's error (400), not as a server failure (500).

= 2.0.0 =
* New: import photos from a spreadsheet. Photo addresses in `image` and `gallery` columns are downloaded in the background.
* New: export can include unpublished pets, for a complete backup that restores drafts as drafts.
* New: choose which species to sync from Petstablished. Leave it empty to sync every species.
* New: kennel cards name the animal a bonded pet must be adopted with.
* Changed: a synced pet is shown only if its status is one you choose (Available, Adoption Pending and On Hold by default), and only an available pet offers the adoption application. The Pets list says why a pet is not shown.
* Changed: the import preview is now the confirmation step, with a dropdown to change how each column is read.
* Changed: a breed, color or other pet term link opens the pet archive filtered to that term.
* Changed: the pet taxonomies are named `vcps_pet_*`. Page addresses and the REST API keep the old names; code that queries `pet_breed` and the others by name needs the new ones.
* Removed: the `wp shelterkit` WP-CLI commands. Use `wp shelterkit-pets`.
* Fixed: newly synced pets were missing from compatibility filters such as "Good with dogs".
* Fixed: a pet back in Petstablished's listing stayed a draft, and pets still listed could look stale after a week.
* Fixed: an export of synced pets could not be imported back, and re-importing an export emptied galleries and descriptions and published drafts.
* Fixed: a bonded pet could be shown as bonded with its littermates, and names entered by hand did not mark a pet bonded.
* Fixed: after a database was restored without the uploads folder, synced pets' photos never came back.
* Fixed: a favorited pet's heart never filled, and pet pages logged a PHP notice on sites with debugging on.

= 1.6.0 =
* Security: microchip numbers could be read by any visitor through the REST API and the plugin's public abilities, although no page showed them. They are now visible only to people who can edit the pet.
* New: 25 block settings that existed but could not be changed, across the Pet Comparison, Pet Filters and Pet Gallery blocks.
* Changed: WP-CLI commands are now `wp shelterkit-pets export`, `import` and `migrate`. The old `wp shelterkit` names still work, with a warning.
* Changed: the automatic sync is scheduled only once a Petstablished key is entered, so sites without one no longer log a failed sync every evening.
* Fixed: the Pet Details block's editor interface failed to load on many sites.
* Fixed: the gallery's Show Thumbnails and Enable Lightbox settings did nothing.
* Fixed: Pet Slider font choices were ignored on the front end when the font name contained quotes, as most theme fonts do.
* Fixed: editor translations never loaded, so the block settings stayed in English.
* Fixed: two PHP notices on every pet page when debugging is on.
* Fixed: two "Shelter Details" screens appeared when a second ShelterKit plugin was installed.
* Fixed: "Delete all data" left trashed pets, unfinished drafts and two settings behind. Pet photos are deliberately kept in the Media Library, and the setting now says so.

= 1.5.0 =
* New: settings for Coat Pattern, Special Needs, Hypoallergenic and Declawed, which the blocks already honoured but the editor never offered — this is why cards kept printing Coat Pattern after Coat was switched off.
* New: choose which health answers to show — known answers only, everything including unknown, or only what is true of the animal.
* New: option to drop the "Yes"/"No" wording beside each health icon and rely on the icon alone. Useful on printed cards. Screen readers are unaffected either way.
* Fixed: half-page kennel cards printed one per sheet instead of two, doubling the paper for every batch. The preview looked correct because it was using a different measurement from the printed page.
* Fixed: a full-page card was the half-page card with the bottom half of the sheet left empty. The photograph now takes the full width of the page.
* Fixed: the "some pets may no longer be available" notice appeared inside a pet's card on the print screen, pushing that card's details off the bottom.

= 1.4.0 =
* Fixed: printed kennel cards were cut off at the bottom, losing the shelter's name, address and phone number — the part of the card someone needs most. Reprint any cards you have already made.
* Fixed: photographs cut off the animal's head. Photos on cards are now square and cropped from the top, which keeps the face.
* Changed: the coat row no longer appears on printed cards. It was blank for every dog and repeated the breed for nearly every cat. It is unchanged on the animal's own page, and can be switched back on for cards in the Site Editor.
* Changed: more room for long names on the card, and the "Adopt me!" badge now sits under the name.
* Tested against WordPress 7.1.

= 1.3.1 =
* Fixed: the "Search engines" setting under Pets → Shelter Details would not save, so the structured data added in 1.3.0 could not be switched on. If you tried, turn it on again.

= 1.3.0 =
* New: **Pets → Shelter Details** — enter your shelter's address, phone and email once and they appear wherever the shelter identifies itself, including on printed kennel cards.
* New: optional structured data describing your site as an animal shelter. If you already use an SEO plugin it refines what that plugin says rather than competing with it. Off until you switch it on.
* Fixed: kennel cards printed with the placeholder text "Add your shelter's phone, email and address here" unless the card design had been edited by hand. Cards now use Shelter Details, and print nothing there until it is filled in. Reprint any cards you have already made.

= 1.2.0 =
* New: the kennel card design now previews against a real animal while you edit it, instead of showing an empty card. Choose which animal from Pets → Kennel Cards.
* Fixed: printed kennel cards broke words across lines — "Spayed/Neutere d". Reprinted cards will look correct.
* Fixed: sharing a comparison link showed "Compare Pets (0)" and cleared the recipient's own saved comparison. Their list is now left alone, and the count matches what is on screen.

= 1.1.1 =
* Fixed: "Bonded Pair" badges were missing from pet listings, sliders and the favourites modal. The badge showed on an animal's own page but nowhere else, so a bonded pair looked adoptable separately in exactly the places visitors browse. Affects sites upgraded to 1.1.0; no data was lost and no re-sync is needed.

= 1.1.0 =
* Renamed to ShelterKit Pets. Stored data is unaffected — placed blocks, pets, and their details all carry over.
* New: import pets from a spreadsheet. Pets → Import takes a CSV, matches your column headings loosely so you need not rename anything, and shows a preview before writing. Re-uploading a corrected sheet updates rather than duplicates.
* New: export pets to CSV or JSON from Pets → Export, in the same format the importer reads.
* New: `wp shelterkit migrate`, so a database upgrade can be run deliberately with `--dry-run` first.
* New: a notice when your adoption platform stops listing an animal, so a pet that quietly vanishes from the feed is visible.
* Pet photos are now capped at 1600px and generate only the sizes the plugin renders, cutting the media a shelter stores by about 39%. Existing photos are untouched.
* Fixed: a portable export left out every pet's description. If you took an export before this release, please re-export.
* Fixed: the photo lightbox could open behind the page.
* Fixed: hand-entered pets did not appear in compatibility filtering.
* Kennel-card printing now requires the Editor role.

= 1.0.0 =
* Initial public release.
* Printable kennel cards from Pets → Kennel Cards, in three sizes, with the card design editable as a block template part.
* Pets can be created entirely by hand — no Petstablished account required. Adoption, health and compatibility details are entered in grouped panels in the editor sidebar.
* Imported and hand-entered pets can coexist: each pet records its source, so a sync only ever updates or removes the pets it imported itself.
* Optional batched sync from the Petstablished public API with admin progress UI and WP-Cron scheduling.
* Pet custom post type with taxonomy and compatibility filtering.
* Block library: pet card, listing grid, slider, filters, details, gallery, actions, attributes, health, compatibility, comparison, compare bar, favorites (toggle and modal), adoption CTA, adoption action, adoption fee, breadcrumb, tagline, notifications toast, and back-to-top.
* Adoption action supports three modes: Petstablished application form, internal page link, or PDF download.
* Anonymous favorites and comparison via the Interactivity API, with toast confirmations.
* Built on the WordPress Abilities API and Block Bindings.

== Upgrade Notice ==

= 3.5.0 =
Without a Brand color, pet blocks now take your theme's button colors; set one under Settings → Shelter Details. The search engines setting has moved there too, and stays on. An edited kennel card design shows a one-time notice. Purge your page cache after updating.

= 3.4.0 =
Pet Cards preview their pet in the editor, and status badges are easier to read on every theme. For developers: Petsync_Blocks::NAMESPACE is deprecated; use Petsync_Blocks::BLOCK_NAMESPACE.

= 3.3.0 =
Shelter Details is now Settings → Shelter Details. Old Petstablished records holding adopters' details are trimmed. A pet you stop listing now gets a page saying whether it found a home. New Brand color, Accent and font size for pet blocks. Purge your page cache after updating.

= 3.2.0 =
Purge your page cache after updating: cached pages mixed up visitors' favorites and comparisons, and the fix needs fresh pages. Also new: Help tabs on every Pets screen, block patterns, Site Health checks, and a Pet Filters block that now filters. Needs a block theme.

= 3.1.0 =
New Pet Staff role: volunteers who add pets and print kennel cards no longer need to be Editors, and existing roles keep their access. Index-size kennel cards now always print the shelter's contact details; reprint any that came out cut off. Sync Settings is now Pets → Settings.

= 3.0.0 =
Updating from a version before 2.2.0? Install 2.2.0 first and open any admin page, as 3.0.0 cannot convert older data. Also fixes the favorites window opening empty on WordPress 7.2, so install this before updating WordPress.

= 2.2.0 =
Fixes a new install taking over another plugin's pet_* taxonomies. Other sites now hear whether a pet was adopted only for pets you have published. WP-CLI: export no longer takes --file; redirect its output instead.

= 2.1.0 =
Other sites that show your pets can now ask whether a pet that is no longer listed was adopted, and learn nothing else about it. To share nothing, return an empty array from the petsync_adopted_statuses filter.

= 2.0.0 =
Synced pets are now shown only if Available, Adoption Pending or On Hold. An edited kennel card won't get the new bonded-pair line: see the FAQ. Developers: taxonomies are now vcps_pet_* (update pet_breed etc. in code), and `wp shelterkit` CLI is gone; use `wp shelterkit-pets`.

= 1.6.0 =
Security: any visitor could read pets' microchip numbers through the REST API. They are now visible only to staff. Also fixes the Pet Details block editor and adds 25 block settings. WP-CLI commands are now `wp shelterkit-pets`; the old names still work for now.

= 1.5.0 =
Half-page cards printed one per sheet instead of two, and a full-page card left half the sheet empty. Both fixed — reprint any cards made at those sizes. If you have edited the card design in the Site Editor, these fixes will not reach you: see the FAQ.

= 1.4.0 =
Printed kennel cards were cut off at the bottom, losing your shelter's name, address and phone number, and photographs were cutting off the animal's head. Both fixed — reprint any cards you have made. Also adds WordPress 7.1 support.

= 1.3.1 =
The "Search engines" setting added in 1.3.0 would not save. If you tried to switch structured data on and it did not stick, this is why — update and switch it on again.

= 1.3.0 =
Kennel cards were printing placeholder instructions unless you had edited the card design. Enter your details under Pets → Shelter Details, then reprint. Also adds optional structured data for search engines.

= 1.2.0 =
Fixes two visitor-facing bugs. Sharing a comparison link used to clear the recipient's own saved comparison list, and printed kennel cards broke words across lines. Both are fixed; reprint any cards made with 1.1.x.

= 1.1.1 =
Fixes missing "Bonded Pair" badges in pet listings. If you have bonded pairs and upgraded to 1.1.0, update — the badge is currently missing everywhere except each animal's own page.

= 1.1.0 =
The plugin is renamed to ShelterKit Pets. Your pets, photos and placed blocks carry over untouched. If you have taken a CSV or JSON export before now, re-export it — descriptions were missing from the portable format.

= 1.0.0 =
Initial public release.
