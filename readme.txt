=== Paid Videochat Turnkey Site - HTML5 PPV Live Webcams ===
Contributors: videowhisper
Author: VideoWhisper.com
Author URI: https://videowhisper.com
Plugin Name: PPV Live Webcams
Plugin URI: https://paidvideochat.com/
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html
Tags: videochat, webcam, pay per minute, video call, pay per view
Requires at least: 6.9
Requires PHP: 8.2
Tested up to: 7.2
Stable tag: 8.1.4.10
Build a WordPress site for live videochat, private readings or expert consultations with optional pay-per-minute calls.

== Description ==

Launch a branded videochat site with your own domain, rooms and member accounts. Preview a site recipe and create an optional draft directory or landing page. Publish it after testing a room, checking permissions and configuring the channels you want to offer.

* **Generic Videochat** starts with a room directory visitors can search by category, name and live status.
* **Psychic Readings** lets advisors appear by specialty and offer private microphone or text readings. **Talk Now** and **Chat Now** show the configured rate before the client requests a session.
* **Live Experts** organizes experts by specialty. With optional VideoWhisper Appointment Booking, offer scheduled video, audio or text calls for free or at pay-per-minute rates through MicroPayments.
* **Single-Creator Live Site** features one public room on an editable landing page with its featured image, live status and weekly start times. Offline visitors can sign in and choose to follow.

