=== Open Siddur Upload Form ===
Requires Plugins: contact-form-7
Stable tag: 1.0.6
License: LGPL-3.0-or-later

Companion to the Contact Form 7 upload form at https://opensiddur.org/upload/.

What it does, for the one form that contains [hidden os-upload-form "1"]:

* Splits the form into steps (You · Your work · Finding it · Sharing · Your profile · Review & send),
  with a progress bar, Back/Next buttons, and a review of every answer before sending.
  "Your profile" appears only for first-time contributors or those who tick "update my profile".
* Shows follow-up questions only when they apply (translations, adaptations, fonts), and offers
  the SIL Open Font License only when "A font" is chosen as the kind of work.
* Suggests existing categories (with their place in the hierarchy) and tags as you type.
  Matching ignores case, accents, and Hebrew vowel points.
* Checks the follow-up questions on the server too, so they're enforced without JavaScript.
* Turns off CF7's automatic <p>/<br> for this form, so the template can be clean HTML.
* Checks that at least one file has finished uploading before leaving the "Your work" step,
  and lists the uploaded file names in the review.
  (File types are set in the form's [dropuploader*] tag; CF7 Drop Uploader 2.4.2+ enforces them.)
* Shows a thank-you panel after sending, with links to the contact form and donations page.

Suggestions come from a static file, wp-content/uploads/opensiddur-upload/terms.json, built on
activation, daily by WP-Cron, and two minutes after any category or tag is added, edited or
deleted. Being a plain file, it isn't blocked by page caching, Cloudflare, or firewall REST rules.
To rebuild it by hand:  wp eval 'OS_Upload_Form::build_terms_file();'

Without JavaScript the form is one long page and still works.

== Files ==
opensiddur-upload-form.php   hooks, validation, terms file, file types
assets/upload-form.js        steps, conditions, help tips, review, suggestions
assets/upload-form.css       styles (inherits the theme's fonts and link colors)
