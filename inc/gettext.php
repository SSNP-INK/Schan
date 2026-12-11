<?php

use Gettext\Translator;
use Gettext\Translations;

setlocale(LC_ALL, SCHAN_LOCALE);

require __DIR__ . '/lib/gettext/src/autoloader.php';

$translations = Translations::fromPoFile(dirname(__DIR__) . '/locale/' . SCHAN_LOCALE . '/schan.po');
$translator = new Translator();
$translator->loadTranslations($translations);
$translator->register();
