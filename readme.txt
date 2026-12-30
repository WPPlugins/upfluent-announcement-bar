=== UpFluent Announcement Bar – Notification Bar, Countdown & Coupon Banner ===
Contributors: projectaaron
Donate link: https://upfluent.io/donate/
Tags: announcement bar, notification bar, countdown timer, coupon banner, free shipping bar
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 0.3.2
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Announcement bar and notification bar with countdown timer, coupon banner and button. Schedule it, choose who sees it. Free, nothing locked.

== Description ==

Visitors should see the sale, the event or the deadline before they do anything else. This plugin puts that message in an announcement bar (some call it a notification bar or a top bar) at the very top of your site. One message sits still. Add more and they scroll across the screen one after the other, like a ticker.

Make a list of announcements, give each one its dates and its audience, and the right one shows: the first in the list that is on, on schedule and meant for the visitor.

= A list of announcements, on schedule =

* Up to 20 announcements. Switch each on or off, put them in order, duplicate one for the next sale.
* Start and end dates, in your site's own timezone.

= Who sees it, and where =

* Logged in or logged out, first visit or been here before, phone or computer.
* Visitors who came from a campaign link (utm_campaign, utm_source and the like).
* FluentCRM contacts: only those with a tag or list, or everyone except them. Thank your VIPs, and stop offering a first-order discount to people who already bought.
* Kinds of pages (home, blog, other pages, and with a store shop, product, cart and checkout), only the addresses you list, or everywhere except some.

= What it says =

* Up to 10 messages, each with an optional link. One message sits still; two or more scroll across the bar like a ticker.
* A countdown timer: to a date and time, or a number of minutes for each visitor.
* A coupon code visitors copy with one click.
* A button with its own colours.
* Free shipping progress for WooCommerce and FluentCart: "You are $12.00 away from free shipping", following the visitor's cart.

= Made to stay out of the way =

* Your colours, three text sizes, capital letters on or off, a scroll speed slider from 1 to 10, an optional close button, and a live preview.
* Does not cover your menu: a theme header that is fixed to the top moves down below the bar.
* Works with page caching. No jQuery, and pages no announcement is meant for load no script or stylesheet file. With a first-visit or campaign rule, a few lines on every page note the visit in the visitor's browser.
* An announcement for some contacts only, or one that has not started, is not in the page source for others to find.
* Scrolling pauses under the pointer and for keyboard focus, and stays still for visitors who ask their device for less motion.

== Installation ==

1. Install this plugin from Plugins → Add New, or upload the zip.
2. Open Announcement Bar in the WordPress menu.
3. Add an announcement, type your message, pick your colours, and save.

== Frequently Asked Questions ==

= Do I need a store? =

No. The bar works on any WordPress site. With WooCommerce or FluentCart active you can also choose whether it shows on the shop, product, cart and checkout pages.

= Is there a paid version? =

No. Every feature is in this plugin.

= The bar does not show. Why? =

Check that the announcement is switched on, that today is between its dates, and that you match "Where it shows" and "Who sees it". Only one shows at a time: the first in the list that fits. Closed it yourself? It stays closed in your browser until you change what it says. The bar is printed where your theme opens the page body (the `wp_body_open` hook), which every current theme has.

= Does it work with page caching? =

Yes. The page is the same for every visitor, and the visitor's browser picks the announcement: dates, first visit, device and campaign link are checked there. What only some visitors may see is asked for after the page has loaded. For "logged in" rules your cache has to leave out logged-in visitors, which nearly every cache does. Clear the cache once after you change an announcement.

= How does it know a FluentCRM contact? =

FluentCRM recognises visitors who are logged in, and visitors who clicked a link in one of your emails in the last 90 days. Everyone else counts as having no tags or lists.

= Where does the free shipping amount come from? =

