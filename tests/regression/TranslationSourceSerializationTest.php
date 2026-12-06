<?php
/**
 * lcInternalTranslationSource keeps its translations through serialize()/unserialize() on PHP 7.4 and 8.x.
 * It serializes with __serialize()/__unserialize() (Serializable is deprecated since PHP 8.1), a payload
 * written by the old Serializable methods ("C:" format) still loads, and the translation file format
 * (written and read with serialize()/unserialize() directly) is unchanged.
 */

$translations = function (lcInternalTranslationSource $source) {
    $p = new ReflectionProperty('lcInternalTranslationSource', 'translations');
    if (PHP_VERSION_ID < 80100) {
        $p->setAccessible(true);
    }
    return $p;
};

$expected = ['Hello' => 'Здравей'];
$source = (new ReflectionClass('lcInternalTranslationSource'))->newInstanceWithoutConstructor();
$translations($source)->setValue($source, $expected);

$payload = serialize($source);
lc_assert_true('lcInternalTranslationSource: serialized with __serialize()', strpos($payload, 'O:27:"lcInternalTranslationSource"') === 0);
$copy = unserialize($payload);
lc_assert_same('lcInternalTranslationSource: the same translations after a round trip', $expected, $translations($copy)->getValue($copy));

// written by Lightcast 1.5.35 on PHP 7.4
$copy = unserialize('C:27:"lcInternalTranslationSource":50:{a:1:{i:0;a:1:{s:5:"Hello";s:14:"Здравей";}}}');
lc_assert_same('lcInternalTranslationSource: a "C:" payload from PHP 7.4 still loads', $expected, $translations($copy)->getValue($copy));
lc_assert_same('lcInternalTranslationSource: translation file contents unchanged', 'a:1:{i:0;a:1:{s:5:"Hello";s:14:"Здравей";}}', $source->serialize());