* **Adult Cam Marketplace** adds a gated room directory, performer consent, a staffed moderation queue and payout reconciliation. See `ADULT-MARKETPLACE.txt` for age assurance and managed media adapter requirements. [View the fictional room preview](https://demo.paidvideochat.com/adult-marketplace-preview/).

The recipes use the existing WordPress roles, room settings and optional wallet integrations. Live broadcasts and regular video calls require compatible streaming infrastructure.

Open **PaidVideochat → Settings** to start with Site Setup. The other settings are grouped by task. In **Site & Listings → Listings**, copy a recipe shortcode, open its page for editing, or review the skins applied to classic room listings.

[Preview Single-Creator Live Site](https://demo.paidvideochat.com/single-creator-demo/) with a fictional creator.

HTML5 Videochat supports private pay-per-minute video, audio and text. See VIDEOCHAT-SOURCES.txt for the included apps, source code, build instructions and rollback details.

In Webcam App CallChat rooms, each participant can choose video with microphone, microphone only, or text only before joining. Text participation requests no camera or microphone and can still receive the other participant’s media.

For voice consultations, add the optional Voice consultations preset under Chat Modes. It keeps the public waiting area text-only and enables private microphone calls with chat. Paid calls use the HTML5 Videochat interface. Review Pay Per Minute settings for audio/text rates, grace time, status timing and settlement limitations.

Site Setup can add starter specialties for Psychic Readings. Approved advisors and experts can select the relevant room mode from Go Live and choose a room category. Review call channels and prices before publishing the directory.

Online advisors with positive rates for their enabled channels can offer Talk Now for private voice and Chat Now for private text. Clients review the channel's rate and minimum balance before sending a request. Eligible voice readings can open in Webcam App after advisor acceptance on sites with a configured managed consultation bridge. Text readings and other paid readings use HTML5 Videochat.

= Scheduled Live Experts bookings =

Install [VideoWhisper Appointment Booking](https://wordpress.org/plugins/videowhisper-appointment-booking/), publish Booking and My Bookings, and create the services on the expert’s calendar. Open **Scheduled bookings** in the appointment-only room’s editor, Listings or Performer Dashboard. Select the services and preview the client links. A site can connect one Live Experts room.

Use the **Performer Dashboard** to connect services, see appointments and edit availability. Clients book from the directory or room profile and use **My Bookings** in the **Client Dashboard** to join, reschedule, cancel or export appointments. Both dashboards show these sections when the plugins are active. Exclude these pages from full-page caching.

Use Appointment Booking 0.9.9 or later for all three free call modes. For paid calls, use Appointment Booking 0.10.0 or later with compatible native MicroPayments. Set the rates and provider share under **Pay Per Minute**. Both participants receive a warning before the call ends at the scheduled cutoff.

For guest visitors, the plugin sets an essential HttpOnly browser-session cookie on frontend visits to protect HTML5 videochat sessions. It expires when the browser session ends; starting or resuming a guest videochat requires cookies.

[Try the four recipe demos](https://demo.paidvideochat.com/).

= HTML5 Videochat = 
* responsive app, versatile, mobile friendly, 100% web based (no Flash, no downloads) room link 
* live streaming & chat, public lobby for presales or paid group sessions
* video conference meeting with multiple webcams
* collaboration: file sharing, presentation
* private 2 way video calls, on request or setup with locked link
* pay per minute or free, in private calls and group videochat shows
* gifts/donations with multiple goals and revenue sharing when multiple checked in performers
* Lovense browser/extension integration: notify API on tips to activate toy, show listings with toy
* random room with Next button
* random match mode with custom matching criteria (2 way)
* on demand recording of live video streams, with option to stack in save recording (conferencing)
* broadcast with RTMP encoders like OBS with SnapCamera, mobile Larix Broadcaster (HTML5 HLS playback)
* screen sharing, including mixing audio with microphone
* audio/video/screen recording messages, emoticons, replies in chat
* push performer stream to 3rd party RTMP platforms
* multi language text chat: integrates DeepL API for live translations on request
* multi-view with RTSP IP camera re-streaming support (can switch live between webcam and streams)
* scale 1 to many using Wowza SE as relay and/or use P2P WebRTC + STUN/TURN (new)
* generates & uploads camera snapshots (and no longer relies on FFmpeg as external streams)

= Webcam App Integration (Simple Broadcast) =
PPV Live Webcams includes a simple WebRTC broadcast interface powered by the VideoWhisper Webcam Streaming App for performers that need a streamlined live workflow.

* Webcam App repository: [Webcam-Streaming-WebRTC on GitHub](https://github.com/videowhisper/Webcam-Streaming-WebRTC)
* Webcam App demo: [Live demo](https://demo.videowhisper.com/Webcam-Streaming-WebRTC/)
* Performers can use group modes configured with `interface=webcamapp` (Simple Broadcast)

= Turnkey Site =
* Custom (editable) frontend registration types: Performer/Teacher/Broadcaster/Tutor/Consultant/Model, Client/Student/Viewer/Fan, Studio/Company/Brand/Clinic/School
* Custom videochat rooms (Webcam/Room/Conference/Meeting/Venue/Shop) and editable list of Chat Modes (Free Chat, Paid Group Show, Video Conference, Calls Only, Broadcast)
* HTML5 Videochat App interface: Live Video Streaming, Request Private Call, 2 Way Video Calls, Tips/Gifts, Video Conference Split Screen, Instant File Sharing, Presentation
* AJAX webcams list with custom template and CSS
* Public and private Pay Per Minute videochat shows
* PPV settings (cost per minute, grace time) 
* Gifts/Tips/Donations (customizable amount, label, sound) in HTML and Advance interface and customizable gift goals
* Paid Questions/Messages, performer gets paid on reply
* Integrates WP SMS & WP Twilio Core for notifications or questions/messages
* [MicroPayments/FansPaysite](https://wordpress.org/plugins/paid-membership/ "MicroPayments/FansPaysite") wallet integration: sell creator subscriptions, digital content, membership with tokens & token packages with WooCommerce gateways
* [TeraWallet](https://wordpress.org/plugins/woo-wallet/) tokens wallet integration
* [myCRED Wallet](https://wordpress.org/plugins/mycred/) credits wallet integration
* Lobby access permissions (access lists or pay per room)
* HTML5 Live Streaming interface for broadcast and playback on mobiles from Flash PC app broadcasts
* HLS & MPEG-Dash transcoding for performer stream (watch live video stream from iOS/Android mobile)
* Customizable for a multitude of user interaction and billing scenarios
* RTMP Admin tool to monitor live sessions and spy on cams on RTMP server
* 100% php plugin source code
* Abides to WP coding and security standards
* Archive streams and import with [Video Share VOD](https://wordpress.org/plugins/video-share-vod/  "Video Share / Video On Demand") plugin
* Performers can import and upload videos to show on their page
* Video teaser shows on profile page and preview in listings (on hover)
* Performers can upload pictures to show in a gallery on their page (with [Picture Gallery](https://videochat-scripts.com/picture-gallery-plugin/ "WordPress Picture Gallery Plugin"))
* Sell Pictures/Videos (with [MicroPayments - Paid Membership, Content](https://wordpress.org/plugins/paid-membership/ "MicroPayments - Paid Membership, Content"))
* [Reviews with Star Ratings](https://wordpress.org/plugins/rate-star-review/ "Rate Star Review - AJAX Reviews for Content, with Star Ratings") integration
* Performers can restrict access from specific countries to their listings and webcam page
* Performers can set an access price or password for room page
* Fake Live Performers: Schedule videos to play in loop as if performer was live
* Custom listing fields/questions (unlimited fields can be configured from backend)
* Paid Group Modes: define group chat modes from backend
* Multi Performer Checkin: Multiple performers can be checked in same webcam channel for sharing paid group session profits
* GeoBlocking: globally (by admin) or per webcam (by performer), block countries/regions/cities with GeoIP
* Performer/Studio Approval: Administrative records with custom fields for review
* Multi-Person account support (partners, couples, groups): collect personal records for each person
* Moderators that can access group chats in secret without generating charges
* Daily free time limit for free chat, visitors
* Auto import webcam snapshots in picture galleries
* Archive and import broadcasts from group mode sessions
* Collaboration mode support: video conferencing, file sharing, present videos/images/documents
* Random videochat (Next button to quickly move to a different performer room without reloading page/interface)
* BuddyPress Groups integration: Each group has own room and administrators become performers (room moderators)
* BuddyPress Activity integration: create rooms, go live in room
* BuddyPress Profile integration for performers: list live rooms (updated with AJAX), [paid] video questions
* WooCommerce Products integration: Select products to show on room profile
* Google reCAPTCHA v3 integration for frontend registration, login
* Custom menus for performer, client, studio or regular members
* SightEngine integration for live streaming moderation based on stream snapshots (detect nudity, weapons, drugs, violence, etc)

= VideoWhisper Site Manager Agent Integration =
When VideoWhisper Site Manager is active, PPV Live Webcams registers structured agent instructions and role-limited tools for ChatGPT Actions, Claude MCP, Codex MCP, and Turnkey remote workflows.

* Administrators with Site Manager Pro can list/read/update the whitelisted `VWliveWebcamsOptions` option and call `ppv_live_webcams_settings_updated` so the plugin can refresh derived settings such as room rewrite rules and parsed profile/record/group-mode configuration.
* Administrators can retrieve PaidVideochat platform status, counters, main plugin pages, role labels, custom post type slug, profile fields, administrative record fields, and current group chat modes.
* Moderators can use free Site Manager access to list pending performers/providers, review administrative records, approve users, reject users with a message, and set suspended status.
* Performer roles can list/get/update their own webcam rooms through controlled room setup and profile meta fields.
* Example use case: an administrator can ask an agent to reconfigure a site for fitness trainers and clients. The agent can update role labels, room/class terminology, profile fields such as fitness objectives and training style, trainer administrative record fields, and then notify `settings_updated` for follow-up adjustments.


= Hosting Requirements =
* This plugin has [requirements](https://videowhisper.com/?p=Requirements "Live Streaming Requirements") beyond regular WordPress hosting specifications: specific live streaming servers, certificates, licensing, tools and configuration for HTML5 live camera streaming.
Use the optional account setup screen to connect a compatible streaming provider. Review its current service terms and account policy.
* A new [WebRTC Signaling Server](https://github.com/videowhisper/videowhisper-webrtc)  is available for basic live streaming functionality using TURN servers. It's in early development stage and not recommended for production use.
* Some advanced features require executing server commands for accessing tools like FFmpeg. This involves special configuration and security precautions on web server. By default executing commands (and these features) are disabled.

= Home Page =
For online site demos, detailed software requirements, installation and setup instructions see plugin homepage:
[PaidVideoChat HomePage](https://paidvideochat.com/ "Paid VideoChat Homepage")
[WordPress PPV Live Webcams Plugin HomePage](https://paidvideochat.com "PPV Live Webcams / Paid Videochat Plugin HomePage")

= How it Works =
Performers join to earn money. They turn on their webcams and hang out in public (presale) rooms  waiting for members to chat.  Performers are listed on a page (live performers show first) and site visitors can join them.

Paying clients can invite performers to do private video chat shows and pay per minute. They first need to register as clients and add some money to their virtual wallet on site to be able to request private shows.

Payments go from clients to site owner’s account depending on billing gateway (multiple supported).  Site owner can see earnings for each performer and send payments as necessary.

= Wallet and billing requirements =

Paid sessions need a compatible wallet such as MicroPayments, myCRED or TeraWallet. Select the wallet, configure the available rates and verify the payment methods supported by your gateway. Site owners can review earnings and export payout reports for their chosen payout process.

= External Services =

This plugin can optionally connect to VideoWhisper Remote Connect when an administrator clicks Connect in the VideoWhisper account settings. The default service URL is `https://consult.videowhisper.com`.

Remote Connect is a free registration-based onboarding service for testing and low-friction setup. It can register or log in a VideoWhisper contact, create/select a free streaming server account, import WebRTC/RTMP/HLS configuration, and push this site's stream, notify, and Webcam App login URLs so the plugin can be tested without manual server configuration.

Data sent to the service can include the plugin identifier, WordPress site URL/domain, administrator-entered contact name/email, registration form answers, confirmation PINs, selected account token, and generated stream/notification/login URLs needed for automated configuration.

Using Remote Connect is optional. Administrators can instead enter compatible streaming server settings manually or configure a separate compatible CRM/streaming service URL.

Terms of Use: https://consult.videowhisper.com/terms-of-use/
Privacy Policy: https://consult.videowhisper.com/privacy-policy/

= Optional Lovense browser integration =

When enabled for compatible broadcaster sessions, the integration can load Lovense browser software or work with the broadcaster's Lovense extension. The browser connects to Lovense, which receives normal connection information. Enabled session notifications can include the configured broadcaster identifier, tip amount and sender display name. Review [Lovense developer documentation](https://developer.lovense.com/docs/cam-solutions/cam-extension-for-chrome.html), [privacy policy](https://www.lovense.com/privacy-policy) and [terms](https://www.lovense.com/terms-and-conditions) before enabling this feature.

= Optional Google reCAPTCHA =

When configured for frontend registration or login, the form loads [Google reCAPTCHA](https://developers.google.com/recaptcha). The browser sends connection and interaction information to Google. WordPress sends the generated response token and configured verification secret to Google's verification endpoint. See Google's [privacy policy](https://policies.google.com/privacy) and [terms](https://policies.google.com/terms).

= Optional DeepL chat translation =

If the administrator enables translations and configures a DeepL API key, a participant's translation request sends the selected chat message and language codes to DeepL. An administrator can also request DeepL's supported language list from the settings. Review the [DeepL API documentation](https://developers.deepl.com/api-reference/translate/request-translation), [privacy policy](https://www.deepl.com/en/privacy) and [terms](https://www.deepl.com/en/pro-license).

== Installation ==
This plugin has [requirements](https://videowhisper.com/?p=Requirements "Live Streaming Requirements") beyond regular WordPress hosting specifications: specific live streaming servers, certificates, licensing, tools and configuration for HTML5 live camera streaming. HTML5 live streaming is not possible without specific HTML5 live streaming server services and configuration.

[VideoWhisper WebRTC](https://github.com/videowhisper/videowhisper-webrtc) signaling server is available for live streaming functionality using STUN/TURN servers. 

Before trying to install, make sure you have all Hosting Requirements. Then see [Quick Setup Tutorial for a Paid Videochat Site](https://paidvideochat.com/features/quick-setup-tutorial/) .

* Install and activate the PaidVideochat - PPV Live Webcams plugin by VideoWhisper. A wizard with installation steps should show to guide setup.
* Open PaidVideochat → Settings. The first tab is Site Setup. Preview and apply a recipe, then optionally create a directory draft.
* Open Site & Listings → Listings to get a directory shortcode for each recipe and review the classic room skins.
* Configure streaming settings from Live Webcams > Settings in WP backends. It's compulsory to fill HTML5 live streaming hosting settings to enable this core functionality.
* From Settings > Permalinks enable a SEO friendly structure (ex. Post name)
* For paid calls, install and configure a supported wallet such as MicroPayments, myCRED or TeraWallet. Check the rate, introduction time and minimum balance before opening the site.
* From Appearance > Menus add Webcams and optionally the Performer Dashboard pages to main site menu

= Import room listings =

Open PaidVideochat → Import Rooms and paste a JSON object with a `rooms` array.
Each room needs a `title` and an integer `owner_id` for an existing performer.
Optional fields are `slug`, `brief`, `description`, `recipe`, `group_mode`,
`category_ids` and `photo_url`. Import up to eight rooms at a time. Use
`psychic_readings` or `live_experts` to match their directory filters, or set
`group_mode` to a mode already configured on the site. `category_ids` takes a
list of existing WordPress category IDs. `photo_url` accepts a Media Library
image URL or a direct public HTTPS JPEG, PNG or WebP up to 5 MB.

New rooms are drafts by default. An administrator can choose to publish the
batch immediately. Existing room titles or slugs are skipped on subsequent
imports. Marketplace age assurance, room consent and moderation follow the
normal site workflows.

== Screenshots ==
1. Simple Video Call - Webcam App
2. Simple Broadcast - Webcam App
3. Client View - HTML5 Video Call
4. Split Screen - HTML5 Video Conference
5. Live Cams - Full Row
6. Live Cams - Grid
7. Private Video Call Room Setup
8. HTML5 Videochat Streaming Settings
9. Paid Questions / Messages
10. Microphone and chat participation without camera permission
11. Text-only participation without camera or microphone permission
12. HTML5 voice consultation microphone controls and text chat (demo)
13. Talk Now rate confirmation with the sample minimum balance and introduction time
14. Site Setup is the first Settings tab, with recipe choices and grouped navigation
15. Psychic Readings demo with a fictional profile and a sample Talk Now rate
16. Live Experts demo with a fictional profile and a sample booking walkthrough
17. Listings settings with recipe directory shortcodes and links to setup
18. Generic Videochat demo with a room grid, category, status and name filters
19. Single-Creator Live Site landing page with a fictional host, offline follow and weekly start times
20. A Live Experts room owner selects text and audio booking services and previews client links
21. Scheduled booking setup inside the frontend Performer Dashboard with links to appointments and availability
22. Connect free video, audio and text services and review the pay-per-minute setup in the Performer Dashboard.
23. Open scheduled calls and manage appointments from the Client Dashboard’s My Bookings section.

== Demos ==
Explore the WordPress recipes:
* [Generic Videochat Demo](https://demo.paidvideochat.com/generic-videochat-demo/) – browse live room listings and filters.
* [Psychic Readings Demo](https://demo.paidvideochat.com/psychic-readings-demo/) – explore the advisor directory and sample rates.
* [Live Experts Demo](https://demo.paidvideochat.com/live-experts-demo/) – explore the expert directory and preview an appointment or instant consultation.
* [Single-Creator Live Site Demo](https://demo.paidvideochat.com/single-creator-demo/) – preview one creator's schedule and offline follow.

The fictional consultation profiles demonstrate the choices on each page. Their sample actions are previews.

More demos:
* [Paid Videochat Demo](https://demo.paidvideochat.com/)
* [FansPaySite Demo](https://demo.fanspaysite.com "FansPaySite Demo")

Simplified demonstrative setups for testing videochat app without registration:
* [Video Call PHP / HTML5 Videochat on Wowza SE](https://demo.videowhisper.com/videocall-html5-videochat-php/)
* [Video Call PHP / HTML5 Videochat on VideoWhisper WebRTC](https://demo.videowhisper.com/p2p-html5-videocall/)
* [Live Streaming PHP / HTML5 Videochat on Wowza SE](https://demo.videowhisper.com/html5-videochat-php/)
* [Live Streaming PHP / HTML5 Videochat on VideoWhisper WebRTC](https://demo.videowhisper.com/vws-html5-livestreaming/)
* [Webcam App (Simple Broadcast) Demo](https://demo.videowhisper.com/Webcam-Streaming-WebRTC/)
* [Cam/Mic Recorder HTML5 - Standalone](https://demo.videowhisper.com/cam-recorder-html5-video-audio/)
* [Random Videochat](https://2wayvideochat.com/random-videochat/)


== Frequently Asked Questions ==

= How does following a creator work? =

Visitors sign in and explicitly choose Follow on the creator landing page. The plugin saves one room and creator reference on the visitor’s WordPress account for this site. Visitors can unfollow on that page. Following does not send messages, grant paid access or charge the visitor. The preference is included in WordPress personal data export and erasure. Exclude the landing page from full-page caches so room status and account controls stay current.
= How does the Live Experts booking link work? =

With Appointment Booking active, open **Scheduled bookings** in the room and select the assigned provider’s services. Clients can book those services from the directory or profile and join their scheduled call from My Bookings. For another scheduler, choose a published page in the room editor. That scheduler handles the appointment and any checkout. Instant voice and text consultations use the Paid Videochat request flow.

= How are scheduled calls delivered and billed? =

Scheduled audio and low-resolution video use the same-site Appointment Booking relay. Paid Videochat checks the room’s access rules as well as the appointment. The client sees and accepts the rate before joining. MicroPayments holds credits for connected time and returns unused credits at settlement. Configure reliable WordPress scheduled jobs so abandoned calls can settle.

In the Appointment Booking 0.13.0, confirm **Paid Videochat** is enabled under **VideoWhisper → Appointment Booking → Integrations**. Scheduled call rates remain under **Pay Per Minute** in Paid Videochat. WooCommerce ticket checkout applies to events.

= Where do I report security bugs found in this plugin? =

Please report security bugs found in the source code of the Paid Videochat Turnkey Site plugin through the [Patchstack Vulnerability Disclosure  Program](https://patchstack.com/database/vdp/9e5fc684-5821-4437-bf83-c5ad28ce57e7). The Patchstack team will assist you with verification, CVE assignment, and notify the developers of this plugin.


For an account already connected through Remote Connect, an administrator visit
after upgrading automatically sends this site's generated callback URLs and
account credential to the configured CRM Remote Connect settings/push endpoints
(default https://consult.videowhisper.com). This maintains streaming login and
source-inventory callbacks. Failed setup retries no more than hourly on admin
visits; the relevant settings section provides status, retry and provider instructions. It
does not rotate the provider's streaming account token. No new account is
registered by this migration.

= Which languages are included? =

The plugin includes these translations: Romanian (ro_RO), Spanish (es_ES), German (de_DE), French (fr_FR), Brazilian Portuguese (pt_BR), Japanese (ja), Italian (it_IT), Dutch (nl_NL), Polish (pl_PL), Turkish (tr_TR) and Arabic (ar). WordPress selects the site language for visitors and each user’s chosen language for the dashboard. WordPress.org language packs take precedence when installed. Saved custom email and message texts and option defaults are shown as saved; they are not translated automatically.

**Translation disclaimer:** bundled translations may be generated or reviewed by AI agents and are provided as a starting point. Review them for your site, especially billing, access and consent wording. Corrections and new languages are welcome through the support channels. New interface strings in this release use English until their translations are updated.



= Optional CRM trial status =
The native account connection can show trial deadlines, verification requirements and paused-account guidance from the configured VideoWhisper CRM. This requires explicit consent in Account / trial status. The CRM and service administrator separately configure and activate any trial policy. Existing Free plugin functionality does not require this optional status connection.

After consent, status/verification requests send the existing private account credential in the HTTPS body to https://consult.videowhisper.com/ . A public proof endpoint returns only a fresh, site-bound HMAC; support links prefill the public site URL and plugin name. Status refresh can run at most hourly when WordPress cron runs. Notice snooze/hide preferences apply only to the current administrator and account; service enforcement remains on the server. Service terms: https://www.videowhisper.com/view.php?p=Terms+of+Use . Privacy: https://www.videowhisper.com/view.php?p=Privacy+Policy . New trial-status strings currently use English fallback; existing bundled locales need those new entries translated/reviewed for these additions.

= Free scheduled meeting sessions =

Eligible performers can open **Performer Dashboard → Meeting sessions** to create an immediate meeting or schedule one with free named reservations using [Appointment Booking](https://wordpress.org/plugins/videowhisper-appointment-booking/) 0.14.0 or later. Select [Video Conference](https://wordpress.org/plugins/videowhisper-video-conference/) 0.8.1 or later for a four-person conference with up to three attendee seats. The existing HTML5 Videochat and Webcam WebRTC interfaces support one booked attendee per session. Share the Registration link, optionally list the event on the site, and use Manage seats to view or cancel a confirmed reservation. Attendees open their room from My Bookings during the booked window.

== Changelog ==

= 8.1.4.10 =
* Security hardening for private show admission and continuation, account record files, performer go-live actions, and studio actions. Thanks to 0xbaaba for the responsible disclosure.
* Add the Adult Cam Marketplace recipe, consent and moderation workflows, and a read-only fictional room preview.
* Add JSON room import with draft defaults, recipe filters and featured image support.
* Make child settings tabs more compact and remove the duplicate settings label.

= 8.1.4.8 =
* Add Meeting sessions to the Performer Dashboard for immediate rooms and scheduled sessions with free reservations.
* Share registration links, manage individual seats, and optionally list scheduled sessions on performer profiles and in the directory.

= 8.1.4.7 =
* Add optional scheduled pay-per-minute video, audio and text services to the Live Experts room workflow.

= 8.1.4.6 =
* Add a free video call service and client booking links to the Live Experts room and Performer Dashboard when Appointment Booking 0.9.9 or later is active.

= 8.1.4.5 =
* Add Live Experts setup, appointment management and calendar settings to the frontend Performer Dashboard.
* Show My Bookings inside the frontend Client Dashboard when the Booking integration is active.

= 8.1.4.4 =
* Add scheduled text and audio booking setup to the Live Experts room workflow when VideoWhisper Appointment Booking is active.
* Show service-specific booking links on eligible room profiles and listings.

= 8.1.4.3 =
* Translate the DeepL chat translation messages and language refresh controls in the bundled locale catalogs.

= 8.1.4.2 =
* Require an active, authorized videochat session for DeepL chat translation and an administrator-approved form submission to refresh supported languages.
* Start viewer playback reliably when a camera begins broadcasting as soon as the room opens.
* Clarify site setup, optional integrations and wallet requirements.

= 8.1.4.1 =
* Load the registration form before submitting and retain the declared plugin, site, and answers.

= 8.1.4 =
* Add the Single-Creator Live Site recipe with one approved public room, a weekly schedule and an optional branded landing-page draft.
* Let signed-in visitors follow or unfollow the creator. The preference stays on the site and is included in WordPress personal data export and erasure.
* Reuse the room's configured app, access rules and billing. Paid private requests from the public room use the existing HTML5 Videochat pay-per-minute flow.

= 8.1.3 =
* Keep titles, previews and room actions inside Full Row List cards on small screens.

= 8.1.2 =
* Fit the listing footer within narrow screens and label the layout controls for assistive technology.

= 8.1.1 =
* Open Settings on Site Setup and group the remaining settings into categories. Keep existing tab links and the original setup checklist.
* Show recipe directory shortcodes and editing links in Listings.
* Stack listing filters above the results on small screens and contain room previews and featured ribbons within the viewport.

= 8.1.0 =
* Add reviewed Site Setup recipes for Generic Videochat, Psychic Readings and Live Experts with optional directory drafts.
* Add responsive advisor and expert cards, room and profile links, specialty filters, rates and availability.
* Confirm the rate before sending a private voice or text request. Use HTML5 Videochat for the existing paid route and support an optional managed voice bridge when configured.
* Add a booking page per expert and keep instant consultations optional.

= 8.0.0 =
* Bundle the GPL videochat apps.
* Use the fixed Developers capture profile for outgoing Free media.
* Preserve the current host permissions, settings, and session behavior.


= 7.5.29 =
* Security: Require authenticated, room-scoped form actions and verified file ownership for restream changes. Existing unmanaged stream files are retained for administrator review.

= 7.5.28 =
* Standardize streaming frameRate with compatible reads of saved framerate values and conservative conflicting plan ceilings. Keep existing app/site settings and service permissions.
* Compatibility at version-one wire boundaries mirrors the canonical value for older installed clients; no independent second frame-rate setting.
* A coordinated server update must precede renaming stored plans; preparing this candidate activates no trial, billing or plan change.

= 7.5.27 =
* Include the companion integration API guide in the published package as VIDEOCHAT-HOST-API.txt. Runtime behavior is unchanged.


= 7.5.26 =
* Refresh the HTML5 Videochat runtime using the maintained Vite build chain, preserving existing license checks and app behavior. Complete dependency audit: zero known findings on 2026-11-17.
* Load only actual JavaScript and CSS entries; preserve matching third-party notices.
* Add versioned local app-provider, settings and default hooks for companion plugins; no companion is required. Refresh WebRTC app assets and audio-mode screenshot descriptions.


= 7.5.25 =
* Adds consented private account-status checks, remaining trial time, domain verification and administrator notice controls. Service trial limits apply only after the provider enables an opted-in plan; updates do not activate restrictions.


= 7.5.24 =
* Keeps status attempts five seconds apart during private calls, including fast HTTP failures, to avoid retrying every second.


= 7.5.23 =
* Adds audio/text participation and device-free text joining in the bundled Webcam App.
* Adds an optional voice consultation preset, consistent session billing terms, serialized status updates and retained reconciliation for unconfirmed private settlement.
* Adds translated app/configuration messages; bundled locale catalogs need updating for these new messages.


= 7.5.22 =
* Adds optional account trial status, domain verification and per-user notice controls. Trial enforcement requires a separately configured CRM and compatible service server; existing accounts remain unchanged by this plugin update.


= 7.5.21 =
* Limit social share metadata to the configured public performer post type. Unrelated paid posts and downloads no longer contribute their body to Paid Videochat metadata.
* Omit password-protected, unpublished and MicroPayments-restricted performer metadata; keep public descriptions as escaped plain-text excerpts. Native room, payment, streaming and access workflows are unchanged.

= 7.5.20 =
* Security: strengthen Wowza streaming login and honor the configured streaming server IP allowlist.
* Compatibility: Wowza module and server configuration compatibility is unverified; refresh saved encoder and player settings and contact support for assistance.
* Security: protect location editor values in scripts and form fields.

= 7.5.19 =
* Security: harden public webcam listing controls and safely encode listing filters.
* Compatibility: custom listing IDs now use only letters, digits and underscores; update custom selectors if needed.

= 7.5.18 =
* Security: protect guest videochat sessions with a browser-held session cookie, restrict participant metadata and bind room activity to the validated session. Existing guest sessions need to reload.
* Platform: requires WordPress 6.9 or newer and PHP 8.2 or newer.

= 7.5.17 =
* Translations: make frontend, AJAX/REST, room, listing, dashboard, requirements and consent texts translatable (full sentences, numbered placeholders, plural-aware durations and counts) and refresh the outdated catalogs with translations in 11 languages: Romanian, Spanish, German, French, Brazilian Portuguese, Japanese, Italian, Dutch, Polish, Turkish and Arabic (machine-assisted; WordPress.org language packs take precedence).
* Developer: refreshed translation template (.pot) with translator comments.

= 7.5.16 =
* Security: require ID-bound nonces for push destination removal, ban removal, call deletion and room setup saves; admin restream stream/file removal requires a nonce and only deletes .stream files inside the configured streams folder.

= 7.5.15 =
* HTML5 Videochat 2026.10.17: refresh socket identity on private/session changes, ignore stale renewal results, preserve selected collaboration streams use the authenticated session peer name and stop automatic retry loops after session rejection.
* Fix: pass the authenticated session to HTML5 playback panels in playback, audio, two-way and collaboration layouts so peer PIN renewal can complete.
* Setup: manual Update Settings applies this plugin’s callbacks even after another plugin/site was selected. Sync Account imports account settings first; automatic updates keep conflict protection. Show retrieved/imported/pushed setting names or counts.
* Security setup: automatically migrate callback URLs for connected accounts on an administrator visit and after account import. Show normal status in the relevant settings sections and warnings only for setup failures or required actions.
* Security: escape registration/profile form values, reject invalid registration nonces, never reflect passwords; replace browser account tokens with short-lived peer PINs and redact callback logs.
* Fix: renew session-bound HTML5 peer PINs before each connection/reconnect, including after the initial five-minute PIN expires.
* Fix: return newly generated stream PINs as strings for strict streaming-server validation.

= 7.5.14 =
* Security: Restrict paid-message threads to the sending client, the room's owner or assigned performer, and administrators. Enforce the selected room before accepting a performer reply.
* Security: Escape message-thread titles, names, message content, attachment names, and attachment URLs before rendering.

= 7.5.13 =
* Security: Reject non-positive tips, enforce wallet transaction directions, and validate custom room rates before saving.
* Security: Require nonce, login, and donation-role authorization for HTML Chat tips.
* Security: Remove unauthenticated RTMP session disclosure and configuration changes; replace the historic default stream key with a generated key.
* Security: Return fixed JSON for invalid streaming notifications without reflecting request data.
* Fix: Add configurable checked-in performer tip sharing, subscription-aware group billing, and timed room-ticket settings.
* Administrators upgrading Wowza session control from the old default key should save the stream settings and replace the generated Application.xml configuration on the streaming server.

= 7.5.12 =
* Security: Protect HTML5 Videochat sessions with per-session credentials and logged-in account binding.
* Fix: Use the public WordPress AJAX endpoint and prevent page caches from reusing app sessions.

= 7.5.10 =
* Preserved paid question and answer recording integration with the new Webcam, Microphone & Screen Recorder Free app, while retaining legacy HTML5 Videochat filename support.

= 7.5.7 =
* Moved screenshots to SVN assets and updated WordPress.org support metadata.
* Replaced direct asset file tags with WordPress enqueue APIs in app and admin loaders.

= 7.5 =
* Add support (hooks) for external plugins including VideoWhisper Site Manager agent tools and instructions for administrators, moderators, and performers to manage settings, review pending performers, and manage their own rooms.
* Integrate Webcam App for simple Video Calls & Random Chat. 
* Improved admin settings with visual editors for profile fields, administrative record fields, group chat modes, and room templates.

= 7.4 =
* Integrate Webcam App for simple broadcast interface (WebRTC live streaming)
* VideoWhisper automated configuration

= 7.3 =
* Code improvements after general review: (security, translations)

= 7.2 = 
* New profile field types: continent, country, region, languages, location
* Location field loads by AJAX when filling (select continent, then country, then region)
* Comprehensive location data (7 continents, 240+ countries, 4200+ regions)
* Comprehensive language data (270+ languages)
* Languages and location fields are available for filtering listings
* Location filtering can be used as combination of continents, countries, regions

= 7.1 =
* Support for VideoWhisper server for RTMP/HLS 
* Import settings from VideoWhisper account

= 6.12 =
* Contest categories: performers can easily add their rooms to contest categories from Performer Dashboard: Contests section
* Room votes from HTML5 Videochat

= 6.11 =
* Multi select room profile fields
* Select multiple options for each filter when browsing rooms

= 6.10 =
* SightEngine integration for live streaming moderation (customizable: detect nudity, weapons, drugs, violence, etc)
* Room suspension timeout (unsuspend after some time)

= 6.9 =
* Multi persons account support (partners, couples, groups): collect personal records for each person
* Define personal administrative records (collected per person) and custom person types
* Dynamic AJAX form with personal records on registration
* Edit personal and account records from performer dashboard & backend edit user screen 
* Add / Remove persons from Performer Dashboard / Edit User Screen

= 6.8 = 
* Define required administrative fields
* Custom message & email for performers when their register & confirm or update their administrative records
* Edit administrative records from backend (when editing user profile in WP), including document uploads
* Payout Reports: save all payouts and generate/save reports (as csv)

= 6.7 = 
* Payout lists generator: generate mass payout lists
* Payouts: generate payout lists, export to CSV, mark as paid, make local token wallet transactions
* Lovense toy detection and display in listings with filtering (requires resetting listing templates)

= 6.6 =
* Allowed Plugins Filter, a must use plugin that filters plugins on AJAX requests for optimal resource usage, security, scalability
* Admins can toggle APF and configure plugins to load on AJAX requests from APF Optimizer menu

= 6.5 =
* Latest HTML5 Videochat generates and uploads camera snapshots (and no longer relies on WowzaSE & FFmpeg)
* Floating logo in HTML5 Videochat videos (for watermarking content in case of screen recording)

= 6.4 =
* Support for the new [VideoWhisper WebRTC](https://github.com/videowhisper/videowhisper-webrtc) signaling server for P2P live streaming (SSL, STUN/TURN support)
* Auto mode for WebRTC: use Wowza for group streaming and VideoWhisper WebRTC for P2P
* Togle 2 way in private video/audio chat (disable to ensure client privacy)
* List MicroPayments subscriptions and purchased content in Client Dashboard

= 6.3 =
* Restreaming (RTSP IP Camera) Support based on Wowza SE stream configuration files
* Multiple re-stream addresses can be added per room from Performer Dashboard : Streams tab
* When not live performer can select a stream to show in room until going live (which shows webcam)
* Streams show as Views in HTML5 Videochat action bar for switching
* When live, performer changes default room view (webcam or a stream) and can assign streams to slots in Collaboration mode
* Client switches between streams locally (only for himself) in Videochat
* PHP 8 compatibility changes
* Performers can switch group mode live from action bar
* HTML5 Videochat chat recording adds Screen Sharing in addition to Webcam, Microphone

= 6.2 =
* Multilanguage: users can specify preferred language that shows as flag in user list
* DeepL API integraton for live translations on request
* Frontend registration without activation email (option)
* Minimum balance for unlimited free chat time (setting)

= 6.1 = 
* Random match calls: match clients with performers in video calls
* Random match form to define criteria, both for performer rooms and clients.
* Matchmaking fields on registration for performer/client.
* Moderator roles, hidden in group chat and do not generate charges

= 5.9 =
* Collect user mobile number for SMS notifications on questions/messages, frontend password reset
* WP SMS & WP Twilio Core integration for SMS notifications
* Added instructions for Larix Broadcaster mobile apps instead of Wowza GoCoder (removed)

= 5.8 =
* Lovense browser/extension integration: broadcaster notifies API when receiving tips
* Bonus earning rate after certain time spent online

= 5.7 = 
* Screen Sharing including mixing audio with microphone
* Ember current room in BuddyPress/BuddyBoss profile
* Live Rooms in performer BuddyPress profile
* Video Questions in performer BuddyPress profile
* Include reason to display when rejecting account
* Email notification on account approval, rejection
* User filter in backend: not verified, approved, rejected

= 5.6 = 
* Listings filters as accordion menus instead of dropdowns (option)
* Custom room profile fields as filters
* Frontend forgot password recovery forms
* Paid question attachments and custom price
* List selected digital content items on room pages
* Paid question video/audio recordings with HTML5 Webcam Microphone Recorder Forms plugin
* Custom menus for performer, client, studio or regular members

= 5.5 =
* Special frontend registration pages for client/performer/studio
* Account activation by email link (when registered with the special pages)
* Terms of Use and Privacy Policy pages
* Goals for room gifts
* Google reCAPTCHA v3
* Push performer streams to RTMP platforms
* Studios can collect payments from performers
* Goals tab and manager in application

= 5.4 =
* Text only mode for simple and advanced interfaces
* Private audio call and text modes
* Packet loss reporting for WebRTC streaming
* List new rooms in BuddyPress Activity
* Performers select WooCommerce products to show in room profile
* BuddyPress profile links in chat
* Send audio recording from text chat in HTML5 Videochat
* Send video recording from text chat in HTML5 Videochat

= 5.3 = 
* BuddyPress groups integration: each group can have own room accessible only by its members, where all admins can become performers
* Extra performer roles, to allow multiple types of users to manage rooms
* Chat replies, mentions
* Chat auto insert basic emoticons 
* Audio only layouts

= 5.2 =
* Kick, Ban
* Sound notifications
* User tab count
* Option to setup locked call as paid or free
* Checked in performers also share Tips/Gifts in addition to Pay Per Minute
* Stream recording on request, directly in suitable container without transcoding, including from WebRTC 
* Document uploads for administrative records 

= 5.1 = 
* External broadcast encoder support (OBS, GoCoder)
* Improved presentation files: all files  displayed as video/audio/downloads.
* Higher Chrome bitrate selection reliability
* Emoticons

= 4.9 =
* Paid messages: Pay per message/question, performer gets paid on reply.
* Client Dashboard page/shortcode: Access balance and messages/replies.
* Featured webcams show with a ribbon with featured level (and first in default order)
* Direct private show requests (from webcam list)
* Setup private calls with URL from performer dashboard
* HTML5 Videochat:
 * Supports voyeur mode
 * Direct private call waiting lobby (wait for performer to get online and automatically request private)
 * Audio Only mode: shows only microphone controls, room picture/screenshot instead of video
 * Reveal mode: reveal webcam on request after some time
 
= 4.8 =
* HTML5 Videochat improvements:
 * Split view in collaboration mode (multiple streams and documents)
 * Display slots (1,2,4,6) for split view, toggle collaboration mode
 * Conference mode (split view and all users can start camera)
 * Translation support for most important texts
 * Improved chat dark mode
 * Icon/Text/Full tab menus
 * Disable private call requests

= 4.7 = 
* Instant room shortcode [videowhisper_cam_instant] to instantly access own room (automatically created)
* Full Page App Videochat template
* HTML5 Videochat improvements:
 * (HTML5 Videochat) Site Menu
 * enable dark mode from config
 * toggle simple/advanced interface (with user list) from settings
 * Fomantic UI (Semantic UI fork with interface improvements)
 * room options tab: switch public/private at runtime
* WYSIWYG editor for profile fields

= 4.6 = 
* Global Site GeoBlocking: prevent users from countries or regions from accessing site contents
* Collaboration mode with tabs in HTML5 Videochat app
* File sharing tab with drag & drop multi file upload in HTML5 Videochat app
* Dark mode in HTML5 Videochat app
* Bitrate adaptation based on resolution, in HTML5 Videochat app 
* Show images and videos on main screen from Files tab in collaboration mode
* Presentation tab for broadcaster to remove file and resume streaming
* Users tab for collaboration mode to display in presentation
* Bitrate stats for broadcasting and playback

= 4.5 =
* Random Videochat (Next button) in HTML5 Videochat app
* Filter rooms by Free/Paid status
* WYSIWYG editor for performer dashboard message
* HTML5 Videochat as default interface if available and performer is offline
* Teaser loops in HTML5 Videochat if performer is offline 
* [videowhisper_cam_random] shortcode for showing a random webcam room

= 4.4 =
* VideoWhisper HTML5 Videochat App (beta version)
* Grid/List layout
* Support category, description, featured rating, status code in listings
* Sort listings by rating in category (after selecting a category)
* Dedicated webcam profile page
* Support for configuring inverted (dark mode) interface and other Semantic UI classes
* Setup requirements checkpoints and review page

= 4.3 = 
* Admin bar menus and user profile menus for performer/studio
* Automated AAC codec detection and configuration for FFMPEG
* RTMP Session Control
* HTML5 WebRTC basic group videochat interface (html5 broadcast for performance, playback for clients, html chat)
* HTML Chat Balance and custom Tips with AJAX, image, sound

= 4.2 =
* WooCommerce Wallet integration
* Multi Wallet support: active wallet, transfer balance to active wallet

= 4.1 =
* Semantic UI integration
* Multi-select (toggle) profile fields
* Integrate Rate Star Review to review webcams and list reviews
* Sort by rating, number of ratings, rate popularity (sum of ratings)
* Show rating stars in listings
* Backend tool to assign performers to studios

= 3.9 = 
* Performers can configure custom paid group mode rate (controlled feature)
* Performers can configured custom 2 way slots for group mode (controlled feature)
* Performers can lock their room page with a password (controlled feature) required for everybody on room page and enforced for clients in app login
* Counters for paid sessions (available in room listing templates)

= 3.8 =
* Private show modes: Video Chat, Audio Chat, Text Only
* Search by tags (multiple comma separated values) or name
* Custom labels for adjusting solution for specific themes
* Low balance client warnings with sound and custom message at 2 custom amount levels

= 3.7 =
* Live preview of drawings in presentation mode
* Presentation mode configurable per room from frontend if feature is enabled

= 3.6 =
* Auto pause streaming after private videochat
* Custom room entry link option

= 3.5 =
* Advanced location bans: supports country, region, city, continent code
* Performance improvements: cache webcam listings, timeout offline checks for ffmpeg processes
* Pending balance check/preview for clients (estimates incomplete paid sessions)

= 3.4 =
* Presentation Mode: Slide show, file sharing, slide annotations including whiteboard

= 3.3 =
* Archiving and automated import of webcam streams for configured group modes

= 3.2 =
* Automated import of webcam snapshots in picture galleries for group and private chat

= 3.1 =
* 2 Way special group user mode
* Voyeur special group user mode
* Special layout code for 2 way modes
* Chat filtering regex configuration

= 2.9 =
* Video preview on listing page (preview of teaser video as configured in VideoShareVOD)
* Custom amount tips (value input by tipper), custom tip colors
* Fixed adaptive layout code options
* Featured webcam listings

= 2.8 =
* Visitor daily time limit
* Free chat daily time limit
* Teaser video (on webcam page) based on VideoShareVOD

= 2.7 =
* Performer can kick and ban users from own room

= 2.6 =
* Account administrative records for verification, payouts
* Verify users, disabled access for unverified providers

= 2.5 =
* Performer Checkin: Multiple performers can be checked in for sharing paid group session profits

= 2.4 =
* Paid Group Modes: define group chat modes from backend

= 2.3 =
* Webcam profile details: unlimited custom fields of different types can be added

= 2.2 =
* Studio Role: Studios can manage multiple performers and webcam listings
* Multiple webcam listings: performers can select between available webcam listings (created by them or the studio)
* Fake performer, picture selection improvements

= 2.1 =
* Multiple Webcams: Performers can broadcast multiple cameras and viewers can switch to different angles
* Private Mode: Performers can toggle private chat 1 way or 2 way
* Custom loader (animated GIF) while loading interface
* Custom message (announcement) in performer dashboard

= 1.15 =
* Schedule video playlists: Fake live performer (as video loop) for configured accounts

= 1.14 =
* HTML chat for HLS / MPEG Dash client provides public for mobile users

= 1.13 =
* MPEG Dash Support HTML5 live video streaming for Android and most HTML5 capable browsers
* Custom earning ratio: admin can quick edit webcams to setup both earning ratio and CPM

= 1.12 =
* Ban countries feature: Performer can ban list of countries from accessing webcam in AJAX lists or page

= 1.11 =
* Performer pictures: Picture Gallery integration to upload/import pictures and show on performer's page

= 1.10 =
* Performer videos: VideoShareVOD integration to import/upload videos and show on performer's page

= 1.9 =
* Admin tool to monitor all connecter users, identify their IP, spy on published streams

= 1.8 =
* HLS transcoding for performer stream (allows mobile users to watch live stream on iOS/Android)

= 1.7 =
* Tips customisable from backend (amount, label, sound)
* Floating logo image over video
* Client cam starts only in private show, if enabled, for 2 way videochat
 
= 1.6 =
* Live video preview with shortcodes
* New fields to show in cam list: brief, tags, cpm
* Set message/behaviour for client view when performer is offline
* Listing customization settings

= 1.5 =
* Listing filters by status and availability
* Backend improvements, listings with snapshot, sort by last time online, quick edit Custom CPM
* Custom features can be enabled for different performer classes and their rooms:
* Custom show cost per minute (CPM) per room
* Upload room picture, write description (profile, bio, schedule)
* Access list per room
* Access fee per room (one time fee for public access)

= 1.4 =
* More listing and filtering options

= 1.3 =
* Multiple improvements and fixes

= 1.0 =
* Integrates VideoWhisper Video Messenger

== Upgrade Notice ==

= 8.1.4 =
Open Site Setup to preview Single-Creator Live Site. Select a published creator room, enter weekly start times, and optionally create a draft to review before publishing.

= 8.1.3 =
Open Settings to find Site Setup and the grouped tabs. Your existing tab links and listing options continue to work. Classic listing layouts fit smaller screens.

= 8.1.0 =
Site recipes are optional. Back up the site and complete active calls before updating. Preview and apply Site Setup only if you want a recipe.

= 8.0.0 =
Includes updated browser videochat apps. Verify your streaming connection and test an existing room or channel after updating.


= 7.5.19 =
Security update for webcam listings. Custom listing IDs are limited to letters, digits and underscores; check custom selectors after updating.

= 7.5.17 =
Adds interface translations in 11 languages and makes more frontend text translatable. No settings or content changes.

= 7.5.15 =
Security update: connected accounts update streaming callbacks automatically. Check the VideoWhisper settings section if setup needs attention. HTML5 connections now require account/user/PIN support.

= Trial status translation coverage =

The English template includes the new account-status and consent text. Bundled locale catalogs do not yet cover all these additions and use English fallback. Translations may be generated/reviewed by AI agents; review billing, access and consent wording for your site.
