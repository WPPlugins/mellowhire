=== mellowhire ===
Contributors: accomplicehq
Tags: jobs, job listings, careers, recruitment, applications
Requires at least: 6.1
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.3.5
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Show your mellowhire job listings on WordPress and take applications directly on your own site.

== Description ==

mellowhire is a recruitment service for managing jobs and applications. This plugin brings published jobs and open applications from a connected mellowhire workspace into WordPress as native job posts. Use the **mellowhire Jobs** Query Loop variation to create a careers page and your active WordPress theme to lay out each job. Applicants can apply on your site and your team can review the application in mellowhire.

A [mellowhire account](https://mellowhire.com/app/signup) is required. You can connect a Free workspace. Optional features such as custom public branding depend on the connected workspace's plan.

== Installation ==

1. Install and activate **mellowhire** from Plugins → Add New.
2. Open the WordPress integration in mellowhire and copy the API URL and key. Save the full HTTPS address of your WordPress site there to enable video interviews and immediate job updates.
3. In WordPress, open Settings → mellowhire, paste the URL and key, and save. Click **Sync now**.
4. Create a Careers page, add the **mellowhire Jobs** block, then publish the page and add it to your site menu. Open Settings → mellowhire → Help for job-template and styling instructions.

The automatic jobs archive at `/mellowhire-jobs/` is available by URL and marked `noindex` for search engines. Your Careers page and individual job pages follow your site's normal search visibility settings.

== Frequently Asked Questions ==

= How do I switch from the earlier ZIP download? =

Deactivate the older mellowhire plugin installed in the creativehire folder. Install and activate the WordPress.org version, then run **Sync now** under Settings → mellowhire. Existing credentials, jobs, and theme templates are reused. Job URLs use the `/mellowhire-jobs/` base. Once the new version is working, the inactive older plugin can be removed.

= How do I change the look of job pages? =

Choose the bundled mellowhire template under Settings → mellowhire for a styled job page with your theme’s header and footer. For your own layout, use the theme default and edit its single-job template. The Help tab includes a CSS example.

= Where can I get help? =

See the Help tab in WordPress or [contact mellowhire](https://mellowhire.com/contact).

== Screenshots ==

1. Adding the mellowhire Jobs variation in the block editor.
2. A published job with its application form.
3. The Help tab under Settings → mellowhire.

== External services ==

When an administrator saves a mellowhire API URL and key, the plugin uses the configured mellowhire service to retrieve job descriptions and application form settings, and to register the WordPress site's URL and job permalinks. Job changes can be pushed from the service to the WordPress webhook using the same key. Individual job pages retrieve public branding. The plugin makes no mellowhire requests until the connection is configured.

When an applicant submits a form, WordPress sends the job ID, applicant contact details, and form answers to mellowhire. Files go to mellowhire's Google Cloud Storage via temporary upload URLs. If the candidate starts an enabled video interview, the mellowhire recorder opens inside the form and handles the recording. If the workspace enables automatic AI review, mellowhire may process the submission using OpenAI. Connection settings and the synced job posts are stored in WordPress. Application records are managed in mellowhire.

[mellowhire privacy information](https://mellowhire.com/privacy-and-gdpr) · [Google Cloud Privacy Notice](https://cloud.google.com/terms/cloud-privacy-notice) · [OpenAI Privacy Policy](https://openai.com/policies/privacy-policy/)

== Changelog ==

= 1.3.5 =
* Validates attachment types and field names, checks interview responses, and makes settings sanitization explicit.

= 1.3.4 =
* Add French, German, Finnish, Norwegian Bokmål, Danish, Spanish, Italian, and Polish translations.
* Pass the WordPress language to mellowhire forms and interview embeds.

= 1.3.3 =
* Removes the automatic AI summary notice from the application form.

= 1.3.2 =
* Opens the camera preview directly from the video interview field and keeps a separate Start recording button.

= 1.3.1 =
* Moves the jobs archive and individual job pages under /mellowhire-jobs/ and titles the archive Career opportunities.
* Marks the automatic jobs archive noindex and omits it from Yoast SEO sitemaps.
* Uses the selected mellowhire job template on block themes and adds a styled application form and interview button.
* Explains the WordPress site connection required for video interviews.

= 1.3.0 =
* Adds the editable mellowhire Jobs block and the Help tab.
* Updates the brand mark and adds English and Swedish plugin copy.
* Fixes rescheduling after an interval change and preserves post IDs when jobs reopen.

== Upgrade Notice ==

= 1.3.0 =
Sites using the previous ZIP should first deactivate the version installed in the creativehire folder. Activate this version and sync to continue using the same jobs and settings.
