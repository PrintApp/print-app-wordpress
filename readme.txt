=== Plugin Name ===
Contributors: Print.App
Tags: customizer, photo album, print shop, web2print, gift print, diy print, product customizer, web-to-print, print software, print solution, HTML5 WYSIWYG, t-shirt designer, wysiwyg print editor, business card
Requires at least: 3.8
Tested up to: 7.1
Stable tag: 2.5.3
License: GPLv2 or later
License URI: http://www.gnu.org/licenses/gpl-2.0.html

Print.App is a Web2Print plugin solution that provides an easy to use interface for creating artwork for print orders like Business Card, TShirt, Banners. A beautiful web based print customization app for your online store. Integrates with WooCommerce.

== Description ==

PrintApp is a plugin that allows your customers to personalize their Print orders on your web store.
It provides customers an easy to use WYSIWYG (What you see is what you get) "Do It Yourself" interface for creating artworks for print.

You can use it for any print product that requires personalization like:

Stationeries - Business Cards, Envelopes, Folders, Funeral programs, Writing pads, Calendars etc
Photo Prints, Wedding albums, Birthday Photos, Book Cover Designs etc.
Promotional Items like Gift bags, Mugs, Pens, Face Masks etc.
Large Prints like Banners, Canvases, Bill Boards, Sign Boards etc.

You can create pre-made Design templates to help your customers get started quickly and can be customized with your own Fonts, Graphics and Design collections.

