# OPDuplicate

**Copy any post, page or custom post type into a new draft.**

A click on Duplicate, in your lists, makes a copy and shows it under its original. The plugin says what is a copy of what, and tells you if something of the original is still there when the copy goes online. It works as soon as you activate it.

Requires WordPress 6.4 and PHP 7.4, or newer. Tested up to WordPress 7.2. Part of OpenPlugWP: open source WordPress plugins, written from scratch.

![The Posts list, with the Duplicate link under a title](.github/screenshot.png)

## What it does

- **Duplicate** under each title in the lists, in the Bulk actions menu, in the toolbar and in the options menu of the block editor (under Panels, from WordPress 7.2).
- A small window asks for title, address and status. Each person can turn it off.
- From a list, the copy appears under its original, with Undo. Undo takes away only copies nobody has touched.
- The lists say "Copy of About us", and can show the copies alone, or only those nobody has changed.
- Before a copy goes online you are told if its title or address still says "copy", or if its links lead to the original, with a button that corrects it.
- **New version**: a draft of a page that is online. When you publish it, at once or on a date, it takes the place of the page, at the same address. The page before goes in the Trash, whole, and can be put back.
- A page with all the pages below it. The links from one to the other lead to the copies.
- Many versions from a list: write a word of the page and what it becomes, one for each line. One draft for each, with the word already changed.
- Templates: mark any page as one, and everybody who writes can start a new page from it.
- The copy can be of another content type: a page from a post, or a post from a page.
- Menus can be copied too, from the page of the plugin.

## What it copies

- Title and content, always.
- Taxonomies, featured image, custom fields, page template, excerpt, parent, order and password. You can turn each of these off. A new version always takes everything.
- Custom fields are copied exactly as they are stored.
- The copy never gives more than the role allows: who can't publish gets a draft, and only the terms they may assign.

## What you can change

Under OpenPlugWP, Duplicate, Settings: whether the window asks first, what happens after a click in a list, the text added to the title, the status and author of the copy, what is copied, who can duplicate and which content types, and the custom fields to skip.

## Install

Clone the repository into the plugins folder of your site, then activate OPDuplicate from the Plugins page:

```
git clone https://github.com/openplugwp/openplug-duplicate.git wp-content/plugins/openplug-duplicate
```

Without git: **Code → Download ZIP**, unzip it, rename the folder to `openplug-duplicate` and copy it to `wp-content/plugins`.

## First steps

1. Open **Posts** or **Pages** and move over a title.
2. Click **Duplicate** and choose title, address and status. The copy appears under its original.
3. To change what is copied and who can do it, go to **OpenPlugWP → Duplicate → Settings**.

## Your data

- One option for the settings, and one with the new versions that could not go online, if there are any.
- On the copies, a few custom fields: which post they were made from, whether somebody has changed them, what you decided to leave as it is. They stay out of the file of Tools, Export.
- For each person, whether the window opens at every click. For a day, what they have just copied, for Undo.
- For its work it contacts no other server.
- Deleting the plugin removes all this. The copies you made stay: they are normal posts. When the plugin is turned off, new versions that were waiting for their date go back to draft.
- The copy from openplugwp.com asks our site for the list of the new versions, when WordPress looks for its own. The list is the same for everybody: the question does not say which site asks, nor which plugins it has. `add_filter( 'openplug_updates', '__return_false' );` turns it off.

## What it leaves out

- Comments and revisions.
- The publish date: the copy gets its own.
- What belongs to the original only: its translations, its address for search engines, its counters, and the styles and caches a page builder made for it.
- Unsaved changes: the copy is made from the last saved version.
- In many versions from a list, addresses, pictures, files, categories and tags stay as they are.
- A new version does not change address, date, author and parent of the page online.
- WooCommerce products and orders: it has its own Duplicate, which takes care of SKUs.

## For developers

- What the plugin can do is described for programs and AI too: `GET /wp-json/openplug/v1/actions` lists every action with what it needs, `POST /wp-json/openplug/v1/actions/openplug-duplicate/{action}` does it. With WP-CLI: `wp openplug actions --user=<login>`. From WordPress 6.9 they are also abilities. Always with the permissions of who is signed in.
- `openplug_duplicate_post_types` filters the post types that can be duplicated.
- `openplug_duplicate_excluded_meta` filters the custom fields that are not copied.
- `openplug_duplicate_excluded_taxonomies` filters the taxonomies that are not copied.
- `openplug_duplicate_data` filters the copy before it is saved.
- `openplug_duplicated` fires when a copy is complete.
- `openplug_duplicate_replaced` fires when a new version has taken the place of a page.

## Tests

They need Node 22, WP-CLI and a throwaway WordPress with only this plugin active, user and password `admin`. **Never run them on a real site**: they change content, and at the end they delete the plugin.

```
SITE_URL=http://localhost:8080 SITE_PATH=/path/to/wordpress WP=wp node tests/test.mjs
```

## Contributing

Issues and pull requests are welcome, in English. For a new feature, open an issue first: every plugin does one job, and stays small on purpose.

Some files are the same in every OpenPlugWP plugin and are not changed here: `includes/suite.php`, `includes/actions.php`, `includes/settings.php`, `includes/settings.css`, `includes/settings.js`, `includes/leave.php`, `includes/table.php`, `includes/progress.js` (where present) and `tests/lib.mjs`.

What changed in each version is in the changelog of [readme.txt](readme.txt).

## License

[GPL-2.0-or-later](LICENSE)
