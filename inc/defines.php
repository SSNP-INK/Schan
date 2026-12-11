<?php
if (!defined('SCHAN_BOARD')) {
	die('');
}

define('SCHAN_NEWTHREAD', '0');
define('SCHAN_INDEXPAGE', false);
define('SCHAN_RESPAGE', true);
define('SCHAN_LOCKFILE', 'schan.lock');
define('SCHAN_WORDBREAK_IDENTIFIER', '@!@SCHAN_WORDBREAK@!@');

// roles
define('SCHAN_SUPER_ADMINISTRATOR', 1);
define('SCHAN_ADMINISTRATOR', 2);
define('SCHAN_MODERATOR', 3);
define('SCHAN_DISABLED', 99);

// every setting and its default is in config.php, this install's own values are in instance_config.php
