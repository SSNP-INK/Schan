<?php
if (!defined('SCHAN_BOARD')) {
	die('');
}

/*
 * Site editor: the "Site" part of the mod panel (mod.php?site)
 *
 * Lets an admin change how the public pages look without touching the code: the home page, the post form,
 * the thread index, threads and posts, the catalog and the page header / footer.
 *
 * Everything lives in this folder, one job per file:
 *
 *   site.php        this file, loads the others
 *   sections.php    the list of editable sections (add a section = add an entry there)
 *   overrides.php   saving / loading / resetting an edited template block
 *   fields.php      the texts, hints and captions of a block as inputs, and putting them back into the html
 *   nav.php         the Top / Bottom / Catalog / Expand buttons around the thread index
 *   editor.php      the pages in the mod panel
 *
 * How an edit works: the shipped html stays in temp/*.html. An edit is stored in the database and
 * schanTemplate() (inc/functions.php) uses it instead of the shipped block. "Reset" deletes the edit,
 * so the shipped html is always there to go back to.
 */

require_once __DIR__ . '/sections.php';
require_once __DIR__ . '/overrides.php';
require_once __DIR__ . '/fields.php';
require_once __DIR__ . '/nav.php';
require_once __DIR__ . '/editor.php';
