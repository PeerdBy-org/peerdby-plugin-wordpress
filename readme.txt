=== Peerdby ===
Contributors: peerdby
Tags: certification, expert review, structured data, json-ld, trust
Requires at least: 7.1
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 0.1.4
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Shows the Peerdby certification of your posts and pages: the expert badge and its details, the structured data and an optional Markdown version.

== Description ==

Peerdby connects publishers with verified experts who review and certify their articles. Once an article is certified on Peerdby, this plugin publishes that certification on the WordPress page, rendered by the server so that readers, search engines and AI assistants can read it:

* the Peerdby badge, in the form you choose for each page (expert card, unfolding pill, simple pill, or none);
* under the badge, the certification details, in a folded block of the page's HTML that readers can unfold, with a link to the public verification page;
* the structured data (JSON-LD) produced by Peerdby, that points to your article without replacing your SEO plugin's markup;
* the HTTP headers of the certification;
* optionally, a Markdown version of the page at its address followed by `.md`.

The plugin follows the state of the certificate: a suspended or revoked certificate disappears from the page within the hour, and a page whose last check failed raises a warning in your administration.

To link a page, enter the identifier of its certificate (or paste its verification link) in the Peerdby box of the editor. The badge and its certification details go at the end of the content, unless you place the "Peerdby badge" block, or the `[peerdby_badge]` shortcode, yourself: the details always follow the badge.

The texts published on your pages are in French.

== Installation ==

1. Install and activate the plugin.
2. In the editor of a certified post or page, enter its certificate identifier in the Peerdby box, then save.
3. If the certificate awaits its address, attach the address shown in the box on the certificate page, in your Peerdby space.

Settings > Peerdby lets you choose the content types, turn off the default position at the end of the content, and turn on the Markdown version.

== Frequently Asked Questions ==

= Does the plugin slow down my pages? =

No. The plugin never calls Peerdby while a page is displayed: it reads the state of the certificates when you save, when you open the editor, and once an hour in the background.

= Does the badge load code from another server? =

No. The badge script is shipped with the plugin. The visitor's browser only reads the badge data and the expert's photo from Peerdby.

= Where do the badge and its certification details appear? =

At the end of the content: the badge, and centred under it, in the same container, the "Détails de la certification" block, folded by default, that readers can unfold and that robots and AI tools read in the page. To move them, place the Peerdby badge block, which the Peerdby box can place for you, or the [peerdby_badge] shortcode: the details always follow the badge. In the block editor, the badge block shows the details as the published page will.

= Does it work with an SEO plugin? =

Yes. The plugin keeps its own structured data block. On the page that Yoast SEO, Rank Math or All in One SEO describes, it adds the reviewer and the certification, and changes no value already there. A page that already names a reviewer is left as it is.

= Does it work with a caching plugin? =

Yes. When the state of a certificate changes, the plugin removes the page from the cache of LiteSpeed Cache, WP Rocket, W3 Total Cache, WP Super Cache, WP Fastest Cache, Hummingbird, Cache Enabler, WP-Optimize and SiteGround Speed Optimizer. A CDN or the cache of your host keeps its own rules: clear it after a change.

== External services ==

This plugin relies on Peerdby (https://www.peerdby.com), the service that certifies your articles.

* From your server: for each linked page, the plugin reads the state of its certificate (`/api/public/kit/{certificate}`) when you save the page, when you open its editor, and about once an hour. It sends the certificate identifier, the plugin version (in its user agent) and, for a published page, its address. It sends no data about your visitors.
* From your visitors' browsers: on a page that shows the badge, the browser reads the badge data and the expert's photo from Peerdby. Peerdby then receives the visitor's IP address and the address of your site.

Terms of use: https://www.peerdby.com/cgu
Privacy policy: https://www.peerdby.com/confidentialite

== Changelog ==

= 0.1.4 =
* Fixed: Send the icon and banner to the WordPress.org page
* Fixed: Show the certification again after more than 24 hours without reaching Peerdby
* Fixed: Keep the verification address intact in the badge script tag
* Fixed: Refuse to save the settings without any content type

= 0.1.3 =
* Added: Show the Peerdby logo on the plugin's blocks and settings page

= 0.1.2 =
* Added: Support WordPress 7.2

= 0.1.1 =
* Fixed: Translations come from translate.wordpress.org: the plugin no longer ships nor loads its own.
* Security: A code block of the Markdown version can no longer end before its text does.

= 0.1.0 =
* Added: Link a post or a page to its Peerdby certificate from the Peerdby box, in the block editor and in the classic editor: enter the certificate identifier, or paste its verification link.
* Added: Badge of the reviewing expert, chosen page by page: an expert card, a pill that unfolds the card, or a simple pill. Its script is shipped with the plugin.
* Added: Certification details under the badge, in a folded block that readers can unfold and that robots and AI tools read in the page. The expert is named by first and last name.
* Added: One placement for the badge and its details: the Peerdby badge block, the `[peerdby_badge]` shortcode, or the end of the content by default. The Peerdby box places the block in one click, and the block editor shows the details as the published page will.
* Added: Structured data (JSON-LD) from Peerdby, and `X-PeerdBy-*` HTTP headers, on certified pages.
* Added: The page described by Yoast SEO, Rank Math or All in One SEO names its reviewer and its certification, without any existing value being changed.
* Added: Optional Markdown version of each linked page, at its address followed by `.md`.
* Added: The pieces follow the certificate: shown while it is certified or awaiting attachment, removed when it is suspended or revoked, attached to another address, or could not be read for 24 hours.
* Added: State of the certificate and last check of the page in the editor, and warnings in the WordPress administration when a check fails or a certificate is suspended or revoked.
* Added: Linked pages leave the cache of the main caching plugins when what they show changes.
* Added: Site settings for the content types, the default position and the Markdown version; suggested text for the privacy policy; French translation.
