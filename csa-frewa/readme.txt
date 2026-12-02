=== FreWA: Freshwater Observations ===
Contributors: citizenscienceafrica
Requires at least: 6.2
Tested up to: 6.5
Requires PHP: 7.4
Stable tag: 1.3.0
License: GPLv2 or later

Community freshwater monitoring for Citizen Science Africa (CSA): an offline-first observation form, a public map, a records table with CSV export, and a review queue.

== Description ==

* Observations are saved on the phone first (IndexedDB) and uploaded when online. Retries never create duplicates.
* New submissions appear on the public map at once, labelled "Unverified", until a reviewer validates them (Settings can switch to moderated publication).
* Points are accepted from anywhere in Africa (a box from Cape Verde to Mauritius, adjustable in Settings).
* The five CSA campaigns of October and November 2026 are imported as validated records on activation.
* Data live in one table, wp_frewa_observations. Photos go to wp-content/uploads/frewa/, re-encoded as JPEG with all metadata removed.
* No names, emails or phone numbers are collected. Network addresses are used only, hashed, for hourly rate limiting.
* Leaflet 1.9.4 is bundled (BSD-2-Clause); no CDN calls. The base map uses OpenStreetMap tiles; if none load in five seconds the map shows the points without a base map.

== Shortcodes ==

* [frewa_form] observation form with the device outbox
* [frewa_map height="520" legend="yes"] public map, markers coloured by phosphate class
* [frewa_records per_page="25"] records table with filters and CSV download
* [frewa_stats] headline figures
* [frewa_latest count="3"] latest observations as cards
* [frewa_language] language switcher; it also appears by itself above the first FreWA block on a page (filter frewa_auto_language_switcher to turn that off)

== REST API (frewa/v1) ==

* GET  /observations           public records (validated, or validated and pending in open mode)
* POST /observations           create; JSON body with client_id, header X-FreWA-Token (device secret)
* GET|PATCH|DELETE /observations/{id}   token holder while pending, or a reviewer
* POST /observations/{id}/photo         multipart field "photo"
* POST /device-status          statuses of a device's own records
* GET  /stats                  headline figures
* GET  /export                 CSV, CC0 1.0 by default

== Languages ==

English, French (fr_FR, used for any French locale) and Kirundi (rn_BI, used for rn, rn_BI or run). Visitors switch among them with the FreWA language switcher; this changes FreWA's own text only, not page titles, page text or menus. The Kirundi file is a draft of the public-facing text only and must be reviewed by a native speaker; admin screens fall back to English in Kirundi. Page titles and page text are ordinary WordPress content and are translated with the site's language plugin. Edit translations with Loco Translate or Poedit from languages/csa-frewa.pot.

== Changing the questionnaire ==

All questions are defined in includes/schema.php, which drives the form, validation, the admin screen and the CSV. Adding a question also needs a column in includes/class-frewa-db.php and a DB_VERSION bump.

== Roles ==

Activation adds the role "FreWA reviewer" (capability frewa_review) and gives the capability to administrators. Reviewers receive a daily email when records are pending.

== Changelog ==

= 1.3.0 =
* Language switcher (English, Français, Ikirundi) above the first FreWA block on each page, or wherever [frewa_language] is placed. The choice travels in the URL (?frewa_lang=fr) so page caches keep one copy per language, and the browser remembers it for other FreWA pages.

= 1.2.0 =
* Turbidity follows the FreshWater Watch Secchi tube: below 14, above 240, or a measured value from 14 to 240 NTU.
* Daily digest goes to administrators as well as FreWA reviewers.

= 1.1.0 =
* Open publication by default, with an "Unverified" label.
* Accepted area widened to all of Africa.
* CSA campaigns imported on activation.
* French translation; draft Kirundi translation of public-facing text.
* Default licence CC0 1.0.

= 1.0.0 =
* First release.
