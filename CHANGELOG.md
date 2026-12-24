# Changelog

All notable changes to this project are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

### Fixed
- **A pet with no photo shows a paw, not a broken image.** The compare bar
  drew an image with no source for such a pet, which browsers showed as a
  broken image with the pet's name squeezed inside its circle. Pet Slider
  did the same on its cards, its large hero photo and the hero's thumbnail
  strip. Both now show a paw in the photo's place, as the pet listing does.
  (#257)
- **A pet's page leaves out sections with nothing under their heading.** The
  About, Health and Story headings printed even when the pet had no details,
  health information or description to go under them, so a pet entered by
  hand could show "Health" or "Meet Biscuit" over empty space. A section with
  only its heading is now left out. A section someone added their own text
  or image to stays, also in an edited template. (#258)
- **Pet Slider's hero arrives filled in, before its script runs.** The page
  came with no photo, no pet name or details, a counter reading " / 2" and
  "Meet Me" buttons that linked nowhere, until the script filled them in.
  So a slow connection showed an empty hero first, and visitors without
  JavaScript, and link previews, never saw the pet. The slider's cards came
  without their favorite and compare buttons' pressed state, and the
  compare bar with every slot empty. The server now works out the same
  values the scripts do, so all of it arrives as the script would show it.
  (#261)
- **Pet Slider's hero favorite and compare buttons work.** Clicking the heart
  or compare button under the pet the hero showed did nothing: no favorite
  was saved and nothing was added to the comparison. The buttons looked for
  the pet where the slider never puts it. They now pass the pet the hero
  shows, and the card buttons pass their card's pet the same way. (#263)
- **Favorite and compare buttons arrive with their text and state, before
  the scripts run.** On a pet's page, the Favorite and Compare buttons came
  with only their icons: no text, no screen reader label, and no sign that
  the pet was already saved. Pet Comparison's heading read "Compare Pets
  ()", the favorites counts came empty, and the gallery's full-size view
  came without its photo or counter. On block themes the compare bar also
  showed, empty, at the edge of the page until its script hid it. The
  server now works out the same values the scripts do for every Pets
  block, so each arrives as the script would show it. (#264)
- **Every pet status shows its color.** The status badge on a pet's page
  and Pet Card's status label took their color from the status's name, so
  Adoption Pending and On Hold got none. The page's badge fell back to a
  gray below the 4.5:1 contrast guideline, and Pet Card's label had no
  background over the photo. Renaming a status lost its color the same
  way. Both now follow the status's slug, and a status with no color of
  its own, On Hold included, gets an opaque blue-grey. (#267)
- **Narrowing a shared comparison keeps it.** Removing a pet from a
  comparison someone shared took it out of the visitor's own saved
  comparison instead, and showed what was left of that. A visitor with no
  comparison of their own lost the whole thing and landed on the pet
  archive, and one with a comparison of their own was shown that instead.
  Share copied the visitor's own comparison too, not the one on screen.
  Both now work on the pets on screen. The visitor's own saved comparison
  only loses a pet when it holds the same pets. (#268)
- **Keyboard focus stays where a keyboard user can find it.** Pressing Tab
  in the favorites modal moved on to the page behind it, and once focus
  had left, Escape no longer closed the modal. The modal is now a native
  dialog: focus stays inside, the page behind it can't be reached, and
  Escape always closes it. Closing it returns focus to what opened it,
  the Favorites Toggle included, and removing a favorite moves focus to
  the next pet's button. Escape in Pet Actions' share menu now returns
  focus to the Share button, and removing a filter chip or clearing the
  filters moves it to the next chip or to the results count. Each of
  these used to drop focus to the top of the page. (#269)
- **Favorites modal cards fit the modal.** A pet with a long breed line,
  such as "Boxer / Labrador Retriever Mix · Adult · Female", made every
  card as wide as that line. At desktop width the modal cut off its second
  column, and on a phone the right side of every card. Cards now fit, and
  a long line ends in "…", as it was meant to. (#276)
- **Clicking a pet in the favorites modal no longer throws an error.** A
  pet's link, or a bonded partner's, logged "Cannot read properties of
  undefined" in the browser console. The link still worked, but the modal
  didn't close first. It now closes, unless the link opens in a new tab
  or window. (#277)
- **The pet listing's counts follow the results on screen.** After a
  filter, a search or "Show all pets" updated the listing without a page
  load, the "No pets match your filters." message and the Favorites
  button's count still followed the first page. A search with no results
  showed no message, "Show all pets" left the message above every pet,
  and the button could say "(4 of 5)" over pets that weren't favorites,
  or "Showing favorites (4)" over none. Both now follow each update.
  (#275)
- **Menu dropdowns stay on top of Pets' blocks.** Pet Slider's arrows and
  badges painted over the theme's menu dropdowns. On narrower screens, so
  did a pet page's buttons on the photo and Pet Comparison's remove
  buttons, and Pet Actions' share menu could too. The remove buttons also
  scrolled over a sticky header. Each block now keeps its layers to
  itself: they still sit on top of the block's own content, and nothing
  else. (#271)
- **Filter chips, pet names and back to top read correctly to screen
  readers.** Each chip under the pet listing's filters was announced as a
  list item rather than a button that removes the filter. The chips are
  now buttons in a list, with "Clear all" in it too. Pet Listing Grid's
  pet names were level 3 headings with nothing at level 2 above them; they
  are now level 2, and a new "Pet name heading level" setting picks
  another level for a grid under a section heading. The pet page
  templates printed back to top after the footer, outside the page's
  landmarks; it's now inside the main content. (#270)
- **Two Pet Actions blocks on one pet page each open their own share
  menu.** With a second Pet Actions in Pet Details, such as one on the
  photo and one beside the details, neither Share button opened its menu:
  both blocks kept the menu's state in the pet's shared data, so one
  block's click opened it and the other block's code closed it straight
  away. Each block now keeps its own menu and "Copied!" state, and still
  shares the pet's favorite and compare state. (#281)

## [3.5.0] - 2026-12-23

### Added
- **Social media profiles in Shelter Details.** Settings → Shelter Details
  has a "Social media" section for nine services. Core's Social Icons block
  can link to them, and a "Shelter social links" pattern shows an icon for
  each one filled in (shelterkit-profile#10).
- **A Shelter Details section in Site Health → Info,** listing which
  details are filled in, never what they hold, and the accent's colors
  (shelterkit-profile#15).
- **The address and phone on one line** for any paragraph, heading or
  button, from Shelter Details' block bindings (shelterkit-profile#14).

### Changed
- **Pet blocks share one accent with every ShelterKit block.** Shelter
  Details 1.6.0 prints it: the shelter's Brand color, or with none, the
  theme's own button colors (shelterkit-profile#12). Pets no longer prints
  its own Brand color style. A block's own Accent still wins inside it.
  - **Without a Brand color the blocks change color** on a theme with a
    `theme.json`: they take its button colors instead of its "primary"
    color or the blue. On Twenty Twenty-Five and Twenty Twenty-Four that is
    near-black, on Twenty Twenty-Three lime with black text, on Ipsum dark
    grey. A classic theme keeps the blue.
- **The Adopt card on a pet's page follows the accent** instead of its fixed
  navy gradient, and its button reverses the card's colors. With no accent
  at all it stays navy. (#233)
  - **Saved Adopt cards follow it too.** Every release before 3.5.0 wrote
    the navy gradient and white text into the card, so a pet template
    saved in the Site Editor, or an Adopt block in a post, kept them.
    Migration 15 takes exactly those colors off, in templates, patterns
    and posts. A card whose colors staff changed keeps them, and
    revisions are left alone.
- **Structured data comes from Shelter Details.** The optional
  `AnimalShelter` description for search engines is now Shelter Details'
  own (shelterkit-profile#13), so a site with only ShelterKit Donations or
  Events can have it too. Its setting moves from Pets' settings to
  **Settings → Shelter Details**. It prints what it did, plus the
  shelter's social media profiles once they are filled in there.
  Migration 16 carries the setting over: a site that had it on keeps it
  on.
- **The contact details check in Site Health is Shelter Details' own**
  (shelterkit-profile#15). It says the same on every site with a
  ShelterKit plugin. Pets' section of Site Health → Info no longer lists
  the contact details, which Shelter Details' own section covers.
- **The kennel card's contact line comes from Shelter Details**, with the
  same text: the address and phone on one line (shelterkit-profile#14).
  - **An edited kennel card design shows the "behind" notice once.** The
    shipped design changed, so Pets → Kennel Cards and Site Health offer
    to restore it. An edited card keeps working as it is, because Pets'
    older binding source still prints the same line.
- **Pets' `petsync/shelter` binding source hands over to Shelter
  Details.** Blocks already bound to it keep their text. It is now listed
  as "Shelter Details (older)" in the editor, and differs in three small
  ways:
  - its `contact` key becomes `address_phone`, which also shows a town
    without a street address;
  - a button whose link is bound to the phone, email or website calls,
    writes or opens it;
  - an unknown key keeps the block's saved text.
- **Shelter Details is now 1.8.0.** Its screen's introduction no longer
  mentions kennel cards, since it now also runs without Pets. Pets works
  beside the ShelterKit Shelter Details plugin too: on a site with both,
  the newer copy loads.

### Deprecated
- **`Petsync_Blocks::block_color()`, `hex_color()`, `brand_color()` and
  `brand_color_css()`.** Use `ShelterKit_Profile::block_color()` and
  `ShelterKit_Profile::brand_color()`, shared by every ShelterKit plugin.
  Pets no longer calls them, and nothing prints `brand_color_css()` any
  more. They stay until the next major release, with
  `Petsync_Blocks::NAMESPACE` (#240).
- **`Petsync_Site_Health::PROFILE_TEST` and `test_contact_details()`.**
  Use `ShelterKit_Profile::SITE_HEALTH_TEST` and
  `ShelterKit_Profile::site_health_contact_details()`. Pets no longer
  registers the test, and the method returns Shelter Details' result.

### Removed
- **`Petsync\Schema\Animal_Shelter`.** Shelter Details steps aside while
  a class by that name exists, so it could not stay as a deprecated alias.
  Its setting key in Pets' settings stays, unused, so a downgrade finds it.

### Fixed
- **Text on the accent is readable on any Brand color.** Buttons, selected
  filters and badges on the accent put white text on a dark color and black
  text on a light one, chosen to reach 4.5:1 on the color and on its hover
  shade. They were always white, which a light Brand color or a light theme
  color such as Twenty Twenty-Three's lime made unreadable. A block's own
  Accent keeps white text. (#216)
- **Text in the accent color is readable.** Links, back links, hovered
  names and outline buttons in the accent take the text color Shelter
  Details 1.7.0 works out for the page (shelterkit-profile#21). Without one,
  they mix 70% of the accent with the text around them, as ShelterKit
  Donations does. A dark style's light text no longer sits in a dark accent,
  and a light Brand color no longer turns links pale on white. A block's own
  Accent gets a text color worked out for it too. The active compare
  buttons keep the accent, because they set a light blue background of
  their own. (#216)
- **The "Adopt me!" banner on kennel cards is readable on any theme.** It
  takes the shared accent and the text chosen for it, like the pet blocks,
  instead of the theme's "primary" color with white text, which was
  unreadable on Twenty Twenty-Three's lime. With no accent it stays teal.
- **Field edges are stronger.** Text fields and selects draw their edge at
  70% of the text color instead of 60%, so it reaches the 3:1 WCAG asks for
  controls in 23 of the 25 color variations of Twenty Twenty-Four, Twenty
  Twenty-Five and Ipsum, up from 17. Twenty Twenty-Five's Afternoon and
  Morning stay just short, because their own body text is low-contrast.
  ShelterKit Donations' field edges use the same share. (#252)

## [3.4.0] - 2026-12-21

### Added
- **`Petsync_Blocks::BLOCK_NAMESPACE`**, the prefix of every block name,
  script handle and style handle Pets registers (`petsync`). Pets now uses
  it in place of `Petsync_Blocks::NAMESPACE`.

### Deprecated
- **`Petsync_Blocks::NAMESPACE`.** Use `Petsync_Blocks::BLOCK_NAMESPACE`,
  which has the same value. PHP 8.6 deprecates a class constant called
  `namespace`, so on PHP 8.6 declaring it prints a deprecation notice on any
  request that loads the block class. Pets no longer reads it, but code
  outside Pets may, so it stays until the next major release (#240).

### Fixed
- **Pet Card shows its pet in the editor.** In a Query Loop of pets on a
  page or post, every Pet Card previewed as "Block rendered as empty",
  because the preview asked for the page rather than the pet. It now
  previews the pet, and where there is no pet to show it says what the
  card needs. Pet Slider's similar pets mode previews against the pet it is
  placed with in the same way. (#219)
- **Status and species badges are readable on every theme.** Their text now
  reaches 4.5:1 against its background, as WCAG asks. Available and New,
  white on the theme's light green, measured 2.0:1; they and the other
  badges keep their meaning in darker shades: green, blue, deep orange,
  purple and blue-grey. The Bird badge keeps its orange with dark text. The
  pet page's photo badges are opaque, so a light photo no longer washes
  them out. Pet Health's Yes and No text is mixed toward the theme's text
  color, so it reads on light and dark styles alike. (#217)

### Internal
- `bin/bump-version.php` and the config validator's version checks (8 and 12)
  are replaced by `bin/versions.php`, the version script the ShelterKit
  plugins share from jwincek/shelterkit-dev v1.2.0. A new "Version
  consistency" CI job and the release run `bin/versions.php check`, which
  covers what checks 8 and 12 did. It also checks that `Requires at least` and
  `Requires PHP` agree between the plugin header, `readme.txt` and
  `composer.json`, that Plugin Check runs on `Tested up to`, that
  `CHANGELOG.md` and `readme.txt` have an entry for the version, and that no
  `.asset.php` hard-codes one. `bin/versions.php set X.Y.Z` writes the same
  files the old script did, and also dates `CHANGELOG.md`.
- The release steps are now shared with the other ShelterKit plugins, in
  `release-plugin.yml` from jwincek/shelterkit-dev, which `release.yml` calls
  at a pinned version. They run as before: tag on `main`, version checks, the
  config validator, the build, the GitHub Release, then the WordPress.org
  deploy. New: `readme.txt`'s `Stable tag` is checked against the tag as well,
  the zip is kept with the workflow run, and a pull request that changes the
  release setup or the version gets a dry run that publishes nothing.
- `bin/install-wp-tests.sh` is now a copy of the script shared in
  jwincek/shelterkit-dev 1.1.0, made and checked by the new
  `bin/sync-shelterkit-dev.sh` and a new CI job, along with the shared
  `bin/check-screenshots.sh`. The test installer's default WordPress version
  is now 7.2; CI always names one. The release workflow's pin moves to
  v1.1.0, which changes nothing in it.
- `bin/build-dist.sh` is now the build script shared in jwincek/shelterkit-dev
  v1.3.0. It builds the same files as before. The top-level allowlist and the
  required files move to `build-allow` and `build-require` in
  `composer.json`. A failed build now lists every problem at once, and the
  build also fails when a block's `block.json` is missing from it. The
  release workflow's pin moves to v1.3.0.
- CI now runs the checks the ShelterKit plugins share from `ci-plugin.yml`
  in jwincek/shelterkit-dev, which `ci.yml` calls at the same pinned version
  as the release steps. Those jobs are now named "Shared CI / ...", and a new
  "CI passed" job fails when any job fails, so branch protection needs to
  require only that one. The Config Contract Validator stays Pets' own. New:
  PHPUnit also runs on PHP 8.6 with WordPress 7.2, `php -l` runs on every PHP
  version from 8.1 to 8.6, Plugin Check runs on WordPress 7.2, and the release
  checks that every built PHP file parses on PHP 8.1. `bin/versions.php` reads
  the WordPress versions CI tests from `ci.yml`'s `wp-versions`. Both
  workflows' shelterkit-dev pins move to v1.4.0.
- Tests no longer print PHP 8.5 and 8.6 deprecation notices: one
  `setAccessible()` call is gone, and the test helpers that call private
  sync and kennel card methods pass `null` to `ReflectionMethod::invoke()`
  for static ones. A new test checks that `Petsync_Blocks::NAMESPACE` still
  equals `BLOCK_NAMESPACE`; it goes with the constant.
- Code comments and tests no longer name a particular shelter or use its
  pet records. The figures the comments cite stay, the bonded-pair and
  attribute tests use invented names and record IDs, and the Shelter
  Details tests use an invented shelter's name, address and phone.

## [3.3.0] - 2026-12-18

### Security
- **Petstablished records stored before 1.0.0 are cut down when you
  update.** Until 1.0.0 the sync kept each pet's whole Petstablished record,
  more than 250 fields, among them internal notes, euthanasia records and,
  for an adopted pet, the adopter's name, email address and phone number.
  Since then it has kept only the 28 fields the plugin reads, but it trims a
  stored record only when it rewrites the pet, which a pet that has left the
  feed does not get. The 1.0.0 upgrade guide's script that cleared the
  old records was removed in 3.0.0. Updating now trims every stored record,
  drafts and trashed pets included (migration 14). What pets show does not
  change, and the next sync does not rewrite any pet because of it.
  Hand-entered and imported pets have no record and are not touched. (#226)

### Added
- **The address of a pet you no longer list says what became of it, as far
  as the shelter wants told.** It used to be the theme's "page not found",
  though search results and links people shared still pointed there. A pet
  that was adopted now gets a page saying it found a home, under its name,
  with the pets still waiting. Every other pet you have published gets one
  neutral page, "This pet is no longer listed", the same for each of them:
  it does not name the pet or say whether it was returned, transferred or
  euthanized. Both pages answer **410 Gone** and are marked `noindex`, so
  search engines drop the address rather than count it as a broken page, and
  a pet listed again gets its page back at once. A redirect to the pets page
  was considered and rejected: search engines treat a removed page that
  redirects to a listing as a soft 404, and the visitor is not told why they
  landed there. The rules are those `check-adoptions` already gives other
  sites, so the two cannot disagree. A pet you never published, a private
  one and one in the trash still get the ordinary "page not found", so an
  address cannot reveal a pet the site never showed. Edit the pages in the
  Site Editor as the **Adopted Pet** and **Unlisted Pet** templates. A pet
  counts as adopted only if its status says so. (#223)
- **A synced pet that was adopted gets its found-a-home page.**
  Petstablished's feed has sent only Available pets since February 2026, so
  an adopted pet just dropped out of it, as a returned, transferred or
  euthanized pet does. Every one of those drafts still said Available, and
  every one showed the neutral page. Now, after a sync that fetched the whole
  feed, the sync asks Petstablished for its pets marked Adopted. A draft gets
  that status only when its own record is on that list with that status.
  Leaving the feed is never taken to mean adopted, and nothing is recorded
  about why a pet that wasn't adopted left. Those records carry the
  adopters' names, email addresses and phone numbers. Each is cut down to
  the pet's ID, status and adoption date as soon as it is read, and only
  the status and date are stored. Nothing else reaches the database or the
  sync log. The list is sorted by ID, so the sync reads only the pages where
  its drafts' IDs would be, not the whole list (38 pages for a shelter with
  about 3,700 adopted pets), at most 20 a sync, and requests nothing when no
  draft needs looking for. Only pets the site published are looked for:
  once, then on every sync for 60 days after leaving the feed.
  Staff see "Adopted on December 3, 2026, according to Petstablished"
  beside the draft, and the Sync Log counts the pets marked adopted. If the
  feed lists the pet again, the feed's status wins. A shelter that shares no
  adoptions (the `petsync_adopted_statuses` filter returning nothing) is
  never sent the records. (#224, #225)
- **Font size for the main pet blocks.** Pet Listing Grid, Pet Slider,
  Pet Details, Pet Comparison and Pet Card have **Typography → Font size**
  on their Styles tab, and all the text inside the block follows it in
  proportion. The blocks inside Pet Details follow Pet Details' size. With
  no size chosen every text size is exactly as before: measured on about
  36,000 elements over four themes and both screen widths, and on the
  kennel card sheet. A size given to one of these blocks in Global Styles
  still changes only the block's own text, not the text inside it. Pet
  Slider's own name and meta size settings work as before. (#169)
- **Brand color, in Shelter Details.** One color for buttons, links,
  selected filters and highlights in every pet block. Shelter Details warns
  when white text on it falls below the 4.5:1 contrast guideline, since
  buttons print white text on it. It is stored with the shelter's other
  details, which ShelterKit Donations shares. On a site with both plugins,
  this plugin's newer copy of Shelter Details runs the screen, so the field
  is there now. ShelterKit Donations uses the color from its next release.
  (#168)
- **A Tax ID (EIN) field in Shelter Details,** which ShelterKit Donations
  added for its receipts. With structured data switched on, it is described
  as the shelter's `taxID`. (#111)
- **The shelter's details in any block.** Paragraphs, headings and buttons
  can show the shelter's name, address, phone, email, website or Tax ID,
  through the "Shelter Details" binding in the block's settings. The text
  follows Shelter Details when it changes, and a block bound to a detail
  that is blank is left out of the page. Three patterns in a new "Shelter"
  category use it: contact details, contact buttons, and a copyright line
  with the Tax ID.
  This came with the shared Shelter Details code, release 1.5.0.
- **An Accent color for each pet block,** on the block's Styles tab. It wins
  over the Brand color inside that block and the blocks in it, such as
  Pet Details' buttons. A color from the theme's palette is stored by name,
  so the block follows the theme if the palette changes. The panel warns
  when white text on the color is hard to read. 13 blocks have it: every
  block that uses an accent. (#168)

### Changed
- **The shared Shelter Details code is now synced from its own repository.**
  `includes/shelterkit/` is release v1.5.0 of
  [shelterkit-profile](https://github.com/jwincek/shelterkit-profile), made by
  `bin/sync-shelter-profile.sh`, and a CI job fails if the copy differs from
  that release.
- **Shelter Details moved to Settings → Shelter Details.** It used to sit in
  the menu of whichever ShelterKit plugin carried the newest shared code, so
  on a site with Pets and Donations it could move between Pets and
  Donations as either updated. It now always lives under Settings. The old
  Pets → Shelter Details address leads there, and the checklist, Kennel
  Cards and Site Health links follow it. Pets' Getting started Help tab is
  no longer shown on that screen, since it is shared by every ShelterKit
  plugin.
- **One default blue.** With no Brand color or Accent chosen, and a theme
  without a "primary" color (Twenty Twenty-Five, Twenty Twenty-Four, Ipsum
  and Twenty Twenty-One among them), the blocks used two blues, `#007cba`
  and `#2271b1`, and two darker shades. They now use `#2271b1`, which gives
  white text 5.2:1 rather than 4.6:1, and `#135e96` for hover. (#168)
- **Themes with a "primary" color but no "primary-dark",** such as Twenty
  Twenty-Three: hover and pressed states used WordPress's blue beside the
  theme's color. They now use a darker shade of the theme's own color, and
  so do the Pet Details adoption button, which was always blue, and the
  slider's selected thumbnail. Twenty Twenty-Three's lime is light enough
  that white button text on it is hard to read, before this change and
  after; a darker Brand color fixes that. (#168)
- **Greys, borders and panel backgrounds follow the theme.** They used to
  come from theme color names that mean something different in each theme,
  or from fixed light greys. Now they are worked out from each block's own
  text color, so they suit light themes, dark style variations and dark
  sections alike. On Ipsum's After Hours style and Twenty Twenty-Five's
  Evening, panels that showed up as white boxes with pale text are now dark.
  On a test page holding every block, the text below the 4.5:1 contrast
  guideline fell from 98 to 46 elements on the first and from 100 to 48 on
  the second. Muted text is now 90% of the text color: the lightest whole
  percentage that passes that guideline, on a panel, in 23 of the 24 theme
  palettes measured. The 24th, Twenty Twenty-Five's Afternoon, has body text
  at only 5.3:1, so no lighter shade of it can pass there. Form fields get
  a darker edge than other borders, matching Twenty Twenty-Five's own
  fields. (#170)
- **Twenty Twenty-Four: tighter buttons, filter pills and gaps.** The plugin
  asked for the theme's smallest spacing step, which is 16px in Twenty
  Twenty-Four and does not exist in the other themes tested, where the
  plugin's own 4–8px applied. Those sizes are now written out, so cards and
  filters look the same on Twenty Twenty-Four as elsewhere. (#170)
- **Pet Slider's card gap and corners use WordPress's standard settings.**
  Its own Card Gap and Card Border Radius sliders are gone. In their place
  are **Dimensions → Block spacing** and **Borders → Radius** on the Styles
  tab, which offer the theme's spacing sizes, any unit, and a different
  radius for each corner. A slider saved with the old settings looks the
  same: the editor shows its values in the new controls and stores them
  there at the next save, and the front end honours them until then.
  Values set for Pet Slider under Styles → Blocks now apply too. With
  nothing set, the cards keep their 16px gap and 12px corners, measured
  identical on four themes at both screen widths. Every block theme tested
  offers both controls; a classic theme such as Twenty Twenty-One offers
  neither, so there a slider keeps its saved values or the defaults. (#171)

### Fixed
- **A synced pet with a quote in its name or special needs shows its
  Petstablished details.** The sync stored each pet's Petstablished record
  with its backslashes taken out, so a quote (a pet named Biscuit "Bis", or
  a special-needs note quoting a medication) left a record that could not
  be read back. That pet showed none of the details read from it, such as
  compatibility, special needs, the adoption fee and the photo gallery, and
  dropped out of the pet grid's filters, good with dogs among them. A line
  break in special needs came back as the letter "n". The record is now
  stored as Petstablished sent it. (#227)
- **A pet whose record was stored before that fix is put right by the next
  sync.** The sync skips a pet whose Petstablished record has not changed,
  and it skipped the damaged ones too, so such a pet kept missing its
  details, or showing an "n" for a line break, until the shelter edited it
  on Petstablished. The sync now also checks that the stored record matches
  the one Petstablished sends, and rewrites the pet once if it does not; the
  Sync Log counts it as updated. No photo is downloaded again. A pet
  Petstablished no longer lists is put right if it is listed again, since
  until then the sync has no copy of its record to repair it from. (#228)
- **A backslash in a synced pet's name or description is kept.** The sync
  saved both with their backslashes taken out, so a description signed off
  with `¯\_(ツ)_/¯` showed `¯_(ツ)_/¯`. A pet already affected is put right
  by the next sync, as long as Petstablished still lists it. (#229)
- **A backslash in a pet's breed, colour or other term is kept**, whether
  the term came from the sync or from a spreadsheet import. Both saved it
  without the backslash, so a colour typed as `Black\White` became
  `BlackWhite`. A term already affected is renamed the next time the sync
  or an import gives a pet that value, which puts right every pet that has
  it. Its slug stays the same, and so does every link and filter that uses
  it. A term you have renamed yourself is left alone. (#230)
- **A pet's address no longer leads to a different pet.** For a pet no
  longer listed, or moved to the trash, WordPress redirected its address
  permanently to any listed pet whose address started the same way. Shelters
  reuse names, so a shared link for an adopted Luna opened `luna-2`, another
  dog, with nothing to say so. Pet addresses are no longer guessed at; other
  posts and pages are unchanged. An address a pet had before its slug was
  changed redirected to a `?p=` address that showed "page not found"; it now
  answers as the pet's current address does. (#223)
- **Saving Shelter Details while ShelterKit Donations was deactivated
  erased the Tax ID** that Donations had stored. Saving now keeps every
  detail, including ones only a newer ShelterKit plugin knows about. (#111)
- **Muted text that was hard to read.** Some labels used a pale blue-grey
  from WordPress's default palette, at about 2:1 against white. (#170)
- **Buttons, fields and menus inside pet blocks take the page's text
  color.** Browsers give them black text by default, which disappeared on
  dark themes. (#170)
- **The current page number below the pet grid stays readable under the
  pointer.** Hovering it swapped its accent background for a grey that hid
  its white number. Only the page links react to the pointer now, not the
  current page, the ellipsis or a disabled Previous or Next. (#170)

## [3.2.0] - 2026-12-12

### Added
- **A Help tab for each Pets screen.** The Pets list, Statuses, Kennel Cards,
  Import, Export, Settings and Sync Log each get a short tab, before Getting
  started, on what the screen is for and what on it is not obvious: what a
  status changes, what Mark adopted leaves in place, which blocks work on a
  kennel card, how to bring photos in with a spreadsheet, what an export
  leaves out of a backup, how to read the Sync Log. A tab describes only what
  its reader can do: Pet Staff get no card design tab, and a screen they
  cannot open is named, not linked. Statuses a shelter has renamed are called
  by their new names, and Petstablished is mentioned only on a site that
  syncs. A test fails when a screen is added under Pets without a tab. (#186)
- **Block patterns: "Adoptable pets page" and "Meet our pets".** Both are
  under ShelterKit Pets in the inserter. The pets page holds the Pet Listing
  Grid with its filters, plus the compare bar, favorites button, notices and
  back-to-top button that a pets page needs and that a hand-built page tends
  to miss; it is offered in the "Choose a pattern" window whenever a page is
  created. "Meet our pets" is the Pet Slider, with its own link to every
  pet, for a home page or anywhere else. Neither names a theme's colors or
  font sizes, so neither breaks when the theme changes. (#187)
- **The checklist does its steps, and outlasts the first pet.** "Show them on
  your site" has a **Create an Adoptable Pets page** button: it makes a draft
  page from the pattern and opens it in the editor, and once there is a draft
  it offers that draft instead of a second page. Once a pet is published,
  "Print kennel cards" has **Print a test card**, which opens Kennel Cards
  with the newest pet ticked. The checklist used to go with the first pet,
  just as an admin trying the plugin with one pet still had the shelter's
  details and the pets page to do. Now the steps stay above the Pets list in
  a "Next steps" box until both are done or the user dismisses it. It is
  shown only to users who can do one of them, so Pet Staff do not get it.
  The dismissal is kept per user and deleted on uninstall. (#188)
- **Site Health checks and a ShelterKit Pets section in Site Health Info.**
  Tools → Site Health now recommends filling in the shelter's contact
  details when pets exist and they are missing, since kennel cards then
  print without a way to reach the shelter. On a site that syncs from
  Petstablished it reports a sync whose newest Sync Log entry is an error,
  and a scheduled sync that has not run for three days. None of these is
  ever marked critical. The Info tab gets a ShelterKit Pets section to copy
  into a support request: version and schema, pets by status and how many
  are synced, whether Petstablished is set up (never the key itself), the
  schedule, the last sync and its log entry, the card design and whether the
  theme is a block theme. (#189)
- **Kennel Cards says when an edited card design is missing changes, and
  restores the shipped one in one click.** When the Kennel Card is first
  edited in the Site Editor, the plugin notes which shipped design it
  started from. If a later update changes the shipped card, Kennel Cards
  and Site Health say the edited design is missing those changes, and
  Kennel Cards offers **Restore the shipped design**, which moves the edited
  design to the trash after a confirmation, and **Keep my design**, which
  stops the reminder until the shipped card changes again. A design edited
  before this release has no note, so it is reported once as possibly
  missing changes until restored or kept. Only users who can edit the
  design see either button. (#189)
- **A Live Preview on the WordPress.org listing.** The listing can open
  ShelterKit Pets in WordPress Playground, in the browser, with the demo
  shelter's sixteen animals already in place, so a shelter can try the pet
  list, kennel cards and the public pets page before installing anything.
  It shows to everyone once the preview is made public on WordPress.org.
  (#190)
- **A short "What's new" note on the Pets screens after an update.** When an
  update changes how people work, the Pets screens say so once, in a sentence
  or two, until each person closes it. Each note goes only to the people it
  concerns: Pet Staff hear about their own work, administrators about
  settings. Most updates have no note and show nothing. A new install, and
  anyone added after the update, sees none. This release's notes point out
  the new Help tabs, the Site Health checks and Restore the shipped design.
  (#191)

### Changed
- **ShelterKit Pets now says it needs a block theme.** Its pet page, pets
  page and comparison are block templates, which a classic theme never
  uses: there a pet's own page shows only its description, the pets page is
  the theme's plain list of posts, and Compare leads to that list. Pet
  blocks on a page and kennel cards still work. The readme, the plugin's
  description and a new FAQ say so, Tools → Site Health recommends a block
  theme when a classic one is active, and on a classic theme the checklist's
  "Show them on your site" step suggests a page with the Pet Listing Grid
  instead of linking the pets page, and its button no longer promises a
  comparison. (#196)
- **The Sync Log shows its trigger, outcome and counts in words.** It printed
  the stored values (`cron`, `partial`) in English on every site, and the
  counts as `C: 2 · U: 3 · N: 11 · R: 1 · E: 1`. They now read Scheduled,
  Partial and "Created 2 · Updated 3 · Unchanged 11 · Removed 1 · Errors 1",
  and can be translated. (#186)
- **Clearer descriptions on Settings and Export.** Sync Interval says that
  scheduled syncs run through WP-Cron, so a quiet site can sync late. Batch
  Size says it applies to Sync Now only, and when to lower it. Export's Source
  options are "Added by hand or from a spreadsheet" and "Synced from
  Petstablished", where they said "Entered by hand" and "Synced from the
  provider". (#186)

### Fixed
- **On a site with a page cache, visitors' favorites and comparisons were
  mixed up or lost.** A page cache stores a page as it was rendered for one
  logged-out visitor, with that visitor's lists in it, and serves it to the
  next ones. The favorites window and the compare bar then saved the page's
  lists as each visitor's own: a new visitor took on someone else's
  favorites, and a returning visitor, served a page cached for someone with
  none, lost theirs. Now a logged-out visitor's lists always come from their
  own cookies, from the server when the page's differ, and the page's lists
  are never saved as theirs. A page asked for by a logged-out visitor with
  saved lists defines `DONOTCACHEPAGE` and sends no-cache headers, so the
  common page cache plugins don't store it. Only a logged-in visitor's page
  carries a REST nonce: a cached page's nonce dies within a day, and
  WordPress refuses a dead one even from a visitor who isn't logged in, so
  every Favorite and Compare on a day-old cached page failed. Two unused
  callbacks in the shared store are gone. (#206)
- **The Pet Filters block filtered nothing.** Apply Filters sent the choices
  as `animal=cat` and `good_with_dogs=yes`, and the pets page's grid reads
  `filter_animal` and `compat_goodWithDogs`, so a visitor always landed on
  every pet. The form now sends the grid's names, and reads them back, so
  the choices stay selected on the filtered page. Its counts were the plain
  term counts, which include adopted pets the grid leaves out, so "Cat (8)"
  found seven; they are now the grid's own counts for the same choices. A
  choice that nothing matches any more stays listed, at 0, where the select
  used to disappear. The block's script read a context the block never
  printed, so every change threw and nothing was announced to screen
  readers; it now only announces each change and opens and closes More
  Filters, which also makes **Start collapsed** work, where More Filters
  opened as soon as the page loaded. A chip lights up when tapped, not only
  after Apply Filters. (#209)
- **Favorite and Compare did nothing in a post, on a classic theme's page,
  and in a template part outside pages.** The global store and its state
  loaded only where the plugin expected a pet block, and its check for one
  in the post, `has_block( 'petsync/' )`, never matched. Without the state,
  every favorite and compare button threw a script error. The check now
  works, and any pet block that renders where the check could not see it,
  such as a synced pattern, a widget or a footer on an archive, loads the
  store itself. (#187)
- **Favorites and comparisons kept counting pets that were gone, and never
  said a saved pet was adopted.** A pet trashed, deleted or set to draft
  stayed in a visitor's lists: the heart badge, the grid's favorites count
  and the compare bar counted it, the bar showed a broken slot for it, and it
  took up one of the four comparison places. The comparison never cleaned
  itself up, because each change replied with the list from before the
  removed pets were dropped, and the browser saved that reply. Both lists
  are now checked whenever they are read, for visitors and signed-in users
  alike, and every reply sends the list as saved. An adopted pet stays on
  both lists, labeled with the shelter's name for the status, in the
  favorites window, the compare bar and the comparison. A list read from a
  cookie also ignores anything that is not a pet ID; a negative number used
  to count as the pet with that number. (#203)
- **Two quick Compare or Favorite clicks kept only the second pet.** A
  visitor's lists are kept in cookies, and the second click's request left
  before the first reply had updated them, so each reply dropped the
  change before it. Changes to a list now go one at a time, and only the
  newest reply is applied. Clicking several pets in a row keeps them all,
  and favoriting a pet, another, then the first again leaves only the
  second, as it should. (#195)
- **Pet Staff were offered the card design they cannot change.** Kennel
  Cards showed them Edit card design, which led to WordPress's "not allowed"
  page, and the picker for the pet the Site Editor shows, which changed a
  setting for the whole site. Both are now for users who can edit the design;
  Pet Staff are told an administrator can change it. (#186)
- **The Pets menu, the category screens and the pet editor's fields can be
  translated.** Their names came from the plugin's JSON config, which the
  translation tools never read, so a site in another language showed "All
  Pets", "Add New Status", "Microchip ID", the editor's panel headings and
  the abilities' names in English. They are now translation calls in
  `Petsync\Core\Labels`, each label a whole phrase ("Add New Pet", not
  "Add New" and "Pet") so a translator can order the words. The config files
  keep only the structure, and the config validator fails when a declared
  name has no translated words or the config holds words of its own. The
  English is unchanged. (#193)
- **Text in the plugin's templates could not be translated.** The templates
  and template parts were `.html` files, read as they were, so a site in
  another language showed the pets page's "Adoptable Pets" heading and
  introduction, a pet page's "About" and "Health" headings and fee note, and
  the kennel card's "Adopt me!" and "See more photos and apply online:" in
  English, and translators never saw them. They are now PHP files that print
  the same markup with their text translated. The pet page's slider no
  longer types "Similar Pets" in English: in Similar Pets mode the Pet
  Slider's default title is "Similar Pets", translated, and the Title
  setting shows it as its placeholder. The English markup is unchanged, so
  Kennel Cards' check for an edited design that is behind the shipped one
  gives the same answers as before, in any language. A template someone has
  edited in the Site Editor keeps the text it was saved with. Validator
  check 23 fails on text written straight into a template, or on an `.html`
  template. (#180)
- **Text the front-end scripts write could not be translated.** The
  favorites window's badges ("New", "Special Needs", "Bonded Pair"), the
  messages after Favorite and Compare, the Favorite and Compare buttons'
  screen-reader labels, and the announcements for filters, search and
  sorting were English written into the scripts. The scripts now take every
  piece of text from the server, translated, and fill names in through
  placeholders so a translator can order the words. A test fails on English
  added to a script. Other fixes in the same text:
  - Filter announcements read out the internal key ("good_with_dogs filter
    enabled"); they now use the filter's name ("Good with dogs filter on").
  - The grid's favorites button reads "♥ Favorites (3)", or "♥ Favorites
    (2 of 3)" when filters hide some, instead of "♥ 3 saved". A script
    can't choose between a language's plural forms, and a count in brackets
    needs none.
  - The Pet Filters block's favorites button and the favorites window's
    Clear button were empty in the page as sent, until the script ran.
  - In the Pet Filters block's checkbox layout, the "Good with" options
    showed the whole translated label, because the code removed an English
    "Good with " from it. They now have their own translations.
  - The favorites window's server-rendered "Bonded Pair" badge was not
    translatable. (#207)
- **The readme said to reset an edited card design with Reset.** WordPress
  offers Reset only for template parts that come from a theme; for the
  Kennel Card it offers Delete. The FAQ and the Card design Help tab now
  point to **Restore the shipped design** on Kennel Cards instead, which does
  the same in one step. (#186, #189)

## [3.1.0] - 2026-12-08

### Added
- **The Pet Staff role, and permissions of pets' own.** Pets used the
  blog-post permissions, so a volunteer who printed kennel cards had to be an
  Editor, and could then edit every page on the site. An Author who added pets
  could also publish blog posts. Pets now have a capability type of their own,
  `vcps_pet`, and the new Pet Staff role holds its ten capabilities
  (`edit_vcps_pets`, `edit_others_vcps_pets` and the rest) and nothing else
  but `read` and `upload_files`. Pet Staff add and edit every pet, upload
  photos, manage the pet categories and print kennel cards. Spreadsheet import
  and export, Settings and Shelter Details stay with administrators.
  After logging in, Pet Staff land on the pet list, where WordPress would
  have shown them their profile. On a WooCommerce site, anyone who can edit
  pets is let into wp-admin and keeps the toolbar; WooCommerce otherwise keeps
  out anyone who cannot edit posts. (#156)
- **Mark adopted and Print kennel card on the Pets list.** Each row offers
  the two things done to a pet most days. Mark adopted sets the status in one
  click, for a pet entered by hand; a synced pet's status comes from its
  platform. Print kennel card opens Kennel Cards with that pet already ticked.
  (#157)
- **A getting-started checklist on the empty Pets list.** A new site's Pets
  list was an empty table saying "No pets found", with nothing about what
  comes next. Until the first pet is added, it shows four steps instead:
  enter the shelter's details, add the animals (by hand, from a spreadsheet or
  from Petstablished), show them on the site, and print kennel cards. Each
  links to its screen, and a step is ticked once the site shows it done. It
  stays on the Pets list, needs no dismissing, and goes away by itself once
  there is a pet. Checking a step only reads; nothing is saved. A step
  someone's role cannot do is named, not linked, with a note that an
  administrator can do it. (#158)
- **A Getting started Help tab on every plugin screen**, with the same steps,
  and the support forum in the Help sidebar. (#158)

### Changed
- **The editor offers the style options the site already applied.** (#167)
  Most blocks get spacing. Pet Slider and Pet Details get background and text
  color, and Pet Card gets corner radius. All 21 blocks are listed under Pet
  Blocks in the inserter, where eight had been under Widgets. The two
  deprecated blocks stay out of it. Some options are dropped instead of
  offered, because they changed nothing visible:
  - Pet Slider's font size, and Adoption Action's colors and font size, which
    styled only the box around text that sets its own (#168, #169).
  - Pet Slider's font family and Adoption Action's font weight, which
    WordPress never read.
- **A Pet Details added from the inserter is laid out like the one in the
  single-pet template.** It was constrained on the site: each section kept to
  the theme's content width, 645px on Twenty Twenty-Five, with the theme's
  side padding. The editor showed it full width, as the template's copy has
  always been. Pet Details' Layout Style setting caused it, and is removed:
  see Removed. (#174)
- **Pets → Sync Settings is now Pets → Settings**, in two sections. **General**
  holds the data-removal switch, which a shelter adding pets by hand used to
  find on a page titled "Petstablished Sync". **Petstablished** holds the key,
  the sync options and the statuses whose synced pets are published, now
  labelled "Publish synced pets with these statuses": it never governed pets
  added by hand. The Sync Status card and Sync Now appear once a key is
  entered, instead of a red note asking for one. Saving now says "Settings
  saved.", which it never did. The address and the stored settings are
  unchanged. (#159)
- **Every block has a description and an icon, in the editor and on the
  plugin's WordPress.org page.** The page listed 20 of the 21 blocks by title
  alone. WordPress.org skips a block.json that names no editor script, and
  those 20 loaded theirs from a shared file. They now name it. Each block's
  title, description and icon live only in its block.json. The editor had
  shown a second copy, which had drifted from the first. The descriptions are
  rewritten for whoever is choosing a block. The ten blocks that work only
  inside Pet Details or Pet Adoption CTA now say so. Pet Card, Pet Details,
  Pet Listing Grid and Pet Slider shared one paw icon, and now have one each;
  Pet Details keeps the paw. (#165)
- **Each role keeps the pet access it had.** Updating gives every role,
  custom roles included, the pet permissions matching the post permissions it
  holds (migration 13), so Editors still edit every pet, Authors their own,
  and Contributors submit pets for review. A new install gets the same when it
  is activated. It is done once: a pet permission the site later takes away
  from a role stays away, even when the plugin is reactivated. (#156)
- Adding, renaming and deleting breeds and the other pet categories takes the
  permission to edit everyone's pets, `edit_others_vcps_pets`, instead of
  `manage_categories`. Assigning them takes `edit_vcps_pets` instead of
  `edit_posts`. For WordPress's own roles these are the same people as before.
  (#156)
- Kennel Cards takes `edit_others_vcps_pets` instead of `edit_others_posts`,
  and the `petsync/set-pet-gallery` ability `edit_vcps_pets` instead of
  `edit_posts`. Code that checks `edit_posts` to decide who may work with pets
  should check `edit_vcps_pets`. (#156)
- Deleting the plugin with **Delete all data when this plugin is deleted** on
  also removes the Pet Staff role and the pet permissions. The default keeps
  them, with the pets. (#156)

### Removed
- **Pet Details' Layout Style setting, Sidebar or Stacked.** Choosing Stacked
  changed nothing on the page. The setting only chose which blocks a new Pet
  Details starts with, but the block is filled the moment it is inserted, so
  the Stacked arrangement never appeared. The setting was stored under
  `layout`, the name WordPress uses for a block's own layout. A Pet Details
  saved without one, as the inserter left it, got WordPress's layout on the
  site instead of the template's. Pet Details saved with a Layout Style keep
  working unchanged and lose the setting the next time they are saved.
  (#174)

### Fixed
- **A typo in Quick Edit made a new status.** Quick Edit showed Status and
  Species as free text, and WordPress turns a name that matches no term into
  a new term. A volunteer who typed "Adoptd" made a status none of the
  plugin's rules recognise, so the pet stopped taking applications, or a
  partner site never heard it was adopted, and nothing on screen said so.
  Anyone who could edit the pet could do it, Authors included. Status and
  Species are now dropdowns of the terms that exist, in Quick Edit, Bulk Edit
  and the block editor, where a pet could also collect several of each. New
  statuses come from the sync or **Pets → Statuses**; a new species can still
  be added in the editor, as a deliberate step, by anyone allowed to create
  terms. A synced pet's status and species are left to its platform, which
  would put them back on the next sync. Breed stays free text: it is an open
  list. (#157)
- **Kennel Cards' prompt to add the shelter's details linked to a screen that
  refused.** Pet Staff, who print cards, cannot open Shelter Details. And when
  another ShelterKit plugin hosts Shelter Details, it is not under Pets, so
  the link was refused for everyone. The prompt now links to wherever the
  screen is, and only for someone who can open it; anyone else is told an
  administrator can add the details. (#158)
- **Pet Listing Grid's filter switches did not save, and Pet Details' parts
  could not be put back where the template has them.** The editor used a
  second copy of each block's settings, kept in the plugin's JavaScript, which
  had drifted from block.json, the copy the site renders from. Switching off a
  filter under Filter Settings looked done but saved nothing, because the
  editor had no such setting. Pet Gallery, Actions, Attributes, Compatibility
  and Health were allowed only directly inside Pet Details, but the single-pet
  template has them inside Columns. Breadcrumb and Tagline sit directly in Pet
  Details in the template, which Pet Details did not allow. Any of them, once
  deleted, could not be added back. Pet Attributes and Pet Health, which the
  kennel card uses on their own, can now go anywhere. The editor now reads
  block.json alone. (#167)
- **A pet with no photos showed no badges on its own page.** Pet Gallery
  draws the status, New, Bonded Pair and Special Needs badges, and it drew
  nothing at all for a pet without a photo, videos included. Pets entered by
  hand are the ones most likely to have no photo yet. The badges and videos
  now appear without one, and in the editor a note says the pet has no
  photos. On the same pages, the favorite, compare and share buttons floated
  where the photo would have been. On a phone they covered the pet's details
  below. With no photo they now sit in a row under the badges. (#142)
- **Default button, heading and link texts stayed in English on a translated
  site.** WordPress fills in a block's defaults from block.json, which cannot
  be translated, before the block runs. So the translated defaults written
  into the blocks never appeared:
  - Pet Breadcrumb's "Home" and "Adoptable Pets"
  - Pet Slider's "Meet Our Pets", "Find Your New Best Friend" and "View All
    Pets"
  - Pet Compatibility's "Good with" and "Plays nicely with"
  - Adoption Action's three button texts

  The defaults now come in the site's language. A setting someone has typed
  is kept. A field cleared to nothing now shows the default, where it used to
  show an empty link, heading or button. In the editor, an empty field shows
  its default as greyed-out placeholder text. (#172)
- **Pet Breadcrumb and Pet Tagline had settings no one could change.** The
  breadcrumb's two labels and its separator, and the tagline's separator,
  had no field in the editor. The breadcrumb now has a Labels panel with all
  three. The tagline has a Separator field, and adds the spaces either side,
  so a typed "|" reads "Dog | Labrador". (#172)
- **Pet pages loaded their scripts twice, and the editor logged an error.**
  Each block's script reached the shared ones by file path, while the
  plugin also loaded the same files with a version number. A browser treats
  the two addresses as two scripts. So the main pet script, its helpers, the
  grid's and the favorites window's each downloaded and ran twice, and each
  copy kept its own state. The pets page made 13 script requests and now
  makes 6, and a pet's page made 14 and now makes 7. In the block editor, a
  page with a Pet Listing Grid logged "Failed to resolve module specifier
  @wordpress/interactivity" on every load. The shared scripts were set up
  only on the public site, so the grid's script found nothing to load. They
  are now set up everywhere, and every script reaches the others by name.
  (#175)
- **Kennel Cards restyled its whole screen in the theme's fonts.** The
  screen loads the theme's styles so a card prints the way it looks in the
  Site Editor, but they reached the whole page. With Twenty Twenty-Five, the
  screen's title, form labels and Help tab took the theme's font, at about
  22px where other admin screens use 13px. The theme's styles, and any
  Additional CSS from the Site Editor, now apply only inside the cards,
  which keep the theme's look. (#163)
- **An index-size kennel card could print without the shelter's contact
  details.** A card taller than its quarter of the sheet was cut off at the
  bottom, and the footer comes last: the shelter's name, address and phone
  number, and the pet's web address. A one-sentence special-needs note and a
  long web address were enough. Nothing on screen or paper said anything
  was missing. The footer now always prints, at the bottom of the card, so
  every footer on a sheet lines up. A card that runs long leaves off its
  last rows of details instead, whole rows rather than half of one. The
  print view marks it "Shortened to fit", with a note above the sheets
  saying a larger size prints it in full. (#155)
- **The kennel card preview was taller than the printout.** The theme's type
  and spacing grew with the browser window, so in a wide window a card was
  drawn up to 31px taller than it printed, and could look as though it did
  not fit when it did. They now follow the width of the sheet, which is the
  width of the paper, and the preview matches the printout. (#155)

### Compatibility
- **Tested up to WordPress 7.2.** The test suite now runs against WordPress
  6.9, 7.1 and 7.2. The favorites window fix that 7.2 needed shipped in 3.0.0.

## [3.0.0] - 2026-11-25

### Removed
- **Upgrading from a version before 2.2.0.** The twelve migrations that
  brought older sites' data up to date are gone, as are the pre-1.0 scripts in
  `migration-scripts/`. They worked on names this plugin stopped using in 2.0,
  among them `pet_*` taxonomy names that another plugin may own, and every site
  known to run the plugin has since upgraded. A site still on an older version
  should install 2.2.0 first and load any admin page, then update to this one.
  If it skips that step, its data is left as it is and administrators see a
  notice on the Plugins and pet screens saying what to do; `wp shelterkit-pets
  migrate` says the same. Uninstalling no longer looks for data under the old
  names either. Found by the WordPress.org plugin review, which flagged the old
  names in migrations 3 and 9.

### Fixed
- **The comparison page could link anywhere.** Its "Continue viewing" link
  printed whatever URL the address bar's `from=` held, so a crafted link to the
  shelter's own comparison page could send a visitor to another site. `from=`
  now carries a pet's ID, and the link goes to that pet's own page, only if
  it is published. Older links with a URL there show the page without it.
  Found by the WordPress.org plugin review.
- **On WordPress 7.2, the favorites window opened empty.** Its two
  `data-wp-watch` directives used the two-hyphen form of a unique ID, which
  WordPress 6.9 deprecated and 7.2 ignores, so the saved pets were never drawn
  into it: it showed their count and nothing else. They use three hyphens
  now, and validator check 17 rejects the old form. A site on 2.2.0 loses the
  window as soon as it updates to WordPress 7.2.
- **Icons, the adoption button and the tagline are escaped where they are
  printed,** rather than built safely in one place and printed in another,
  as the WordPress.org review asked. Icons are escaped against an SVG
  allowlist that a test holds to every icon the plugin draws. One visible
  difference: a PDF application whose file is not on the server, as with
  offloaded media, no longer shows an empty "()" for its size.

## [2.2.0] - 2026-11-20

### Fixed
- **Installing the plugin could take over another plugin's taxonomies.** A
  new install started at schema version 0 and ran every migration, including
  those written for sites upgrading from older builds. Migration 9 renames the
  `pet_*` taxonomies the plugin used before 2.0.0, and on a site where another
  plugin uses one of those names it would have moved that plugin's terms, menu
  items and block settings to this plugin's. A new install now runs no
  migration and records the current schema version. It counts as new when no
  version is recorded and no pet, setting, sync record or old Site Editor
  customization exists. The check runs at activation too, so a site set up from
  WP-CLI is not mistaken for an upgrade. Migrations 3 and 9 also leave alone
  any old name another plugin registers, and deleting the plugin empties the old
  names only on a site that never reached migration 9. Found by the
  WordPress.org plugin review.

### Changed
- **`check-adoptions` answers only for pets the site has published.** It
  reported any adopted draft, including a pet staff never published and one
  the sync drafted on arrival because its status is hidden. A caller trying
  IDs could learn that such a pet exists. A pet now carries
  `_pet_first_listed` from the first time it is published, and migration 12
  records it for older pets that were published, from the date WordPress kept.
  Partner sites see no difference: they only ask about pets they featured.
  Found by the WordPress.org plugin review.
- **`wp shelterkit-pets export` writes only to STDOUT.** The `--file` option
  is gone: redirect the output instead (`wp shelterkit-pets export > pets.csv`),
  so where an export lands is the operator's choice. The WordPress.org review
  asked that the plugin not write files to arbitrary paths.

## [2.1.0] - 2026-11-15

### Added
- **Sites that feature your pets can tell when one was adopted.** A partner
  site, such as a supporter's blog, showed a pet that stopped being listed as
  "found a home!", because that was the likeliest reason. Since 2.0.0 a pet
  also stops being listed when it is returned, euthanized or transferred, and
  the site rightly does not say which. The new `petsync/check-adoptions`
  ability answers one question about any pet, listed or not: was it adopted?
  Nothing else about an unlisted pet is shared, and private and trashed pets
  are never reported. Another site asks with
  `GET /wp-json/petsync/v1/petsync/check-adoptions/run?input={"ids":[…]}`, for
  up to 100 pets at a time, and the answer also gives the address of the pet
  listing. To share nothing, return an empty array from the new
  `petsync_adopted_statuses` filter, which can also add statuses of your own
  that mean adopted.

### Fixed
- **Bad input to a `petsync/v1` route is answered with a 400, not a 500.**
  WordPress gives an ability's errors no HTTP status, so a caller's mistake
  looked like a broken site.

## [2.0.0] - 2026-11-14

### Added
- **Kennel cards say who a bonded pet must be adopted with.** A line under the
  banner reads "Bonded with Val: adopt together." On a 4×6 card it fits beside
  the photo, so the card is no taller, unless a long name or a group of three
  wraps it to a second line. A pet that is not bonded gets no line and the
  same layout as before. A kennel card edited in the Site Editor keeps
  its own design and does not get the line. Add a paragraph bound to the
  `bonded_pair_summary` key, or reset the card (see the readme's FAQ). Any
  block can bind to that key.
- **An import can bring photos.** An `image` column (one URL) sets a pet's
  main photo and a `gallery` column (URLs separated by `|`) its gallery,
  named as the pet model names them; "Photo" and "Photos" work too. The
  photos are downloaded after the import, a few at a time in the
  background, within the same size budget as synced photos; WP-CLI imports
  download them at once. A photo already in the Media Library, as in a
  same-site export, is used where it is, and one downloaded before is not
  downloaded again. Each address must be a public http(s) link to an image
  file, which the preview checks. The portable export now carries each
  pet's main photo, so a restore brings the pictures back.
- **The sync can bring in every species.** It asked Petstablished for cats
  and dogs only, so a shelter's rabbits, birds and other animals never
  appeared. Pets → Sync Settings now has "Species to sync": empty syncs every
  species. A site that was already syncing keeps cats and dogs until someone
  clears or changes it; a new site syncs everything.
- **Export can include unpublished pets, for a complete backup.** Pets →
  Export has an option, and WP-CLI `--include-unpublished`, to add drafts,
  pending and private pets. A `post_status` column now travels with every
  row. An import applies it only to pets it adds, so restoring a backup does
  not publish its drafts, and an export edited for a week does not put back
  up a pet unlisted in the meantime. Two records sharing a microchip, such
  as a re-listed animal's old draft, are both restored.

### Changed
- **The pet taxonomies are named `vcps_pet_*`, matching the post type.**
  `pet_breed` is now `vcps_pet_breed`, and likewise for all nine. Terms and
  their assignments move over automatically on update. URLs and the REST API
  keep the old names, so `/pet_breed/beagle/`, `/wp/v2/pet_breed` and
  `/wp/v2/vcps_pet?pet_breed=` work as before. Code that names a taxonomy, in a
  `tax_query` or a call such as `get_the_terms()`, needs the new name, and so
  does a `?pet_breed=` query-string link, which only sites without pretty
  permalinks used.
- **A pet taxonomy link now opens the pet archive with that filter applied.**
  Breed, color, status and the other pet terms, wherever they are linked (menus,
  the Post Terms block, the admin's View link), go to the adoptable pets archive
  filtered to that term. The old term pages, such as `/pet_breed/beagle/`,
  redirect there permanently, and core sitemaps no longer list them. The
  archive can now also be filtered by color, coat, status, hypoallergenic and
  declawed from the URL.
- **A synced pet is shown only if its status is one the site shows.**
  Petstablished's feed is not filtered by status, so an adopted, returned or
  euthanized pet got a public page offering an adoption application. Now only
  Available, Adoption Pending and On Hold pets are published, and Pets → Sync
  Settings can change the list. Other synced pets are kept as drafts, and the
  pets list says why ("Adopted: not shown on this site", "No longer listed on
  Petstablished since …", "Hidden on Petstablished"). Pets added by hand are
  not affected.
- **Only an available pet offers the adoption application.** A pending,
  on-hold or adopted pet's page says it is not taking applications instead.
- **A synced pet drafted in WordPress is published again by the next sync,**
  as the pets list now says. To keep one off the site, hide it on Petstablished.
- **Visitors can no longer list the statuses the site does not show** through
  the REST API, which named every status, Euthanized included.
- **The import preview is now the confirmation step.** The first screen can
  only preview; the "Import now" button that wrote on the first click is gone.
  The preview keeps the uploaded file, so confirming imports exactly the file
  previewed, without choosing it again. It shows how each column will be read,
  with an example from the first row, and a dropdown to change or ignore any
  column. Every row with an error or a note is listed, not only the first 25,
  and so are the breeds and other terms the file would add.
- **An unknown status is refused.** "Adoptable" instead of "Available" used to
  create a new status, which hid those pets from every adoptable listing. A
  status must now be one the site has, by name or slug.
- **An import no longer changes a pet synced from a platform.** The next sync
  would have undone it. Such rows are skipped with a note saying to edit the
  pet on the platform. A synced pet's microchip is now found in its provider
  data, so a shelter's own sheet no longer adds a copy of a synced pet.
- **Re-importing an export no longer duplicates pets without a microchip.** A
  row is matched on the `id` column of a file this site exported, unless the
  pet's microchip says it is a different animal; otherwise on its microchip.
  The preview notes an id match whose name differs, since a file from another
  site would match unrelated pets. When several pets share a microchip, as a
  re-listed animal's old draft copy does, the listed one is matched and the
  preview names the others.
- **Descriptions export as plain paragraphs.** The CSV export used to write a
  description as HTML, with Petstablished's apostrophes as `&#039;`. It now
  writes paragraphs separated by a blank line, and an import turns them back
  into paragraphs in the editor's own format. A description with a list, a
  link or other structure travels as its markup, so nothing is lost.
- **Every breed and color is exported, not just the first.** A cell lists
  them separated by `|`, and the import reads them the same way. In JSON they
  are lists.
- **Spreadsheets as Excel saves them import cleanly.** A file in Excel's
  older Windows "CSV" format (Windows-1252) is converted, so accented letters
  and curly apostrophes no longer fail with "Could not insert post into the
  database". A file separated by semicolons, as Excel writes in much of
  Europe, is read as such. The preview says when either happened.
- **The JSON export says `"portable"` instead of `"importable"`.** Nothing
  imports JSON; the flag says whether its columns are the ones a CSV import
  reads.
- **`bonded_names` holds bonded partners only.** For a synced pet it was
  Petstablished's siblings list, which includes littermates outside the
  bonded group, and the export carried it that way. It is now the names of
  the group's other members. A value entered by hand is kept as typed.

### Removed
- **The `wp shelterkit` WP-CLI commands.** Use `wp shelterkit-pets export`,
  `import` and `migrate`, which 1.6.0 introduced; the old names have warned
  since then. `wp shelterkit` is left free for the ShelterKit family as a
  whole.

### Fixed
- A bonded pet whose partner was not listed was shown as bonded with all its
  Petstablished siblings, some of them in other pairs or in no pair at all.
  Partners now come from the bonded group, and a sibling entry is used only
  to name a member of it. In a group of three or more, one listed partner no
  longer hides the unlisted ones.
- A pet entered by hand with "Bonded with" names was not marked bonded
  anywhere: the badge and partner list came only from Petstablished's group.
  Names entered by hand now count, shown without links. Separate them with
  commas.
- A block bound to `bonded_pair_names` showed its saved text instead of the
  partners' names.
- Saving Pets → Sync Settings reset the staleness settings, which have no
  field on that screen, to their defaults.
- A synced pet drafted because it left Petstablished's listing stayed a draft
  after it came back, if its details had not changed: the sync skipped it
  before deciding whether it should be published.
- The same skip left an unchanged pet's last-seen date alone, so a pet still
  listed on Petstablished looked stale after a week. The staleness notice
  counted it, and the optional auto-draft would have taken it off the site.
- The `list-pets` and `filter-pets` abilities returned pets of every status
  when no status was given, though their schemas say the default is
  available. An empty string still lists every status.
- A pet's compatibility terms ("Good with dogs" and the rest) were derived
  before the sync stored the data they come from. A newly synced pet got none,
  and kept none, since later syncs skip an unchanged pet, so it was missing from
  every compatibility filter; a changed pet's terms were one sync behind.
  Updating recomputes every pet's terms once.
- An export of synced pets could not be imported back: every row failed,
  because the import required a number for `numerical_age` and Petstablished
  writes ages like "6 years, 1 months".
- Re-importing an export emptied every pet's curated gallery.
- An import updating pets from a sheet without a description column emptied
  their descriptions.
- An import that updated a draft pet published it.
- A description written in the block editor came back from an export with its
  paragraphs broken, and displayed with an empty paragraph around each one.
- A value the export protected from Excel, such as a name starting with `+` or
  `-`, came back from an import with an apostrophe in front of it.
- The same microchip on two rows of one file: the preview promised two new
  pets, then the import added one and overwrote it with the second. Both now
  report the second row as an error.
- Backslashes in imported values were dropped.
- A pet's photo whose file had gone, as it does when a site's database is
  restored without its `uploads` folder, was never downloaded again: the
  sync saw the photo on record and skipped it. It is now fetched on the next
  sync. A photo whose download failed is tried again too, where before an
  unchanged pet never retried. A spreadsheet import no longer reuses an
  earlier download whose file is missing. Photos a media-offload plugin
  serves from its own storage count as present, so they are not downloaded
  again.
- A favorited pet's heart never filled, and every pet page logged a PHP
  notice on a site with debugging on ("Interactivity directives were
  detected inside an incompatible SVG tag"). The heart bound its fill inside
  the icon, which WordPress refuses, using an expression, which it does not
  evaluate. Hearts now fill from their button's state, in the pet actions,
  pet card, listing grid, slider, comparison and favorites toggle blocks.
- The pet editor logged two deprecation warnings on every load, for sidebar
  components taken from `wp.editPost`, and a warning that the block preview
  styles reached the editor canvas the wrong way.

## [1.6.0] - 2026-11-06

### Security
- **Microchip numbers are no longer readable by the public.** No page displayed
  one, but any visitor could read every listed pet's microchip number through
  the REST API and the plugin's public abilities: `get-pet`, `batch-get-pets` and
  the comparison abilities, which block bindings and MCP clients also use. They
  are now returned only to users who can edit the pet. The editor, import and
  export are unchanged. Microchip ID is no longer offered as a block binding,
  because it would print empty for every visitor.
- The provider's record ID (`_pet_ps_id`) is no longer exposed through the REST
  API. Nothing outside the sync uses it.

### Added
- **Settings for 25 block options that existed but could not be changed.** The
  Pet Comparison block had no settings at all, so which rows it showed was
  fixed. Pet Filters gains its status, compatibility and presentation settings,
  and Pet Gallery its thumbnail columns, badges and video settings.

### Changed
- **The WP-CLI commands are now `wp shelterkit-pets export`, `import` and
  `migrate`.** `wp shelterkit` belongs to the whole ShelterKit family, and
  ShelterKit Donations already uses `wp shelterkit-donations`.
- **The automatic sync is only scheduled once a Petstablished key is entered.**
  Sites without one ran a sync every evening that could only fail, and filled
  the Sync Log with the failures. Those sites stop on their own after updating.
- The Import and Export screens moved to `page=shelterkit-pets-import` and
  `page=shelterkit-pets-export`. Update any bookmarks.
- Script and script-module handles are `petsync-*` rather than
  `petstablished-*`, for any theme or plugin that dequeues them.
- The readme lists every external service the plugin contacts, now including
  Amazon S3 (where Petstablished keeps pet photos) and YouTube (for pet videos).
  It also explains what to do when a kennel card is cut off, and why fixes to
  the shipped card do not reach a design you have edited.

### Deprecated
- `wp shelterkit export`, `import` and `migrate`. They still work, with a
  warning naming the replacement, and will be removed in a future release.

### Fixed
- **The Pet Details block's editor interface never loaded on a clean site.**
  Its editor script ran before WordPress's editor packages and stopped with an
  error, so the block could not be arranged in the editor. Sites where another
  plugin happened to load those packages first never saw it.
- **Gallery: Show Thumbnails and Enable Lightbox did nothing.** Both settings
  saved, and neither was read. Both now take effect.
- **The Pet Gallery block never previewed in the editor**, and the Pet Data
  Bindings sidebar told you to open a pet while you were editing one. Both
  compared against the wrong post type.
- **Pet Slider font choices with a quoted name were ignored on the front end.**
  That includes most theme fonts, such as Twenty Twenty-Five's "Fira Code". The
  editor preview showed them correctly, which is why it went unnoticed.
- **Editor translations never loaded.** The block settings and the pet details
  panels stayed in English whatever language pack was installed.
- **Two PHP notices on every pet page** from the favorites button, whenever
  `WP_DEBUG` is on.
- **The comparison share link returned by the abilities opened the home page**
  on sites with default permalinks, and gave a 404 where the pets archive is not
  at `/pets/`. The Share button itself was not affected.
- **Two "Shelter Details" screens appeared** when a second ShelterKit plugin was
  installed, both editing the same details.
- **"Delete all data" left data behind:** the kennel card preview setting, pets
  in the trash, unfinished drafts, and a WordPress option for the default pet
  status. All are removed now. Pet photos are kept on purpose, because they are
  Media Library items that may be used elsewhere. The setting's description and
  the FAQ now say so, and say that it deletes pets entered by hand, which it
  always did.

## [1.5.0] - 2026-08-22

### Added
- **Five settings that were missing rather than absent by design.** The Pet
  Health and Pet Attributes blocks read these when deciding what to show, but
  the editor never offered them, so the fields they control were on permanently:
  **Coat Pattern**, **Special Needs**, **Hypoallergenic**, **Declawed**, and a
  choice of which health answers to show — known ones only, everything including
  unknown, or only what is true of the animal.

  This is why a printed card kept showing Coat Pattern after Coat had been
  switched off.

- **An option to drop the "Yes"/"No" wording** beside each health icon and rely
  on the icon alone. Useful on kennel cards printed four to a sheet, where it
  gives back about a third of the space the health section uses. Screen readers
  are unaffected either way: the answer is already attached to each item for
  them, whether or not the word is on the page.

### Fixed
- **Half-page cards printed one per sheet instead of two.** Two cards needed
  10.4in of a 10.2in page, so the second was pushed onto a sheet of its own —
  doubling the paper for every batch. It looked correct in the preview, because
  the preview and the printed page had been given different measurements.

- **A full page now uses the page.** It was drawing the half-page card and
  leaving the bottom half of the sheet empty, filling 46% of the paper. The
  photograph now takes the full width, and the card fills 89%.

- **The "some pets may no longer be available" notice appeared inside a pet's
  card** on the print screen, pushing that card's own details off the bottom of
  the cell.

### Internal
- Config validator check 13: a block attribute the server honours must be one
  the editor can actually set. 45 were unreachable; the 5 above are fixed and
  the remaining 40 are tracked as a ratchet — a new one is an error, a known one
  is a warning, and a listed entry that has since been fixed is also an error,
  so the list can only shrink.

## [1.4.0] - 2026-08-20

### Fixed
- **Printed kennel cards were cut off at the bottom.** Card content overflowed
  the cell and was clipped without warning — and because the shelter's name,
  address and phone number sit at the foot of the card, they were the first
  thing lost. A card that does not say who to call is the one thing a kennel
  card must never be.

  Four separate causes, each of which alone was enough: the Group block's
  default padding and width constraints, columns stacking below 782px, a
  section-gap rule inheriting from the theme, and two earlier height caps
  written as percentages, which a browser drops when the parent has no height.

  Every published animal on the test shelter is now measured on each change.
  The worst card is 444px against 460px of usable space. **Reprint any cards
  you have already made.**

- **Photographs cut off the animal's head.** Every photo the sync downloads is
  portrait — roughly 3:4 — and the card was placing them in a box close to 2:1.
  The crop discarded about 60% of each image's height, taken from the centre,
  which is exactly where a standing animal's head is not. It was not bad luck
  on particular photos; every portrait photograph lost the head.

  Photos are now square and cropped from the top.

### Changed
- **The coat row no longer appears on printed cards.** It was blank on every
  dog, and on the cats that had it, the breed already said the same thing —
  "Domestic Short Hair" contains "Short". Across the test shelter it added
  something new to two cards out of forty-three.

  Coat is untouched on the animal's own page, where it is worth showing, and
  can be switched back on for cards in the Site Editor.

- The card's photo column is narrower and the name column wider, so long names
  have more room. The "Adopt me!" badge sits under the name rather than beside
  the photo, which is where the wasted space was.

### Compatibility
- **Tested against WordPress 7.1**, including the changes to the Abilities API.
  All twelve of the plugin's abilities were verified against the output
  validation that WordPress 7.1 introduced, which did not exist in 6.9 and is
  now enforced for every caller. Nothing changed for existing sites, and REST
  exposure is unchanged.

### Internal
- The test suite now runs against **both** ends of the supported range, 6.9 and
  7.1, on every push. The floor had never been tested — "Requires at least" was
  an assertion rather than a measurement, and it is the claim that breaks
  someone's site rather than merely affecting search results.
- Config validator check 12 holds `Requires at least` and `Tested up to` to the
  versions CI actually runs, so neither header can drift ahead of the evidence.
- Abilities are now tested through `WP_Ability::execute()` rather than by
  calling their handlers directly, so the contract WordPress validates is the
  contract the suite checks.

## [1.3.1] - 2026-08-18

### Fixed
- **The structured-data setting would not save.** Ticking "Search engines" under
  Pets → Shelter Details appeared to work and was gone on the next page load, so
  the feature added in 1.3.0 could not actually be switched on.

  The plugin's settings are sanitised through a list of known keys, and that
  list runs on every write to the option — not only on saves from the settings
  form — so a setting added on a different screen was discarded on the way in,
  silently and with no error. **If you tried to turn this on in 1.3.0, turn it
  on again.**

### Internal
- The release workflow refuses a tag that is not on `main`. v1.2.0 and v1.3.0
  were both tagged from their release branch, so they point at commits `main`
  never took — identical content, but unreachable from the history, and the
  release page reads "1 commit to main since this release" permanently. The
  instruction that caused it never said where to tag from; documentation alone
  did not prevent it, so the workflow now checks.

## [1.3.0] - 2026-08-17

### Added
- **Shelter Details.** The shelter's own name, address, phone, email and website
  are entered once under **Pets → Shelter Details** and used wherever the
  shelter identifies itself. Shared with the other ShelterKit plugins, so
  entering it here fills it in for all of them, and removing one plugin does not
  take it away from the others.
- **Optional structured data.** Switched on, the site describes itself to search
  engines as an animal shelter, with the address entered above. Where an SEO
  plugin already describes your organisation — SEOPress, Slim SEO or The SEO
  Framework — it refines what that plugin emits rather than adding a second,
  competing description. Off by default, and it says which SEO plugin it found.

### Fixed
- **Printed kennel cards no longer carry the placeholder instruction.** The card
  shipped with "Add your shelter's phone, email and address here" as part of its
  design, so it printed on every card until the design was edited by hand. The
  contact line now comes from Shelter Details, prints nothing at all until those
  are filled in, and the prompt to fill them in appears on the Kennel Cards
  screen instead — where the person who can act on it will see it.

  **If you have printed cards, reprint them.** Anyone who has not edited the
  card design has been handing out cards with that instruction on them.

### Internal
- The shelter profile is a shared class carried byte-identically by each
  ShelterKit plugin, with the newest copy winning — so a shelter running two of
  them gets the newer screen without either depending on the other.
- Contributing documents that CI waits for approval on a first pull request from
  a fork, which is otherwise indistinguishable from being ignored.

## [1.2.0] - 2026-08-13

### Added
- **The kennel card design previews against a real pet.** Editing it in the Site
  Editor used to show an empty card — bound fields carry no fallback content and
  the pet blocks render their nothing-to-show branch — so a newly inserted block
  looked identical whether it worked or not. A pet now stands in, chosen from a
  picker on the Kennel Cards screen and defaulting to the first animal you would
  print.

  Two halves, because bindings and dynamic blocks resolve differently: a shim
  for server-rendered previews, and the plugin's first JS block-bindings source
  for the name, photo and URL.

### Fixed
- **Printed kennel cards broke labels mid-word.** Cards read
  "Spayed/Neutere / d" and "YE / S". Several themes set
  `word-break: break-word`, which collapses a label's minimum width to a single
  character; the card blocks now assert their own wrapping. **Cards printed on
  1.1.x will look different when reprinted — this is the fix, not a change of
  design.**
- **A shared comparison link wiped the visitor's own comparison.** Opening the
  link the Share button produces showed "Compare Pets (0)" above a full table,
  and silently cleared whatever the visitor had saved. The client re-fetched the
  list over a request that cannot carry the `?compare=` parameter, got an empty
  answer, overwrote the correct state and persisted the emptiness. It now
  refuses to overwrite a list the URL supplied, and never lets an empty answer
  clear a list that already exists. Clearing on purpose still works.

### Internal
- Releases publish from a pushed tag: one command builds the package, deploys it
  to WordPress.org and attaches the installable zip to the GitHub release. The
  tag must match the plugin header or nothing is published.
- The screenshot capture script produces images that match their captions;
  two shots were previously wrong in ways only visible by looking at them.

## [1.1.1] - 2026-08-11

### Fixed
- **Bonded-pair badges vanished from listing grids, sliders and favourites
  modals.** A bonded pet showed its badge on its own page and nowhere else, so
  the two animals looked adoptable separately in exactly the places a visitor
  browses.

  `summary` and `grid` request the computed `is_bonded_pair` and
  `bonded_pair_names` but not the api_fields they are derived from, and
  hydration narrowed api_fields to the shape *before* computing. Those fields
  therefore derived from a partial entity and always resolved to false.
  Introduced in 1.1.0 by the provider-decoupling work, which moved the
  computation from the always-present API snapshot onto the shape-filtered
  entity.

  Fixed structurally rather than per-field: api_fields hydrate in full and the
  output is narrowed at the end, so a computed field always sees a complete
  entity. Measured at 0.7ms per pet and zero extra queries for a 60-pet grid.

## [1.1.0] - 2026-08-11

Renamed to **ShelterKit Pets**. The slug, text domain and main plugin file all
changed with it; the plugin's internal naming (`Petsync\`, `PETSYNC_`) and every
stored identifier — post type, taxonomies, meta keys, option names, cron hooks
and all 21 block names — deliberately did not, so no placed block or stored
record is affected.

### Added
- **Import pets from CSV.** Pets → Import, and `wp shelterkit import`. Column
  headings are matched loosely, so "Good with dogs?" finds the right field and a
  shelter's existing spreadsheet needs no renaming. A preview shows exactly what
  will be added, changed or skipped — including any heading that could not be
  placed — and nothing is written until it is confirmed. Re-uploading a corrected
  sheet updates rather than duplicates, matching on microchip number. Imported
  pets count as hand-entered, so a later sync never overwrites or unpublishes
  them.
- **Export pets to CSV and JSON.** Pets → Export, and `wp shelterkit export`.
  Two modes: `portable` re-imports, `full` includes computed fields for reading.
  Both use the same column schema as the importer, so an export can be edited in
  a spreadsheet and imported straight back.
- **`wp shelterkit migrate`**, so a database upgrade is deliberate and
  observable rather than firing on whichever page load happens to be first.
  `--dry-run` names every pending migration without writing. The rail no longer
  runs automatically under WP-CLI; web traffic still triggers it as before.
- **Provider vocabulary moved into `config/providers/<slug>.json`.** Adding a
  platform is adding a file, not editing PHP. Maps can rename a field, translate
  a value (Adopt-a-Pet sends sex as `f`/`m`), invert a polarity, and declare
  nested response paths.
- Fixture-backed maps for **Adopt-a-Pet** and **RescueGroups.org**, neither
  verified against a live account and both marked as such in the file. They exist
  to prove the provider layer is general, not to be shipped to a shelter.
- **A notice when the provider goes dark.** Pets carry `_pet_last_seen`, so a
  feed that stops returning an animal is visible rather than silent.
- **Read abilities offered to MCP clients** via `meta.mcp.public`, after the read
  surface was covered by tests.
- Pet gallery images can be managed from the dashboard.
- A test suite: 248 integration and unit tests at this release.

### Changed
- **Image sizes are budgeted.** A sideloaded photo is capped at 1600px on its
  longest edge and generates only the three sizes the plugin actually renders,
  cutting the pet media footprint by 39%. Filterable via
  `petsync_max_image_edge` and `petsync_rendered_image_sizes`. Existing
  attachments are untouched.
- **CSV is written and read as RFC 4180** — quotes doubled, no backslash escape —
  which is what Excel and Google Sheets both produce and consume.
- Kennel-card printing now requires `edit_others_posts` rather than being
  available to any author.
- The canonical field vocabulary is frozen, with two renames carried by a
  migration and one block-binding alias kept for compatibility.

### Fixed
- **A portable export omitted every pet's description.** `description` is
  computed from the post content, so it never arrived through the editable-field
  list — a backup carried all of a pet's data and none of its story, and
  restoring one produced empty descriptions. Found by the import round-trip.
  **Anyone holding an export taken before this release should re-export.**
- **The gallery lightbox opened behind the page.** `position: sticky` always
  creates a stacking context, even at `z-index: auto`, so a sticky ancestor
  buried the overlay. Now a native `<dialog>`, whose top layer escapes every
  stacking context without moving the element.
- **Hand-entered pets received no compatibility attribute terms**, so they were
  invisible to filtering while looking correct on their own page. Terms are now
  derived from the canonical field rather than from raw provider data.
- **Site Editor customisations survived the renames.** Migrations 4 and 5
  consolidate template customisations filed under any of the plugin's four
  previous `wp_theme` namespaces.
- A negative ID passed to the batch-get ability resolved to a real, unrelated
  pet, because `absint()` takes the absolute value. Three separate occurrences
  fixed to `intval()` with a positive filter.
- The hero crossfade read state where it should have read context.
- Kennel-card block styles are loaded on the admin screen, so the print sheet
  is styled.

### Security
- Visitor favourite and comparison cookies are guarded, and the REST security
  model is documented at `Petsync_REST::check_permission`.
- Kennel-card ID parsing and plugin deactivation paths are hardened.

## [1.0.0] - 2026-07-30

### Added
- Initial public release.
- Printable kennel cards. **Pets → Kennel Cards** filters to the animals
  currently available, and prints the selected ones four to a sheet, two to a
  sheet, or one per page. The sheet renders on the admin screen and print CSS
  hides everything WordPress wraps around it.
- The card's design is a `kennel-card` block template part rather than markup
  in PHP, so it is edited in the Site Editor and every field on it is a block
  binding. **Edit card design** deep-links straight to that one part. Its
  layout follows the card Petfinder used to print, which is the format the
  shelters that relied on it already know.
- Manual pet entry: every field a sync would supply can be entered by hand from
  grouped panels in the editor sidebar, so the plugin works with no Petstablished
  account at all. Field list, grouping and control types come from
  `entities.json`, so adding a field is a config change.
- Pets record which platform they came from. Fields on imported pets are
  read-only in the editor, since the platform is their source of record, and a
  sync never touches pets it did not import.

### Fixed
- Pet listings issue 3 database queries for a 99-pet archive instead of 202.
  Batch priming covered the pets' own meta and terms but not the separate
  posts hydration reaches for — featured images, gallery attachments and
  bonded partners — so each of those cost a query per pet.
- Hand-created pets are given the `Available` status when saved with none, so
  they appear on the pet archive. The listing grid filters on that status, so a
  pet without one rendered correctly on its own page while being invisible on
  the archive — missing rather than visibly broken.
- Pets record which platform they were imported from (`_pet_provider`), and the
  sync matches records on provider + ID rather than ID alone. Stale-pet pruning
  is scoped the same way, so a sync only ever drafts pets it imported itself —
  never hand-authored pets, and never another platform's.
- Versioned schema rail (`petsync_db_version`) so changes to stored data run
  once, in order, on upgrade.
- Batched sync from the Petstablished public API with an admin progress UI and WP-Cron scheduling.
- `vcps_pet` custom post type with taxonomy filtering (species, breed, age, size, gender, color) and URL-driven compatibility filters.
- Block library: pet card, listing grid, slider, filters, details, gallery, actions, attributes, health, compatibility, comparison, compare bar, favorites (toggle and modal), adoption CTA, adoption action, adoption fee, breadcrumb, tagline, notifications toast, and back-to-top.
- Adoption action block supports three modes: Petstablished application form link, internal page link, or PDF download.
- Plugin-wide notification region (`petsync/pet-toast`) surfacing favorites/comparison/sharing confirmations and sync errors — visible toast plus screen-reader announcement from a single aria-live region.
- Hover/focus tooltips on the icon-only pet-actions overlay buttons, driven by their state-aware aria-labels.
- Anonymous favorites and side-by-side comparison powered by the Interactivity API.
- Block templates and template parts editable in the Site Editor, including user customizations (served from the plugin's `wp_theme` namespace).
- Built on the WordPress Abilities API and Block Bindings; server-rendered blocks with no build step.
- Uninstall handler with an opt-in "Delete all data when this plugin is deleted" setting (default off, so delete + reinstall loses nothing). Ephemeral state (cron event, transients) is always cleaned up; pets, `pet_*` taxonomy terms, Site Editor template customizations, options, and per-user favorites/comparison meta are removed only when opted in (multisite-aware).

[Unreleased]: https://github.com/jwincek/shelterkit-pets/compare/v3.5.0...HEAD
[3.5.0]: https://github.com/jwincek/shelterkit-pets/compare/v3.4.0...v3.5.0
[3.4.0]: https://github.com/jwincek/shelterkit-pets/compare/v3.3.0...v3.4.0
[3.3.0]: https://github.com/jwincek/shelterkit-pets/compare/v3.2.0...v3.3.0
[3.2.0]: https://github.com/jwincek/shelterkit-pets/compare/v3.1.0...v3.2.0
[3.1.0]: https://github.com/jwincek/shelterkit-pets/compare/v3.0.0...v3.1.0
[3.0.0]: https://github.com/jwincek/shelterkit-pets/compare/v2.2.0...v3.0.0
[2.2.0]: https://github.com/jwincek/shelterkit-pets/compare/v2.1.0...v2.2.0
[2.1.0]: https://github.com/jwincek/shelterkit-pets/compare/v2.0.0...v2.1.0
[2.0.0]: https://github.com/jwincek/shelterkit-pets/compare/v1.6.0...v2.0.0
[1.6.0]: https://github.com/jwincek/shelterkit-pets/compare/v1.5.0...v1.6.0
[1.5.0]: https://github.com/jwincek/shelterkit-pets/compare/v1.4.0...v1.5.0
[1.4.0]: https://github.com/jwincek/shelterkit-pets/compare/v1.3.1...v1.4.0
[1.3.1]: https://github.com/jwincek/shelterkit-pets/compare/v1.3.0...v1.3.1
[1.3.0]: https://github.com/jwincek/shelterkit-pets/compare/v1.2.0...v1.3.0
[1.2.0]: https://github.com/jwincek/shelterkit-pets/compare/v1.1.1...v1.2.0
[1.1.1]: https://github.com/jwincek/shelterkit-pets/compare/v1.1.0...v1.1.1
[1.1.0]: https://github.com/jwincek/shelterkit-pets/compare/v1.0.0...v1.1.0
[1.0.0]: https://github.com/jwincek/shelterkit-pets/releases/tag/v1.0.0
