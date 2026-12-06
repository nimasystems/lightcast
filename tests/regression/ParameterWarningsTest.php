<?php
/**
 * PHP 7.4 only (PHP 8 throws a TypeError instead): a malformed argument of lcDateTime::strftime() and of
 * lcUnicode::strpos() and its siblings still raises the PHP warning (an lcPHPException in debug mode); it must
 * not be hidden by an "@" or an (int) cast.
 */

if (PHP_VERSION_ID >= 80000) {
    echo "       skipped (PHP 8 throws a TypeError)\n";
    return;
}

$captured = function ($fn) {
    $errors = [];
    set_error_handler(function ($no, $message) use (&$errors) {
        if (error_reporting() & $no) { // not one silenced with "@"
            $errors[] = $message;
        }
        return true;
    });
    $fn();
    restore_error_handler();
    return count($errors);
};

lc_assert_true('lcDateTime::strftime(): a malformed timestamp raises a warning on 7.4',
    $captured(function () { lcDateTime::strftime('%Y', 'abc'); }) > 0);

foreach (['strpos', 'stripos', 'strripos'] as $fn) {
    lc_assert_true('lcUnicode::' . $fn . '(): a malformed offset raises a warning on 7.4',
        $captured(function () use ($fn) { lcUnicode::$fn('abc', 'b', 'x'); }) > 0);
}

lc_assert_same('lcUnicode::strpos(): no offset', 1, lcUnicode::strpos('abc', 'b'));
lc_assert_same('lcUnicode::strpos(): null offset', 1, lcUnicode::strpos('abc', 'b', null));
lc_assert_same('lcUnicode::strpos(): offset', 4, lcUnicode::strpos('abcabc', 'b', 2));
