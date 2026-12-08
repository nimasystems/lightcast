<?php
/**
 * lcStrings::utf8_strlen() and utf8_substr() count characters without utf8_decode() (deprecated since
 * PHP 8.2), with the same results.
 */

$errors = [];
set_error_handler(function ($no, $message, $file, $line) use (&$errors) {
    $errors[] = $message . ' in ' . basename($file) . ':' . $line;
    return true;
});

lc_assert_same('utf8_strlen(): Cyrillic', 7, lcStrings::utf8_strlen('Здравей'));
lc_assert_same('utf8_strlen(): mixed, 4-byte character', 4, lcStrings::utf8_strlen("a\xC3\xA9\xF0\x9F\x98\x80b"));
lc_assert_same('utf8_strlen(): empty', 0, lcStrings::utf8_strlen(''));
lc_assert_same('utf8_substr(): negative offset', 'вей', lcStrings::utf8_substr('Здравей', -3));
lc_assert_same('utf8_substr(): offset and length', 'дра', lcStrings::utf8_substr('Здравей', 1, 3));
lc_assert_same('utf8_substr(): offset past the end', '', lcStrings::utf8_substr('Здравей', 9, 2));

restore_error_handler();
lc_assert_same('no deprecation or warning', [], $errors);
