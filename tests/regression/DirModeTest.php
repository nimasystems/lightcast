<?php
/**
 * settings.dir_mode / LC_DIR_MODE: the mode of the directories the framework creates. Unset: 0777 as before.
 */

lc_assert_same('"0775"', 0775, lcDirs::parseMode('0775'));
lc_assert_same('"770"', 0770, lcDirs::parseMode('770'));
lc_assert_same('int 509 (= 0775) as is', 0775, lcDirs::parseMode(509));
lc_assert_same('int 775 read as octal digits', 0775, lcDirs::parseMode(775));
lc_assert_same('invalid: null', null, lcDirs::parseMode('rwx'));
lc_assert_same('invalid digits: null', null, lcDirs::parseMode('0789'));
lc_assert_same('not set: null', null, lcDirs::parseMode(null));

$base = sys_get_temp_dir() . '/lc_dirmode_' . getmypid();
$old_umask = umask(022);

lcDirs::setDirMode(null);
putenv('LC_DIR_MODE');
lcDirs::mkdirRecursive($base . '/default/a');
lc_assert_same('unset: 0777 (old behaviour)', '0777', substr(sprintf('%o', fileperms($base . '/default/a')), -4));

lcDirs::setDirMode('0770');
lcDirs::mkdirRecursive($base . '/set/a');
lc_assert_same('settings.dir_mode 0770', '0770', substr(sprintf('%o', fileperms($base . '/set/a')), -4));
lcDirs::create($base . '/set/b');
lc_assert_same('lcDirs::create() too', '0770', substr(sprintf('%o', fileperms($base . '/set/b')), -4));
lcDirs::mkdirRecursive($base . '/set/c', 0700);
lc_assert_same('an explicit mode still wins', '0700', substr(sprintf('%o', fileperms($base . '/set/c')), -4));

lcDirs::setDirMode(null);
putenv('LC_DIR_MODE=0750');
lcDirs::mkdirRecursive($base . '/env/a');
lc_assert_same('LC_DIR_MODE before the configuration', '0750', substr(sprintf('%o', fileperms($base . '/env/a')), -4));
putenv('LC_DIR_MODE');

umask($old_umask);
lcDirs::rmdirRecursive($base);
