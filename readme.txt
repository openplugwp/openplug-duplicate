=== OPDuplicate ===
Contributors: openplugwp
Tags: duplicate post, copy page, clone
Requires at least: 6.4
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.1.0
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Copy any post, page or custom post type into a new draft, and see what is left of the original before it goes online.

== Description ==

A click on Duplicate, in your lists, makes a copy and shows it under its original. Then the plugin goes on helping you after the copy is made:

* It tells you, before a copy goes online, if something of the original is still there: its title, its address, its links.
* It prepares the new version of a page that is online, and puts it in its place when you say, now or on a date, with a way back.
* It copies a page with all those below it, or makes many versions from a list.

It works as soon as you activate it.

= Where you find it =

* Under each title in the lists of posts, pages and custom post types.
* In the Bulk actions menu, to copy several items at once.
* In the toolbar, while you view or edit a page.
* In the options menu of the block editor (under Panels, from WordPress 7.2).

= What it does =

* A small window asks for title, address and status. Each person can turn it off.
* The copy appears under its original, with Undo.
* The lists say what is a copy of what, and can show only the copies nobody has changed.
* Before a copy goes online you are told if its title or address still says “copy”, or if its links lead to the original, with a button that corrects it.
* New version: a draft of a page that is online. When you publish it, at once or on a date, it takes the place of the page, at the same address. The page before goes in the Trash and can be put back.
* A page with all the pages below it. The links from one to the other lead to the copies.
* Many versions from a list, such as one for each city, with the word already changed.
* Templates that everybody who writes can start from.
* Copies of another content type, such as a page from a post.
* Copies of menus.

= What it copies =

* Title and content, always.
* Taxonomies, featured image, custom fields, page template, excerpt, parent, order and password. You can turn each of these off.
* Custom fields are copied exactly as they are stored.

= What it leaves out =

* Comments and revisions.
* The publish date: the copy gets its own.
* What belongs to the original only: its translations, its address for search engines, its counters, and the styles and caches a page builder made for it.

= For developers =

* `openplug_duplicate_post_types` filters the post types that can be duplicated.
* `openplug_duplicate_excluded_meta` filters the custom fields that are not copied.
* `openplug_duplicate_excluded_taxonomies` filters the taxonomies that are not copied.
* `openplug_duplicate_data` filters the copy before it is saved.
* `openplug_duplicated` fires when a copy is complete.
* `openplug_duplicate_replaced` fires when a new version has taken the place of a page.

== Frequently Asked Questions ==

= Who can duplicate? =

Anyone who can edit the original and create new items of the same type. An author cannot copy someone else's post. In the settings you can take Duplicate away from a role. The copy never gives more than the role allows: who can't publish gets a draft, and only the terms they may assign.

= Does it work with WooCommerce products? =

Products are skipped on purpose. WooCommerce already has its own Duplicate link, which takes care of SKUs.

= What if I do not like the new version of a page? =

What the page was like before is in the Trash, for as long as your site keeps things there (30 days, unless somebody changed it). “Put it back online” is under its title. The version you take away becomes a draft.

== Changelog ==

= 1.1.0 =
* From openplugwp.com: new versions show in Dashboard, Updates, and install with a click. Each one is signed, and one that is not ours is refused.

= 1.0.1 =
* Ready for the WordPress.org directory: the actions for AI tools are offered only where WordPress knows them.
* The description says better what happens after a copy is made.

= 1.0.0 =
* First public version.
