<?php
/**
 * lcStrings::url_slug() gives PHP 7.4's slugs on PHP 8. It converted the string with encoding detection over
 * mb_list_encodings(); PHP 8.1+ detects even-length ASCII or Cyrillic as UTF-16, so 'cafe' became '慣敦' and
 * 'дом' '듐뻐볐'. On PHP 8 the string is taken as UTF-8; PHP 7 keeps its detection, so its slugs are unchanged
 * for every input. PHP 8 gives PHP 7.4's slugs for valid UTF-8, except uppercase Greek words ending in Σ
 * (mb_strtolower()'s final-sigma rule since PHP 8.3, not this fix). The expected values below are the 1.5.36
 * results on PHP 7.4.
 */

$errors = [];
set_error_handler(function ($no, $message, $file, $line) use (&$errors) {
    $errors[] = $message . ' in ' . basename($file) . ':' . $line;
    return true;
});

// valid UTF-8 (and a string truncated inside its last character): the same on every PHP version
$cases = [
    ['ASCII, even length', 'cafe', [], 'cafe'],
    ['ASCII, two characters', 'ab', [], 'ab'],
    ['ASCII, odd length', 'caf', [], 'caf'],
    ['ASCII, one character', 'a', [], 'a'],
    ['ASCII words', 'Hello World', [], 'hello-world'],
    ['ASCII punctuation', 'The Quick Brown Fox!', [], 'the-quick-brown-fox'],
    ['Cyrillic, odd length', 'дом', [], 'дом'],
    ['Cyrillic, even length', 'къща', [], 'къща'],
    ['Cyrillic words', 'Къща в планината', [], 'къща-в-планината'],
    ['Cyrillic, digits and symbols', 'Модерна къща 2024 — 120 м²', [], 'модерна-къща-2024-120-м'],
    ['mixed Latin and Cyrillic, quotes', 'Villa „Слънце“ & Spa', [], 'villa-слънце-spa'],
    ['Latin accents', 'café naïve', [], 'café-naïve'],
    ['Greek', 'ελλάδα', [], 'ελλάδα'],
    ['delimiters at the ends and repeated', '  --a--b--  ', [], 'a-b'],
    ['empty', '', [], ''],
    ['null', null, [], ''],
    ['integer', 123, [], '123'],
    ['transliterate Cyrillic', 'Къща в планината', ['transliterate' => true], 'ksha-v-planinata'],
    ['transliterate Latin', 'Zürich café', ['transliterate' => true], 'zurich-cafe'],
    ['delimiter and case kept', 'Hello World', ['delimiter' => '_', 'lowercase' => false], 'Hello_World'],
    ['limit', 'Къща в планината', ['limit' => 8], 'къща-в-п'],
    ['BOM', "\xEF\xBB\xBFbom", [], 'bom'],
    ['truncated last character', "caf\xC3", [], 'caf'],
    ['a lone lead byte', "\xD0", [], ''],
    ['invalid byte between ASCII', "ab\x80cd", [], 'ab-cd'],
];

foreach ($cases as $c) {
    lc_assert_same('url_slug: ' . $c[0], $c[3], lcStrings::url_slug($c[1], $c[2]));
}

// invalid bytes inside a string: PHP 7 read the string as another encoding (unchanged); PHP 8 replaces them
$invalid = PHP_VERSION_ID < 80000 ? [
    ["caf\xFF", 'cafÿ'],
    ["\xD0\xBA\xFF\xD0\xB0", '泻ÿ邪'],
    ["a\xED\xA0\x80b", 'a頎-b'],
] : [
    ["caf\xFF", 'caf'],
    ["\xD0\xBA\xFF\xD0\xB0", 'к-а'],
    ["a\xED\xA0\x80b", 'a-b'],
];

foreach ($invalid as $c) {
    lc_assert_same('url_slug: invalid UTF-8 ' . bin2hex($c[0]), $c[1], lcStrings::url_slug($c[0]));
}

// uppercase Greek ending in Σ: mb_strtolower() applies the final-sigma rule since PHP 8.3
lc_assert_same('url_slug: uppercase Greek ending in Σ', PHP_VERSION_ID < 80300 ? 'οδοσ' : 'οδος', lcStrings::url_slug('ΟΔΟΣ'));

restore_error_handler();
lc_assert_same('url_slug: no deprecation or warning', [], $errors);
