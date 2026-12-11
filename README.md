# Schan

Schan is a self-hosted, multi-board imageboard written in PHP with a MySQL / MariaDB database. Threads and
index pages are generated as static HTML, so reading is fast, while posting, moderation and the staff panel
run through PHP.

This README covers what it does, how to install it, how to configure it, and how to run it day to day.

- [Features](#features)
- [Requirements](#requirements)
- [Installation](#installation)
- [After installing](#after-installing)
- [Using the staff area](#using-the-staff-area)
- [Configuration (`inc/config.php` and `inc/instance_config.php`)](#configuration-incconfigphp-and-incinstance_configphp)
- [Anti-flood](#anti-flood)
- [VPN and Tor labels](#vpn-and-tor-labels)
- [Thumbnails and per-board images](#thumbnails-and-per-board-images)
- [Extensions](#extensions)
- [File layout](#file-layout)
- [Backups and moving the site](#backups-and-moving-the-site)
- [Troubleshooting](#troubleshooting)
- [License](#license)

---

## Features

**Boards and posting**
- Any number of boards, each with its own folder, title, description, logo and settings.
- Threads and replies with name, email, subject, message, tripcodes and optional capcodes for staff.
- Index pages, thread pages, a catalog (`catalog.html`) and JSON output (`threads.json`, `catalog.json`, per-thread `.json`).
- Sticky and locked threads, board locking, thread limits per board, bump limits, `sage`, `noko`.
- Reply backlinks, click-to-quote, hover previews and automatic thread refresh.
- Message truncation on index pages, word-break for very long words, greentext / orangetext / bluetext.
- BBCode: `[b]`, `[u]`, `[s]`, `[spoiler]`, `[quote]`, `[scroll]`, `[koa]`, `[color=]`, `[size=]`. `[koa]...[/koa]` shows the text in `css/fonts/saitamaar.ttf`; the kaomoji picker uses it too and inserts what you click already wrapped in `[koa]`.
- Optional text spoilers and image spoilers (a "Spoiler" checkbox that blurs the thumbnail).
- Multiple stylesheets (`yotsuba`, `yotsuba_b`, `photon` by default), chosen by the visitor in Options.
- Translations through `SCHAN_LOCALE`.

**Files and media**
- Uploads: JPEG, PNG, GIF, WebP, SVG, SWF (with Ruffle support), AAC, FLAC, OGG, Opus, MP3, WAV, MP4 and WebM.
- Click-to-expand images, built-in video playback, a play-button overlay on video thumbnails.
- Thumbnails through GD, ffmpeg or ImageMagick.
- Upload by URL, oEmbed embeds (YouTube, Vimeo, SoundCloud) and optional metadata stripping (needs ExifTool).
- Placeholder icons for file types that cannot be thumbnailed.

**Moderation**
- A staff area at `mod.php`, plus a moderated view of every board at `mod.php/<board>/` with moderation links on every post.
- Roles: super administrator, administrator, moderator, janitor and a posting-only role, with per-board accounts.
- Bans (by IP, with reasons, expiry and an optional public ban message), a report queue, keyword filters, and a moderation log.
- Delete posts and files, sticky, lock, move threads between boards, edit posts, rebuild boards.
- Approval queue: hold media and / or links until staff approve them, with trusted IPs that skip the queue.
- Auto-hide posts that collect enough reports.
- Anti-flood system, post delay, and optional CAPTCHAs (simple, hCaptcha or reCAPTCHA).

**Optional extensions** (switch on and off at runtime): polls, custom emoji and a BBCode toolbar, image and link approval,
trusted IPs, search, a global message, a custom home page, poster country flags, statistics, and country blocking.
See [Extensions](#extensions).

**Site tools**
- Static pages you write in the panel, a configurable board bar, an overboard (latest threads from every board).

---

## Requirements

- A web server (Apache or nginx) with **PHP 7.3 or newer**.
- **MySQL or MariaDB**, and a database user that can create tables.
- PHP extensions: `mysqli`, `gd`, `json`, `session`, `fileinfo`.
- Recommended PHP extensions: `mbstring` (non-English text), `ctype` (search), `curl` (embeds and upload by URL).
- Optional: `ffmpeg` / `ffprobe` (video thumbnails), ImageMagick, ExifTool, and the GeoLite2 Country database
  (`GeoLite2-Country.mmdb`) for country flags and country blocking.
- PHP `file_uploads` on, and `upload_max_filesize` / `post_max_size` large enough for your files (match `SCHAN_MAXKB`).

The installer checks all of this for you.

---

## Installation

### 1. Upload the files

Copy the whole Schan folder to your web root (or a subfolder such as `/var/www/html/board`).

### 2. Create the database

Either create an empty database and user yourself, for example:

```sql
CREATE DATABASE schan CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'schan'@'localhost' IDENTIFIED BY 'a-strong-password';
GRANT ALL PRIVILEGES ON schan.* TO 'schan'@'localhost';
FLUSH PRIVILEGES;
```

or tick **Create database if it does not exist** in the installer (the user then needs permission to create databases).

### 3. Set permissions

The web server user (usually `www-data`) must be able to write to the install folder, the `inc/` folder (the installer
creates `inc/instance_config.php` there), and the folders it creates for boards and uploads:

```bash
cd /var/www/html/board          # your install folder
sudo chown -R www-data:www-data .
sudo find . -type d -exec chmod 775 {} +
sudo find . -type f -exec chmod 664 {} +
```

If you would rather keep your own account as the owner, use `chown -R youruser:www-data .` and keep group write
(`775` / `664`) instead.

### 4. Run the installer

Open `https://your-site/install.php` in a browser.

- **Step 1** checks PHP, extensions, files and folder permissions. Fix anything marked **Fix**, then continue.
  Warnings are optional.
- **Step 2** asks for the database host, port, name, user and password, the administrator password, the default
  board name (for example `b`), the timezone, and the URL path of the folder (leave empty when installed at the web root).

The installer tests the database connection, writes `inc/instance_config.php`, generates a random tripcode seed and locks itself.

### 5. Finish

- **Delete `install.php`** from the server.
- Log in at `https://your-site/mod.php` with username `admin` and the password you chose.
- Create your first board (see below). Database tables are created automatically the first time the site loads.
- After you have created your staff accounts, blank `SCHAN_ADMINPASS` in `inc/instance_config.php`, because it is stored in plain text.

To run the installer again, delete `.installed.php` and blank `SCHAN_DBNAME` in `inc/instance_config.php`.

### Manual install (without the installer)

Fill in the database values in `inc/instance_config.php` yourself (copy the lines from `inc/config.php` and change them) (`SCHAN_DBHOST`, `SCHAN_DBPORT`, `SCHAN_DBUSERNAME`,
`SCHAN_DBPASSWORD`, `SCHAN_DBNAME`), set `SCHAN_TRIPSEED` to a random string, set `SCHAN_ADMINPASS`, and load the site.
**Never change `SCHAN_TRIPSEED` after launch**, or every existing tripcode changes.

---

## After installing

### Protect private files

Schan stores its data (extensions, pages, board features, flags, home page, post edits, ban appeals, IP map,
anti-flood state, news cache and so on) in the database. Old dot-files and `.php` data files from earlier versions are
imported once and renamed to `<name>.imported`; you can delete the `.imported` files afterwards. `inc/instance_config.php` (database
credentials) is the only file that must stay on disk, so block direct access to it.

The shipped `.htaccess` already returns 404 for `inc/instance_config.php`, its backup, and the old data files. If you do
not use Apache (or `AllowOverride` is off), block it yourself. For Apache:

```apache
<FilesMatch "^\.|^instance_config(\.backup)?\.php$">
    Require all denied
</FilesMatch>
```

For nginx:

```nginx
location ~ /\. { deny all; }
location ~ ^/inc/ { deny all; }
```

Also keep `inc/instance_config.php` out of version control, because it holds your database password.

### HTTPS

Serve the board over HTTPS. Staff logins use a session cookie, so plain HTTP exposes it.

### Behind Cloudflare

If the site is served through Cloudflare, set `SCHAN_CLOUDFLARE` to `true` so real visitor IP addresses are used.
Without it, bans, delays and anti-flood would apply to Cloudflare's addresses.

---

## Using the staff area

Everything lives at **`mod.php`**.

| Address | What it is |
|---|---|
| `mod.php` | Log in, the dashboard, and every panel page (bans, reports, boards, and so on). |
| `mod.php/<board>/` | The board as visitors see it, with moderation links on every post and the staff post form. |
| `mod.php/<board>/2.html` | Page 2 of that board. |
| `mod.php/<board>/res/5.html` | Thread 5. |

Every panel page is just its own address, with no board and no query string: `mod.php/dashboard.html`, `mod.php/bans.html`,
`mod.php/reports.html`, `mod.php/home.html`. Pages that need a value put it in the address
(`mod.php/bans/1.2.3.4.html`, `mod.php/boards/3.html`); only things like a CSRF token stay in a query string.

The board the panel works on is not in the address either. It is remembered in a cookie (`schan_modboard`) when you open a
board with `mod.php/<board>/`, and every panel page uses it. To switch board from anywhere, open `mod.php/<board>/` or a link
like `mod.php/<board>/reports.html`, which switches and then drops the board from the address. Old `imgboard.php?manage...`
and `mod.php?board=b&bans` addresses redirect to the new form. The page names (`dashboard`, `bans`, `reports`,
`config`, `boards`, `pages`, `home` ...) are reserved, so a board with one of those names cannot be opened as `mod.php/<board>/`.
Board links in the staff area (the board bar and other
board links) open the moderated view of that board.

### The dashboard

| Section | Use |
|---|---|
| **Boards** | Create, edit, lock and delete boards. Each row links to the moderated view, the board's pages, bans and reports. |
| **Report queue** | Reports from visitors. Review a post, then delete it, ban the poster, or clear the report. |
| **Pending approval** | Media and links waiting for approval (needs the *Image and link approval* extension). |
| **Ban list** | Active bans. Add, edit and lift bans. Bans can have a reason, an expiry and an optional public message. |
| **Keywords** | Words and phrases that trigger an action when found in a post. |
| **Countries** | Blocked countries (needs the *Country blocking* extension). |
| **Manage users** | Staff accounts, roles and which board each account is bound to. |
| **Moderation log** | A record of staff actions. |
| **Static pages** | Create and edit your own pages (rules, FAQ, and so on). |
| **Home page** | Build the site home page from blocks and style it with color pickers, sliders and toggles (needs the *Home page* extension). See [Customizing the home page](#customizing-the-home-page). |
| **Rebuild** | Regenerate all pages. Use this after changing settings or images. |
| **Extensions** | Install and uninstall optional features. |
| **Configuration** | Site-level options. |

### Roles

| Role | Access |
|---|---|
| Super administrator | Everything, on every board. |
| Administrator | Full panel access (limited to their board if the account is bound to one). |
| Moderator | Moderation tools for their board(s). |
| Janitor | The manage panel only. On public pages they are treated as an ordinary visitor. |
| Posting-only | Can use the staff post form but has no moderation tools. |
| Disabled | The account exists but cannot log in. |

Accounts can be bound to a single board or to all boards.

### Everyday moderation

- **Delete a post:** use the delete link on the post in the moderated view, or tick it and use the delete form.
- **Ban the poster:** use the **B** button on the post, then set the length and reason.
- **Sticky / lock a thread:** use the sticky and lock buttons on the thread's first post.
- **Move a thread:** use the move link on the thread, and pick the destination board.
- **Staff posts:** the post form in the moderated view (`mod.php/<board>/`) is the normal posting form, and posts even on locked boards. A staff post has no capcode unless you pick one from the Capcode dropdown next to the Name box.
- **Capcodes:** super administrators define capcodes under Capcodes in the panel (`mod.php/capcodes.html`): a name, a colour (any hex value such as `#ff8800`, or a colour name) and the roles that may use it. The dropdown only lists the capcodes the poster's role is allowed to use. Until you save the list, it starts with Admin (administrators and the posting-only role) and Mod (moderators).
- **Approve held media or links:** open **Pending approval** and approve or delete each item.

### Creating a board

1. Open **Boards** and click **Create new board**.
2. Enter a slug (lowercase letters, numbers, `_`, `-`), a title and a description.
3. Open the board at `/<slug>/` (or `mod.php/<slug>/`).

Slugs that clash with Schan's own files and folders (`css`, `js`, `inc`, `res`, `src`, `thumb`, `static`, `mod`,
`search`, `stats`, `flags`, `catalog`, `index`, and similar) are reserved and rejected. The full list is
`$schan_reserved_slugs` in `inc/config.php`.

### Hiding a board

Open **Boards**, click **Edit** on a board and use the **Visibility** box (super-administrator only):

1. Tick **Hide this board**.
2. Tick the roles that may open it. Super-administrators can always open every board.
3. Click **Save visibility**.

A hidden board is closed to the public: visitors get "Board not found" for its pages, threads, posting, search and
previews, and it is left out of the overboard, home page, stats, news box, search list and the board bar. The listed
roles open it at `mod.php/<slug>/` after logging in; other staff get "Access denied" and no longer see it in the
dashboard, moderation log, reports or approval queue. The default board cannot be hidden.

Hiding writes a `.htaccess` into the board's folder that refuses `.html`, `.json` and `.xml` files, so the static pages
cannot be read directly (Apache; on nginx add the same rule to the server configuration). Uploaded files in `src/` and
`thumb/` stay reachable by their exact address, because the moderated view shows them. Untick **Hide this board** to make
the board public again; the `.htaccess` is removed and the public pages are rebuilt.

---

## Configuration (`inc/config.php` and `inc/instance_config.php`)

Every setting the board has is listed in `inc/config.php` with its default value. Do not edit that file.
Your own values go in `inc/instance_config.php`, which is loaded first and wins over `inc/config.php`. To change a
setting, copy its line from `inc/config.php` into `inc/instance_config.php` (without the `if (!defined(...))` part) and
change the value, for example `define('SCHAN_DELAY', 10);`. The installer and the settings page in the management
panel write `inc/instance_config.php` for you, so you can also change settings there. Many changes need **Rebuild** in
the panel before they show up on existing pages.
Lines at the bottom of `inc/config.php` that are commented out (`SCHAN_ROOTURL`) are not set
by default; set them in `inc/instance_config.php` to turn them on.

### Site and posting

| Setting | Meaning |
|---|---|
| `SCHAN_ROOTURL` | URL path of the install (empty at the web root, `/board` in a subfolder). |
| `SCHAN_TIMEZONE`, `SCHAN_DATEFMT` | Timezone and date format. |
| `SCHAN_LOCALE` | Language (see the translation files). Empty for English. |
| `SCHAN_DEFAULTBOARD` | Board served when none is given. |
| `SCHAN_BOARDDESC`, `SCHAN_BOARDTITLE`, `SCHAN_LOGO` | Fallbacks for boards without their own. |
| `SCHAN_ALWAYSNOKO` | Redirect to the thread after posting. |
| `SCHAN_CAPTCHA`, `SCHAN_REPLYCAPTCHA`, `SCHAN_REPORTCAPTCHA`, `SCHAN_MANAGECAPTCHA` | CAPTCHA for new threads, replies, reports and staff login: `simple`, `hcaptcha`, `recaptcha`, or empty to disable. |
| `SCHAN_REPORT` | Let visitors report posts. |
| `SCHAN_AUTOHIDE` | Number of reports that hides a post until approved (`0` to disable). |
| `SCHAN_REQMOD` | Hold posts for approval: `files`, `all`, or empty. |
| `SCHAN_REQMODMEDIA` | Held media shows `pending.png` until approved. |
| `SCHAN_REQMODLINKS` | Held links show "(link pending approval)". |
| `SCHAN_BANMESSAGE` | Allow a public message on banned posts. |
| `SCHAN_SPOILERTEXT`, `SCHAN_SPOILERIMAGE` | Allow text spoilers and thumbnail spoilers. |
| `SCHAN_AUTOREFRESH` | Seconds between automatic thread refreshes (`0` to disable). |
| `SCHAN_DISALLOWTHREADS`, `SCHAN_DISALLOWREPLIES` | Show this message instead of allowing new threads or replies. |
| `SCHAN_CLOUDFLARE` | Enable only when served through Cloudflare. |

### Appearance

| Setting | Meaning |
|---|---|
| `SCHAN_THREADSPERPAGE`, `SCHAN_PREVIEWREPLIES` | Threads per index page, and replies previewed per thread. |
| `SCHAN_TRUNCATE`, `SCHAN_WORDBREAK` | Truncate long messages on index pages, and break very long words. |
| `SCHAN_EXPANDWIDTH` | Expanded media width as a percentage of the screen. |
| `SCHAN_BACKLINKS`, `SCHAN_CATALOG`, `SCHAN_JSON` | Backlinks, the catalog page, and JSON output. |
| `SCHAN_DEFAULTSTYLE` and `$schan_stylesheets` | Default stylesheet, and the list of stylesheets in `css/`. |
| `$schan_anonymous`, `$schan_capcodes` | Default poster names. `$schan_capcodes` is no longer used, capcodes are managed in the panel. |
| `$schan_hidefieldsop`, `$schan_hidefields` | Hide post form fields for new threads and for replies. |
| `$schan_boardbar_links` | Extra links in the board bar. The panel also manages this. |

Page options (listed in `inc/config.php`): `SCHAN_SITENAME`, `SCHAN_FOOTER`, `SCHAN_FAVICON`, `SCHAN_HEADEXTRA`,
`SCHAN_CUSTOMCSS`, `SCHAN_NOCACHE`, `SCHAN_GREENTEXT`, `SCHAN_ORANGETEXT`, `SCHAN_BLUETEXT`, `SCHAN_OPTIONSLINK`,
`SCHAN_SEARCHBAR`, `SCHAN_USERDELETE`, `SCHAN_BOARDBARSTYLE`, `SCHAN_HOVERDEFAULT`, `SCHAN_RUFFLE`, `SCHAN_RUFFLEURL`.

`SCHAN_BOARDBARSTYLE` is `'plain'` (just the links, the default) or `'bar'` (vichan style: one full-width `div.boardlist` bar behind the links, each `[ group ]` in a `span.sub`, the right-side group floated right, so vichan's `div.boardlist` css and the theme colours apply to it). It is also a dropdown in the management panel's settings.

### Post control

| Setting | Meaning |
|---|---|
| `SCHAN_DELAY` | Seconds between posts from the same IP (`0` to disable). |
| `SCHAN_MAXTHREADS` | Oldest threads are removed past this many (`0` for no limit). |
| `SCHAN_MAXREPLIES` | Replies before a thread stops bumping (`0` for no limit). |
| `SCHAN_MAXNAME`, `SCHAN_MAXEMAIL`, `SCHAN_MAXSUBJECT`, `SCHAN_MAXMESSAGE` | Maximum field lengths (`0` for no limit). |

### Files

| Setting | Meaning |
|---|---|
| `$schan_uploads` | Allowed file types: `'mime/type' => array('extension', 'optional placeholder image')`. Empty array disables uploads. |
| `$schan_embeds` | oEmbed providers. Empty array disables embeds. |
| `SCHAN_MAXKB`, `SCHAN_MAXKBDESC` | Maximum upload size in KB, and its label. |
| `SCHAN_THUMBNAIL` | Thumbnail method: `gd`, `ffmpeg` or `imagemagick`. |
| `SCHAN_UPLOADVIAURL`, `SCHAN_STRIPMETADATA`, `SCHAN_NOFILEOK` | Upload by URL, strip metadata (ExifTool), and allow threads without a file. |
| `SCHAN_MAXWOP`, `SCHAN_MAXHOP`, `SCHAN_MAXW`, `SCHAN_MAXH` | Thumbnail size for new threads and for replies. |

### Staff and database

`SCHAN_MANAGEKEY`, `SCHAN_ADMINPASS`, `SCHAN_MODPASS`, `SCHAN_GEOIPDB`, `SCHAN_TRIPSEED` and the `SCHAN_DB*` settings.
Leave `SCHAN_DBMIGRATE` off unless you are migrating.

---

## Anti-flood

Anti-flood limits how much a single visitor (and, optionally, everyone together) can post in a time window. It works
alongside `SCHAN_DELAY`. Staff are only skipped when they post from the moderated view (`mod.php/<board>/`). Being logged in is not enough: a logged-in moderator posting from the public board is limited like any visitor.

```php
define('SCHAN_ANTIFLOOD', true);     // Enable the anti-flood system  [false to disable]
define('SCHAN_FLOODWINDOW', 300);    // Time window (in seconds) that the limits below are counted over
define('SCHAN_FLOODPOSTS', 5);       // Maximum posts from one IP address within the window  [0 to disable]
define('SCHAN_FLOODTHREADS', 3);     // Maximum new threads from one IP address within the window  [0 to disable]
define('SCHAN_FLOODDUPES', true);    // Refuse the same message posted twice by one IP address within the window
define('SCHAN_FLOODGLOBAL', 0);      // Maximum posts from all visitors together within the window  [0 to disable]
define('SCHAN_FLOODCOOLDOWN', 600);  // Seconds an IP address is blocked from posting after hitting a limit  [0 for no block]
```

When a per-IP limit is hit, that IP is blocked from posting for `SCHAN_FLOODCOOLDOWN` seconds. State is kept in the
database (settings table, name `flood`) and contains only hashed IPs and timestamps. If the database lock cannot be
taken, anti-flood skips itself rather than stop people posting.

---

## VPN and Tor labels

When someone posts from a Tor exit node or a known VPN, the post shows **[VPN]** next to the name. Tor and VPN look the
same on the page. Staff posts are never marked.

How it works: at the moment of posting the poster's IP is checked against

1. the Tor exit node list (`SCHAN_VPN_TOR_URL`),
2. a list of known VPN ranges (`SCHAN_VPN_LIST_URL`, IPv4 and IPv6 CIDR, one per line),
3. optionally a list of datacenter / hosting ranges (`SCHAN_VPN_DATACENTER_URL`, empty by default, catches more VPNs
   but also some legitimate hosting),
4. optionally the proxycheck.io API (`SCHAN_VPN_APIKEY`, results are cached per IP for a week).

Only a small marker is stored with the post and drawn as the label when the page is built, so posts made before this
was switched on are not marked, and turning `SCHAN_VPN_LABEL` off hides every label without losing the markers.

The lists are downloaded by the server itself (needs PHP `curl` and outbound HTTPS), kept in the database and refreshed
every `SCHAN_VPN_REFRESH` seconds (default one day). The download runs after the poster already got their answer
(on PHP-FPM; elsewhere the poster waits a few seconds once a day). The very first post after installing downloads the lists right then (short timeouts), so it is checked too. The last
download error per list is kept in the `vpn_meta` setting (`tor_err`, `vpn_err`) to see why a list is missing. If a download fails the old list stays and it is retried an hour later.
Detection never blocks a post: any failure just means "not detected".

No list is complete, so this will miss some VPNs and can occasionally mark a clean address. Settings (put your values in
`inc/instance_config.php`): `SCHAN_VPNCHECK`, `SCHAN_VPN_LABEL`, `SCHAN_VPN_TOR_URL`, `SCHAN_VPN_LIST_URL`,
`SCHAN_VPN_DATACENTER_URL`, `SCHAN_VPN_APIKEY`, `SCHAN_VPN_REFRESH`.

### All posts by an IP

In the staff view (`mod.php/<board>/`) administrators see each poster's IP next to the post. Clicking it opens
`mod.php/<board>/ip/<ip>.html`: every post by that IP on every board, drawn like ordinary posts on an ordinary page, with
the usual moderation links on each one. It shows the newest `SCHAN_IPVIEW_MAX` posts (default 500), oldest first. Older
posts that only have a hash of the IP can be listed the same way, the address then contains `h-` and the hash in hex.
The old link to the bans page for that IP is gone from posts; use the [B] and [D+B] buttons, or the Bans page.

---

## Thumbnails and per-board images

### Where files go

- Uploaded files: `<board>/src/`
- Thumbnails: `<board>/thumb/` (each board has its own folder)
- Thread and index pages: `<board>/` and `<board>/res/`

Thumbnails made by an earlier version into a shared `static/thumb/` folder are still found and shown.
The web server user must be able to write to each board's `src/` and `thumb/` folders.

### Per-board images

A board can override any of these images by placing its own copy in the board's folder (`<board>/`). Each is checked
separately, so a board can override some and not others. Anything missing or unreadable falls back to the site-wide image.

| File in the board folder | Replaces |
|---|---|
| `pending.png` | The image shown instead of media that is waiting for approval. |
| `spoiler.png` | The image shown instead of a spoilered thumbnail. |
| `video_overlay.png` | The play button drawn on video thumbnails (new uploads only). |
| The placeholder's file name, for example `swf_thumbnail.png` | The icon used for file types that cannot be thumbnailed (new uploads only). |

Pending and spoiler images are chosen when pages are built, so run **Rebuild** after adding or changing them. The video
overlay and placeholder icons are part of the thumbnail file made at upload time, so existing thumbnails keep their old look.

---

## Extensions

Open **Extensions** in the panel to install or uninstall each one. Uninstalling permanently deletes that extension's
stored data, and the panel shows exactly what will be removed before you confirm.

| Extension | Default | What it does |
|---|---|---|
| Polls | On | Let posters attach a poll (2 to 8 options, one vote per IP) to a post. |
| Custom emoji and BBCode toolbar | On | Custom `:emoji:` images, emoji and kaomoji pickers, and a BBCode toolbar in the post form. |
| Image and link approval | On | Hold media and / or links in new posts until staff approve them. Adds the **Pending approval** queue. |
| Trusted IPs | On | Whitelist a poster on a board so their posts skip approval. |
| Search | On | Board search page and search boxes (MySQL / mysqli only). Stores no data. |
| Global message | On | One line of text shown on every board between the post form and the threads. |
| Home page | Off | Generate a custom `index.html` home page from blocks: logo, boards, recent posts, stats, custom HTML. |
| Poster country flags | Off | A country flag next to each name, from the GeoIP database or the Cloudflare header. Also custom flags. |
| Board statistics | Off | `stats.html` (posts per hour, day, week and month for every board) and a Watching / Replies / Attachments line under threads. |
| Country blocking | Off | Refuse posts from selected countries. Needs the GeoIP database (or Cloudflare) and the flags extension. |
| Overboard | On | Latest bumped threads from every board on one page (`/o/` by default), with board tags and its own catalog. |

For flags and country blocking, download the free GeoLite2 Country database from MaxMind and put it at
`inc/GeoLite2-Country.mmdb`, or set `SCHAN_GEOIPDB` to its full path.

---

## File layout

```
install.php            installer (delete after use)
imgboard.php           posting, moderation and board logic
mod.php                the staff area and moderated board views
license.md             license
css/                   stylesheets
inc/                   application code
  defines.php          constants
  functions.php        shared helpers (loads template, lock, bans, filters and mod/auth)
  template.php         page template reader
  lock.php             database lock
  bans.php             ban check
  filters.php          keyword, flood, message size and auto-hide checks
  html.php             page building
  display.php          page parts: banner, header, board bar, post, post form, options, hover, live update, catalog
  image.php            thumbnails, image spoilers, several files per post
  api.php              threads.json / catalog.json output
  pages.php            static pages
  cache.php            database-backed storage
  antiflood.php        anti-flood system
  extensions.php       extension registry and loader
  config.php           every setting with its default (do not edit)
  instance_config.php  this install's settings, they override config.php
  mod/                 the staff side
    auth.php           login, roles, CSRF guard, moderation log
    pages.php          the manage panel (dashboard, bans, reports ...)
    boards.php         board settings pages
    config-editor.php  configuration editor
    capcodes.php       capcodes and which roles can use them
  database/            database drivers
  lib/                 third-party code (gettext, recaptcha)
  modules.php          the list that loads the parts above (add a new part there)
templates/             the html of the public pages, one file per page part (post_form.html, board.html, post.html ...)
templates/mod/         the html of the staff panel
js/                    schan.js: post behaviour, nav buttons, live update
static/emojis/         custom emoji images
extensions/            all extensions, one folder each (main.php + extension.php): polls, emoji, pending,
                         trust, search, globalmessage, home, flags, stats, countries, overboard, sitemap, example
                         (see docs/EXTENSIONS.md)
docs/                  developer documentation
locale/<lang>/schan.po translations
<board>/               one folder per board
  src/                 uploaded files
  thumb/               thumbnails
  res/                 thread pages
```

---

## Code layout

`inc/modules.php` only loads the parts. The page parts are in `inc/display.php`, `inc/image.php`, `inc/api.php` and
`inc/pages.php`, the staff side is in `inc/mod/`, and each optional feature has its own file in `inc/` (or `inc/mod/`).
An extension is a `schanExtension_<name>()` function in its own file, called only when the extension is switched on. To add a part, create the file and add it to the list in `inc/modules.php`. To change what a
public page looks like, edit the html in `templates/` (one block per `<!-- @@ name -->` marker).

The thread index buttons are drawn by `js/schan.js` (`buildNav`): Bottom and Expand all images above the threads, Top
below them, and on a thread Return, Catalog, Top and Update below. Catalog is not repeated because the board bar and the
page links already have it.

---

## Writing your own extension

Copy `extensions/example/` to `extensions/<name>/`, edit the manifest in `extension.php`, put your code in `main.php`,
and install it from **Manage > Extensions**. No core file needs editing. Full guide: [docs/EXTENSIONS.md](docs/EXTENSIONS.md).

---

## Backups and moving the site

Back up two things:

1. **The database** (`mysqldump -u user -p database > backup.sql`).
2. **The install folder**, especially each `<board>/src/` and `<board>/thumb/`, `inc/instance_config.php` and `static/`.

To move to a new server: copy both, restore the database, update the `SCHAN_DB*` values and `SCHAN_ROOTURL` in
`inc/instance_config.php` if they changed, fix permissions, and run **Rebuild**. Keep the same `SCHAN_TRIPSEED`.

### Customizing the home page

**Manage > Home page** builds the home page (`index.html`, or a live `index.php`) from blocks and sections (image / logo, rotating banner, heading, divider / spacer, boards,
recent images, recent posts, stats, custom HTML). Colors use a color picker (**Reset** goes back to the theme color) and
numbers use sliders with a number box. A slider set all the way left on a block means "use the page default".

*Page settings* (collapsible sections):
- **Page**: *Home page file type*, file name, title, board bar, which boards to leave out. With the file type **PHP file
  (index.php)** the page is drawn on every visit instead of being written as a static file, so it follows theme and CSS
  changes at once and never needs a Rebuild. The built page is kept for *PHP page: keep the built page for* seconds
  (default 30, 0 = build on every visit) to keep a busy site fast; stylesheets are never cached. The supplied `.htaccess`
  lists `index.php` before `index.html`; with nginx add `index.php` to the `index` line. Switching the file type removes the
  other kind of file when this page made it (a file made by someone else is never deleted).
- **Layout and grid**: *Two columns*, *Grid* (Left and Right blocks flow into 2-6 columns) or *One column*; page width,
  column width, gap, spacing above and below, page position, and the screen width where it collapses to one column.
- **Page colors and background**: background color or image (repeat, size, fixed), text color, link color.
- **Page text**: font, own font list, text size.
- **Boxes**: show titles, markup, shape (square, rounded, pill, oval) and corner radius, border thickness / style /
  color, box / title colors, title size and alignment, **title bar thickness** (space above and below the title) and the
  thickness of the line under it, **text alignment inside boxes** (left, centered, right, justified), padding, shadow, opacity.

*Sections* are extra full-width rows you add under **Sections**. Each has a name (optionally shown as a heading), where it
goes on the page (between the Top blocks and the columns, between the columns and the Bottom blocks, or after the Bottom
blocks), its own number of columns (1-6), gap, width and position, background color, padding, text alignment for its
boxes, and *hide on small screens*. Choose a section as a block's **Place** to put the block in it; a block can span
several of the section's columns (block settings, Size). Removing a section moves its blocks to Bottom.

*Each block* has the same kinds of settings, which override the page ones for that block only: **General** (show,
place, text alignment (Default follows the section, then the page), hide on small screens, CSS class), **Title and box**
(show the title, draw a box or just a title line, title alignment, size and bar thickness), **Colors**, **Corners, border and effects**, and **Size, spacing and grid**
(padding, text size, line spacing, block width and position, maximum height with scrolling, columns to span in the grid,
space above / below). Image blocks and the recent images block also have an image shape (square, rounded, circle) and
border; recent images can show several per row.

Every block has its own class (`.hb-b1`, `.hb-b2`, ...) for anything the editor does not cover, and the page has a
*Custom CSS* box.

The editor sends many fields. If saving shows "The form was too big for this server", raise PHP `max_input_vars`
(for example to 5000) or remove blocks you do not use. Nothing is saved in that case, so no settings are lost.

---

## Troubleshooting

**"Permission denied" when uploading or thumbnailing.**
The web server user cannot write to the board's `src/` or `thumb/` folder. Run:
```bash
sudo chown -R www-data:www-data /path/to/install/<board>/src /path/to/install/<board>/thumb
sudo chmod -R 775 /path/to/install/<board>/src /path/to/install/<board>/thumb
```
Check parent folders too (`namei -l /path/to/install/<board>/thumb`), and SELinux if you use it.

**"Could not create thumbnail."**
Usually a permissions problem (above), a missing PHP `gd` extension, or a file whose extension does not match its real
type.

**Uploads fail or are cut off.**
Raise `upload_max_filesize` and `post_max_size` in `php.ini`, and `client_max_body_size` in nginx.

**Pages look unchanged after a settings change.**
Use **Rebuild** in the panel. Pages are static HTML.

**Cannot log in to the panel.**
Use the username `admin`. If you blanked `SCHAN_ADMINPASS` before creating another account, set it again temporarily,
or reset the account in the database.

**The installer says it is already installed.**
Delete `.installed.php` and blank `SCHAN_DBNAME` in `inc/instance_config.php`.

**Flags or country blocking do nothing.**
The GeoIP database is missing, or `SCHAN_GEOIPDB` points to the wrong path. Country blocking also needs the flags extension.

---

## License

See `license.md`.

## Page templates (`templates/`)

The html of the pages is not in the PHP files. It is in `templates/` in the install folder, one html file for each page or
page part: `templates/post_form.html` (the posting form), `templates/post.html` (posts and threads), `templates/board.html` (index
pages, page links, search bar), `templates/header.html`, `templates/catalog.html`, `templates/report.html`, `templates/options.html`,
`templates/hover.html`, `templates/poll.html`, `templates/flags.html` and so on. The manage pages are in `templates/mod/`:
`templates/mod/manage.html` (page shell, admin bar), `templates/mod/dashboard.html` (the mod menu), `templates/mod/login.html`,
`templates/mod/account.html`, `templates/mod/password.html`, `templates/mod/ban.html`, `templates/mod/keywords.html`, `templates/mod/log.html`,
`templates/mod/reports.html`, `templates/mod/boards.html` and `templates/mod/config.html`.
Inside a file every piece starts with a marker line such as `<!-- @@ op_open -->` and runs until the next marker.
`inc/modules.php` loads a piece with `schanTemplate('file/name', array(...))`, for example
`schanTemplate('post/op_open')` reads the `op_open` piece of `templates/post.html` and
`schanTemplate('mod/login/manageLogInForm')` reads a piece of `templates/mod/login.html`.

A `{{name}}` in a template is replaced by the value the PHP code passes under that name. You can edit the html freely,
but keep the `{{...}}` markers. A missing template stops the page with `Missing template: templates/...`, so upload the whole
`templates/` folder (including `templates/mod/`) together with `inc/`. Do not remove or rename the `<!-- @@ name -->` marker lines.
# jump