With WooCommerce, from the Free shipping method of the visitor's shipping zone (minimum order amount). With FluentCart, type the amount yourself. With our UpFluent Free Shipping Bar plugin active, your rules there are used. A typed amount goes first in every store. The bar only shows the progress: your checkout decides what shipping costs.

= Does the countdown start again when a visitor comes back? =

No. A visitor's own countdown starts the first time they see the bar and is kept in their browser.

= Where do I get support? =

At https://upfluent.io/support/.

= Does this plugin send data anywhere? =

The bar makes no outside requests and stores nothing about your visitors on your site. It keeps a few notes in the visitor's own browser: which bars they closed, when their countdown ends, that they have been here before, and for the visit the campaign words of the link they came in with. Those are never sent anywhere. The plugin's own settings screen makes none either: its offers card is a list built into the plugin.

== External services ==

This plugin makes no requests to any outside server and sends no data anywhere.

On its own settings screen (never elsewhere in the admin) it shows an "offers" card, a "Get updates" card and a "Support the developer" card to administrators. The offers are a fixed list that ships inside the plugin, one shown at random; nothing is downloaded to fill it. Offers are Fluent product recommendations (affiliate links, marked as such, linking straight to the product's site), other UpFluent plugins, and at times a deal or a sponsor, each labelled as such. A link is only followed if you click it. The "Get updates" card is a plain link to https://upfluent.io/updates/. The "Support the developer" card is a plain link to https://upfluent.io/donate/; the plugin takes no payment itself. Terms of use: https://upfluent.io/terms/. Privacy policy: https://upfluent.io/privacy-policy/.

== Screenshots ==

1. An announcement at the top of a site, with a countdown, a coupon code to copy and a button.
2. The list: the first announcement that is on, on schedule and meant for the visitor shows.
3. The editor, with a live preview.
4. When it shows, where it shows and who sees it.
5. Free shipping progress that follows the visitor's cart (WooCommerce here; FluentCart too).
6. On a phone: an offer, scrolling messages and free shipping progress.

== Changelog ==

= 0.3.2 =
* The plugin's full name is now "UpFluent Announcement Bar – Notification Bar, Countdown & Coupon Banner". Nothing else changes: same menu item, same settings.

= 0.3.1 =
* The plugin can now be translated into your language: it ships a translation template (.pot file in the languages folder).
* New "Support the developer" card at the bottom of the settings screen, with a link to upfluent.io/donate/.

= 0.3.0 =
* New: a list of announcements instead of one bar, each with its own start and end date. Your current bar becomes the first one.
* New: choose who sees an announcement: logged in or out, first visit or returning, phone or computer, campaign link, FluentCRM tags and lists.
* New: show it only on the pages you list, or everywhere except some.
* New: countdown to a date, or a number of minutes for each visitor.
* New: a button, and a coupon code visitors copy with one click.
* New: free shipping progress for WooCommerce and FluentCart.
* Changed: a bar a visitor closed makes room for the next announcement that fits.

= 0.2.0 =
* New: works on any WordPress site. A store is no longer needed.
* New: on WooCommerce sites you can choose whether the bar shows on the shop, product, cart and checkout pages, as on FluentCart sites.
* Changed: Announcement Bar has its own item in the WordPress menu, on every site. It is no longer inside FluentCart's menu.
* New: a Settings link on the Plugins screen.

= 0.1.4 =
* Fix: the close button on the settings screen's offer card no longer stretches down the card on hover.

= 0.1.3 =
* Scroll speed is now a slider from 1 (slowest) to 10 (fastest). Your saved speed keeps its pace.

= 0.1.2 =
* New: when the theme header is fixed to the top of the window, the bar stays at the top with it while the page scrolls.

= 0.1.1 =
* Fix: a theme header fixed to the top of the window no longer covers the bar. The header sits below the bar and moves back up as the bar scrolls away.

= 0.1.0 =
* First version: announcement bar with scrolling messages, colours, speed, links, close button and page-type rules.