Please learn more about this service from our site: [Print.App](https://print.app)

== Installation ==

= Minimum Requirements =

* WordPress 3.8 or greater
* PHP version 5.2.4 or greater
* MySQL version 5.0 or greater
* WooCommerce 4.0.*

This plugin requires you to have WooCommerce installed.
You can download [WooCommerce here:](http://www.woothemes.com/woocommerce) or install via the plugins section of your WordPress installation.

= Automatic installation =

Automatic installation is the easiest option as WordPress handles the file transfers itself and you don't need to leave your web browser. To do an automatic install of PrintApp, log in to your WordPress dashboard, navigate to the Plugins menu and click **Add New**.

In the search field type "PrintApp" and click Search Plugins. Once you find our plugin, you can install it by simply clicking "Install Now".

= Manual installation =

The manual installation method involves downloading our plugin and uploading it to your webserver via your favourite FTP application. The WordPress codex contains [instructions on how to do this here](http://codex.wordpress.org/Managing_Plugins#Manual_Plugin_Installation).

= Configuration =

Here is our [Documentation](https://docs.print.app/platforms/wordpress/installation) on how to configure Print.App on your web store:
[https://docs.print.app/platforms/wordpress/installation](https://docs.print.app/platforms/wordpress/installation)


= Updating =

After updating, you may need to check your PrintApp tab again enter in your API and Secret keys.

== Frequently Asked Questions ==

= What languages are supported? =
All **Print.App plugins** automatically picks the language your store is set to from the product page.
It has the capability to display the editor using over 70 different languages.
[The full set of supported languages can be found in this link](/configuration/specifications/language)

= Does it work on Mobile devices? =
YES it does. It loads and performs same as desktop mode with UI windows minimized to give the canvas a fair share of the screen. When an action is activated, like add Picture, the picture panel pops up and auto hides once the action is finalized.

= What do I get when a client makes an order? =
When a client submits an order, you get a project detail with option to load and edit the project, a PDF file of the order and screenshot of what the client has designed as a proof.
        
In addition, you can opt to download a high resolution raster image of the client's design zipped as a collection of png files.

You can download PDF files up to the current version 2.0, with advanced print-specicfic specifications like element overprints, named spot colors, color conversions with ICC profiles and so much more.

= Can I upload my own fonts, designs and pictures? =
Absolutely yes. You can upload your own Fonts, Images Colors, and SVG shapes.

You can also create your own designs or import from our stores, designs that meets your specific product collection

= Where will our files be hosted? =
Print.App is a Software as Service platform with dedicated servers for compute and storage.

Your Picture and PDF files are stored on Amazon S3 storage servers.

You can also use out Runtime API service to connect to the server and download any of your files with the appropriate authentication.

Our platform has been battle-tested. And with redundancies and backups.

= Where can I get more information? =

Check out our [website for more details](https://print.app)


== Screenshots ==

1. Editor Application.
2. Admin fonts manager.
3. Admin settings manager.

== Changelog ==

= 2.5.3 =
Fixed: the check that a product needing a design can't be bought without one keeps working while Print.App can't be reached, using the last list of such products it sent
Fixed: the design goes onto the order line from the cart line itself, so a checkout or payment plugin that builds the order its own way can't drop it
Fixed: linking an order to its designs in Print.App is tried again if it fails (5 times, a few minutes apart); if it still fails, the order gets a note and the store an email. Before, a failed link left the design unlinked, and Print.App deleted it after 30 days
New: an order line that needs a design but has none gets an order note and the store an email, before production

= 2.5.2 =
Fixed: an order could arrive without the customer's design. A product that must be personalised before it is bought (Customization Required in Print.App) could still be added to the cart from a category or related-products listing, a cart plugin or the Store API, which skipped the product page. Now, for those products only: the listing button says Personalise and opens the product page, adding one to the cart without a design is refused wherever it comes from, and the cart and checkout ask the customer to personalise any line that has no design. Every other product works as before, and if Print.App can't be reached nothing is held
Changed: Order again brings each item's design with it

= 2.5.1 =
Fixed: personalise after checkout. Only the email sent when the order is paid says how many items still need personalising. The completed-order email and an invoice you send from the order screen now say "Personalise them on your order page, or check the ones you've already done", because the customer may already have finished

= 2.5.0 =
New: personalise after checkout. In the Print.App dashboard you can let customers buy a product first and personalise it afterwards, on your store's own order page. Such a product can be added to the cart without a design. Once the order is paid, Print.App records the items still to personalise, and the customer gets a "Personalise your items" button in their order emails, on the thank-you page and in My Account. The order gets a note with the customer's link

= 2.4.9 =
Changed: Lulu orders with many personalised items reach Lulu faster on hosts that stop background tasks after a few seconds (LiteSpeed hosting such as Hostinger). An interrupted step is picked up again after 2 minutes instead of 6, and a large order is no longer given up while each attempt still prepares more covers
New: a large Lulu order gets an order note when its covers start being prepared, so it's clear the order is on its way

= 2.4.8 =
Fixed "Save for later" sending the customer to /my-account/ whatever the store calls its My Account page, a 404 on a store whose page is named in another language (mon-compte on a French store). The customer now lands on the store's actual My Account page, where the saved design is listed

= 2.4.7 =
New: "Phone for deliveries without one" in the Lulu settings. Lulu needs a phone number for every delivery, and WooCommerce leaves the phone optional at checkout; this number, such as your shop's, is sent when a customer gives none
Changed: when Lulu refuses an order because it has no phone number, the order note now says so plainly and where to add one, instead of showing Lulu's raw error

= 2.4.6 =
Fixed Lulu orders with several personalised items not reaching Lulu: on many hosts the server stopped the background task part-way through preparing the cover PDFs, with no order note and no retry. Covers are now downloaded straight to a file instead of into memory, prepared a few at a time with progress saved on the order, and a task the server stops anyway is picked up again automatically, with a note in the order
Fixed a manual "Send Print.App designs to Lulu" doing nothing for up to 10 minutes after an interrupted attempt

= 2.4.5 =
New: the details the store chose to include with orders ("Include in order details" on a design object, e.g. the name on a business card) are added to the order line as their own fields, such as "Name: Jane Smith". They show in the order admin and order emails and come through the WooCommerce REST API and webhooks

= 2.4.4 =
New: a "Lulu" WooCommerce shipping method. Added to a shipping zone, it shows customers Lulu's shipping options for their address at checkout, with Lulu's prices (plus an optional markup) and estimated delivery dates, and the option they pick is the level Lulu ships the order with. Offered once a Lulu API key and secret are saved, for carts where every item is a Lulu product

= 2.4.3 =
Fixed variable products opening the parent product's first design whatever size or option the customer picked; the designs assigned to a variation in Print.App are now opened when that variation is selected. A variation with no designs of its own uses the product's

= 2.4.2 =
New: variations can each be their own Lulu product, such as a glossy and a matte cover, set under Variations. A variation left empty uses the product's
New: Lulu print job statuses are checked automatically every few hours until the job ships, with a note only when something changes and tracking links once shipped. An optional "Complete shipped orders" setting marks shipped orders Completed, and the customer's order complete email includes the tracking link
Changed: the product's Lulu tab appears as soon as a Lulu API key and secret are saved, so products can be set up before sending is switched on
Fixed the Lulu tab showing nothing when Lulu could not work out the cover size; it now shows Lulu's reason, or asks for the page count when it is missing
Fixed the Lulu product field showing an example ID that looked like a value already filled in; the example is now in the help text below it

= 2.4.1 =
Changed: optional fulfilment providers, such as Lulu, now sit in a collapsed "Fulfilment providers" section at the bottom of the settings page
New: an order whose Lulu print job was rejected or canceled can be sent again, with the order action "Send Print.App designs to Lulu again". The rejection note in the order says how
Fixed the customer's design preview not showing in the Cart and Checkout blocks (the default cart and checkout in current WooCommerce); it showed only in the classic cart
Tested with WordPress 7.1 and WooCommerce 11.2

= 2.4.0 =
New: Send to Lulu. Paid orders go to Lulu's Print API for printing and shipping: each order line with a Print.App design, on a product that has a Lulu product (POD package ID) and interior PDF set in its new Lulu tab, is sent with the customer's design as the cover and the order's shipping address. Runs in the background, with automatic retries for temporary failures, results in the order notes (including Lulu's reasons if it rejects a file), and order actions to send again or refresh the print job status. The Lulu tab also shows the cover size to design for. Off by default; switch it on and add your Lulu API key under Print.App settings, with a sandbox mode for testing

= 2.3.4 =
Fixed customizations not reaching the cart on themes that add to cart through admin-ajax.php (e.g. WoodMart with AJAX Add to cart on). The cart and order hooks now register on admin-ajax requests too

= 2.3.3 =
Fixed the Customize button disappearing on product pages built with page-builder Add To Cart modules (e.g. Divi Theme Builder). The button container is now output on every woocommerce_before_add_to_cart_button call, while the script enqueue stays one-shot

= 2.3.2 =
Fixed order emails shifting to the right: the customization previews and PDF link were output as bare <tr>/<td> tags outside any table, breaking the email wrapper. They are now wrapped in a standalone table
Fixed invalid width="180px; margin-right:10px;" attribute on preview images in emails and admin order screens
Plain-text order emails now receive plain-text preview and PDF links instead of HTML

= 2.3.1 =
Fixed customer data not being attached to projects on new orders due to an incorrect API endpoint URL

= 2.3.0 =
Fixed cross-customer mix-up where one customer's artwork could be added to another customer's cart
Customization data is now stored in the WooCommerce customer session instead of a transient keyed by a self-managed cookie token
Removed the self-managed token cookie and native PHP $_SESSION backup, which could leak across customers on sites with full-page caching

= 2.2.3 =
Minor update for resuming save for later

= 2.2.2 =
Updated the release version

= 2.2.1 =
Updated the release version

= 2.2.0 =
Implemented Save for Later
Limited preview images in emails to the first 3 pages
Minor bug fixes related to session management

= 2.1.6 =
Minor fix for displaying links in emails

= 2.1.5 =
Minor fix for warning when starting a session

= 2.1.4 =
Captures User Data reporting to Projects when a new order is placed, even if the customer is logged in, because the order ID will need to be published

= 2.1.3 =
Added Sessions as a backup for storing customization
Implemented User Data reporting to Projects when a new order is placed

= 2.1.2 =
Blocked setting Cookies if header is already sent
Minor bug fixes

= 2.1.1 =
Initialized the cookie before any header is set on the app

= 2.1.0 =
Switched from using Sessions to using Wordpress Transients for saving customization details.
Sessions are prone to conflicts with other plugins and systems.

= 2.0.3 =
Minor update to release.yml to copy functions folder

= 2.0.2 =
Minor update to release.yml to copy functions folder

= 2.0.1 =
Minor update to release.yml to copy functions folder

= 2.0.0 =
Major re-write of the plugin.
Utilizing Sessions for customization storage as against Database which requires too frequent maintenance
Standardized the actions and filters into separate Folders

= 1.3.6 =
WooCommerce High Performance Order Storage compatibility
= 1.3.5 =
Updated plugin to automatically load the language file with design info
= 1.2.1 =
Minor tag update
= 1.2.0 =
Updated plugin with current documentation and installation instructions
= 1.1.0 =
Migrated design-selection to Print.App admin
= 1.0.2 =
Plugin name update
= 1.0.1 =
Domain update
= 1.0.0 =
First release.