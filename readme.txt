=== Parva Shield – Content Guard ===
Contributors: parvashield
Tags: content-moderation, submissions, community, reports
Requires at least: 6.2
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 0.5.15
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Connect a WordPress website to Parva Shield for moderated visitor submissions and content reporting.

== Description ==

Parva Shield is the approval layer between submission and publication. Visitor submissions are sent to your private Parva Shield workspace and remain unpublished while moderators review them.

This connector release includes:
* Site-specific credential connection and diagnostics.
* A visitor submission form shortcode with optional image and video attachments (up to five files, 20 MB each, or less if the WordPress server's upload limits are lower).
* A report-content form shortcode.
* Signed moderation hand-off that creates an unpublished WordPress draft after approval.
* Draft tracking to prevent duplicate posts for the same submission.
* Private media storage with signed uploads; attachments enter the dedicated moderator media-review queue.
* Server-to-server HTTPS requests; credentials are not exposed to visitor browsers.
* A branded Parva Shield settings header.

The forms work on cached pages: a small script fetches a fresh security token just before sending. If a form cannot be sent, the visitor sees the reason and the form is shown again with their entries filled in.

== External Services ==

This plugin connects to the Parva Shield cloud service, operated by Caolan Hunt trading as Parva Shield. The service provides the moderation workspace, submission and report handling, moderator review, media review, and the signed publishing hand-off to WordPress. These are core plugin features and are not used only for licence validation.

Service: https://www.parvashield.co.uk/

The plugin sends information to Parva Shield when a visitor submits the submission form, submits a content report, a site administrator tests the connection, or Parva Shield sends an authenticated publishing request to the connected WordPress site.

Depending on the action, information sent to or processed by the service can include:
* The connected website URL and Parva Shield website identifier.
* The connection credential for server-to-server authentication, and the plugin version.
* Submission details entered by a visitor: name, email address, title, optional category, contribution text, and confirmation that the submission guidelines were accepted.
* Report details: the related submission identifier, report reason, description, and any name or email address the reporter chooses to provide.
* Optional uploaded images and videos, together with their file name, media type and file size.
* Technical information needed to process the request and protect the service.

Submission and report information is sent from the WordPress server to the Parva Shield service over HTTPS. Optional media is uploaded using a short-lived signed upload URL to private Supabase Storage, which is used by Parva Shield for file storage. The plugin does not send the connection credential to a visitor's browser. Parva Shield uses the information to provide the moderation workflow requested by the website operator. The operator is responsible for making sure its own privacy notice explains the collection and use of visitor information.

Parva Shield privacy policy: https://www.parvashield.co.uk/privacy
Parva Shield terms and conditions: https://www.parvashield.co.uk/legal/terms
Supabase privacy policy: https://supabase.com/privacy

Please review these policies before connecting the plugin. Use of the Parva Shield service is subject to its terms and privacy policy. The Parva Shield privacy policy explains the service's data handling, retention, processors and data protection rights.

== Installation ==

1. Upload the parva-shield folder to /wp-content/plugins/.
2. Activate the plugin.
3. Open Settings > Parva Shield.
4. Enter your Parva Shield API URL, registered website URL, website ID and one-time connection credential.
5. Save and test the connection.

== Shortcodes ==

[parva_shield_submission]

[parva_shield_report]

Place the report shortcode on the WordPress post created by Parva Shield. The plugin automatically reads the internal submission reference saved on that post; customers do not need to copy or enter a UUID. The cloud API checks that the submission belongs to this connected website and is approved or published.

== Uninstalling ==

Deleting the plugin removes its connection settings, its internal lookup entries and any form entries still waiting to be shown again. Posts and media created from approved submissions are part of your site's content and are kept.

== Security ==

The connection credential is stored as a WordPress server-side option and sent only in server-to-server HTTPS requests. The cloud stores only a SHA-256 hash of the credential. Do not share the credential or place it in page content.

== Changelog ==

= 0.5.15 =
* Forms keep working on cached pages: the form script fetches a fresh security token before sending, and an expired form is shown again with the visitor's entries instead of a "Security check failed" page.
* When a submission or report cannot be sent, the form is shown again with the visitor's entries and the actual reason (for example, a validation message from Parva Shield, a connection problem or a service outage). Messages are no longer passed in the page address, so they cannot be spoofed with a crafted link.
* Uploads larger than the server accepts now return to the form with a clear message instead of a blank page. The form shows the server's real per-file and total limits, and the browser checks files before sending.
* When some attachments fail, the confirmation names each file and the reason.
* Retrying a draft from Parva Shield no longer overwrites, unpublishes or moves back to draft a post that already exists; it only adds approved media that is still missing. A post moved to the bin is replaced with a new draft.
* The draft endpoint checks the Parva Shield signature in its permission callback and returns the post's edit link.
* Result pages are excluded from page caches.
* Report reasons and the hidden spam-trap label are translatable.
* Fix a PHP warning when a report failed without an HTTP status.
* Deleting the plugin removes its settings and internal entries.
* Styles also load when a form is placed outside the post content, and duplicate CSS rules were removed.

= 0.5.14 =
* Replace post-meta value searches with non-autoloaded indexed option lookups for submission drafts and imported media.
* Preserve submission and media identifiers in post meta for compatibility with existing workflows.
* Update the plugin version.

= 0.5.13 =
* Load plugin styles through WordPress enqueue functions on the relevant screens and shortcode pages.
* Move dashboard, submission and report form CSS into a dedicated stylesheet.
* Update the plugin version.


= 0.5.12 =
* Clarify read-only redirect parameters for nonce analysis.
* Sanitize uploaded filenames before processing media metadata.
* Update the plugin version.

= 0.5.11 =
* Improve output escaping and uploaded-file handling flagged by Plugin Check.
* Replace discouraged direct file deletion calls with the WordPress file API.
* Add translator context comments and update the plugin version.

= 0.5.10 =
* Add suggested Parva Shield data-processing wording to the WordPress Privacy Policy guide.
* Update the plugin version to 0.5.10.

= 0.5.9 =
* Add a branded, prominent shortcut to open the Parva Shield dashboard from plugin settings.
* Keep the plugin version reported to the API aligned with this release.

= 0.5.8 =
* Warn visitors when an optional media attachment fails during submission.
* Detect upload validation, transfer and media-registration failures rather than silently ignoring them.
* Preserve successful text submissions when optional media uploads are incomplete.

= 0.5.7 =
* Add Parva Shield branding to the WordPress plugin settings header.
* Keep the plugin version sent to the Parva Shield API in sync with the release.

= 0.5.6 =
* Show a safe, actionable reason when a WordPress report submission fails.
* Keep report submission success and failure feedback visible to visitors.
* Automatically link the report shortcode to the Parva Shield submission when placed on a connected approved WordPress post.
* Display clear success and error feedback after a report is submitted.
* Keep explicit submission UUID support for pages and other placements.
* Keep the permanent Parva Shield production domain as the default API address.

= 0.5.0 =
* Transfer only moderator-approved images and videos into the WordPress Media Library and draft content.
* Reuse imported attachments on retries to avoid duplicate media.

= 0.4.0 =
* Add optional image and video attachments to visitor submissions.
* Upload directly to private storage using short-lived signed upload URLs.
* Queue all WordPress-submitted media for moderator review.

= 0.3.0 =
* Prevent duplicate draft creation during concurrent publishing retries.

= 0.2.0 =
* Add signed WordPress draft creation after moderator approval.
* Track draft creation and link moderators to the WordPress editor.

= 0.1.0 =
* Initial connector with site connection, submissions and reports.
