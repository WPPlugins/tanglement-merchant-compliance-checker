=== Tanglement Compliance Checker for Google Merchant Center ===
Contributors: tanglement
Tags: google merchant center, google shopping, misrepresentation, compliance, product feed
Requires at least: 6.7
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 0.2.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Find what gets WooCommerce stores suspended or disapproved in Google Merchant Center: policy pages, contact details, GTINs, images, prices and stock.

== Description ==

A Google Merchant Center suspension for "misrepresentation" arrives without a list of what to fix. **Tanglement Compliance Checker for Google Merchant Center** checks your WooCommerce store against Google's published Merchant Center requirements, from inside WordPress, and tells you what to fix and which Google policy each finding comes from.

Every check is free. There is no locked "pro check" and no scan limit.

It works alongside any feed plugin (Google for WooCommerce, CTX Feed, Product Feed PRO and others). It does not create a feed and does not connect to Google.

= Store checks =

* Site and checkout use HTTPS; a checkout page is published
* Refund and returns policy is published, is not WooCommerce's sample text, and states the return window, conditions, how to start a return and when the refund is paid
* Shipping policy, terms and privacy pages are published, and policy pages are linked from your menus or footer
* Store address is filled in, a contact page is published and shows an email address, phone number or contact form, and the site title is a real business name
* Shipping costs are configured
* The store is not in "Coming soon" mode and search engines may crawl it
* No two products share a GTIN
* Live product pages serve Product structured data with an Offer, and its price and availability match WooCommerce
* Prices are in the page's HTML, not added by JavaScript after the page loads (Google reports those as a price mismatch)

= Product checks =

* Has a price; any sale price is below the regular price; no sale price left after its end date; no implausible discounts
* Stock status matches the stock quantity
* Has an image, not a placeholder, of at least 100 × 100 pixels (250 × 250 for apparel), and at least 500 × 500 pixels, which Google requires for all products from 31 January 2027
* Titles are not promotional, all capitals or over 150 characters; descriptions exist and fit Google's 5,000-character limit
* GTINs have a valid length and check digit and are not in restricted or coupon ranges; products have a GTIN or MPN, and a brand (reads WooCommerce's own GTIN field and Brands, and common feed and barcode plugins)
* Variations can be told apart
* No wording that suggests prohibited products, and no unreliable claims or false urgency
* Affiliate (external) products are flagged, because Shopping allows only products bought in your store

Each finding links to the product, explains how to fix it, and links to the Google Merchant Center help page it comes from. Anything the scanner cannot verify is shown as "Needs review", never as a pass. The scan reads your data and changes nothing. You get a score out of 100 and a history of recent scores.

= Pro add-on (optional) =

A separate paid add-on adds tools, not checks:

* Scheduled rescans with email alerts about new and resolved issues.
* A policy-page generator that writes shipping, returns, refund and contact pages from your store settings, as drafts for you to review.
* An appeal pack for suspended accounts: a Merchant Center re-review checklist and an evidence export of what you fixed since your first scan.
* One-click fixes for safe problems such as stock status and expired sale prices.

Installing this plugin never requires the add-on.

= Privacy =

The scan runs on your server. The only network requests it makes are to your own home page and a few of your own product pages, to read their links, structured data and prices. Nothing is sent to the plugin author or any third party.

This plugin is not affiliated with or endorsed by Google LLC or Automattic. A clean scan reduces risk; it cannot guarantee Merchant Center approval.

== Installation ==

1. Install from **Plugins → Add New**, search for "Tanglement Compliance Checker for Google Merchant Center", click Install, then Activate. WooCommerce must be active.
2. Go to **WooCommerce → Merchant Center Scan** and click **Scan store now**.
3. Work through the errors first, then the warnings. Re-scan to confirm.

== Frequently Asked Questions ==

= Will this get my suspended account reinstated? =

No tool can promise that. Fix the findings, then request a review in Merchant Center. Google's misrepresentation policy says reviews look at your website, listings and third-party sources.

= Does it change my products? =

The free plugin never changes anything. The Pro add-on's fixes run only when you click them, and pages it writes are saved as drafts for you to edit and publish.

= Why are the structured data and price checks "Needs review"? =

They read your product pages the way Google does, as a logged-out visitor. While WooCommerce's "Coming soon" mode is on, those pages show a placeholder, so the checks cannot run. Turn "Coming soon" off and scan again.

= My theme or feed plugin stores GTINs in a custom field. =

Add your meta key with the `mccs_identifier_meta_keys` filter.

= How long does a scan take on a large store? =

Products are checked in batches of 50 and the scan page refreshes itself until it is done, so large catalogues do not time out. Keep the page open. Scheduled Pro rescans continue across background runs in the same way.

= I use Yoast SEO, Rank Math or another plugin that adds its own product markup. =

The structured-data checks pick the markup that describes the product being checked, accept a ProductGroup whose offers sit on its variants, and accept a price with or without tax.

= I use a currency switcher. =

If a product page is served in a different currency from your store currency, the price checks show "Needs review" instead of a false mismatch.

= My policy links are in a page-builder or block-theme footer. =

If the links are not in a menu or a saved template, the scanner reads your live home page for them.

== Screenshots ==

1. Scan summary with score and counts.
2. Findings grouped by category, with Google policy links and fix steps.

== Changelog ==

= 0.2.0 =
* Every check is now free (37 checks).
* New: prices added by JavaScript are detected.
* The 500 × 500 image check becomes an error from 31 January 2027.
* Live structured-data checks no longer report missing markup while "Coming soon" mode is on; they ask for a re-scan instead.
* New name and slug: Tanglement Compliance Checker for Google Merchant Center.
* Structured data: ProductGroup markup, offers without a type, several Product blocks on one page, prices with tax, and pages in another currency are handled.
* A contact form on the contact page counts as contact details, as Google allows.
* Policy links are also found on the live home page (page builders, block-theme footers).
* A short description is "Needs review", not a warning: Google sets no minimum.
* Indexing turned off on a staging site is "Needs review", and the Pro fix will not turn it on there.
* Faster duplicate-GTIN check and scans on large catalogues; the scan page refreshes itself instead of chaining redirects.

= 0.1.0 =
* First release.
