<?php
/**
 * lcConfigurationHolder keeps its state through serialize()/unserialize() on PHP 7.4 and 8.x. It serializes
 * with __serialize()/__unserialize() (Serializable is deprecated since PHP 8.1), and a payload written by
 * the old Serializable methods ("C:" format, e.g. in the configuration cache) still loads.
 */

$holder_state = function (lcConfigurationHolder $holder) {
    $state = [];
    foreach (['config_namespaces', 'idx'] as $name) {
        $p = new ReflectionProperty('lcConfigurationHolder', $name);
        if (PHP_VERSION_ID < 80100) {
            $p->setAccessible(true);
        }
        $state[$name] = $p->getValue($holder);
    }
    return $state;
};

$expected = ['config_namespaces' => ['app' => ['a' => 1]], 'idx' => ['app.a' => 'app']];
$holder = (new ReflectionClass('lcConfigurationHolder'))->newInstanceWithoutConstructor();
foreach ($expected as $name => $value) {
    $p = new ReflectionProperty('lcConfigurationHolder', $name);
    if (PHP_VERSION_ID < 80100) {
        $p->setAccessible(true);
    }
    $p->setValue($holder, $value);
}

$payload = serialize($holder);
lc_assert_true('lcConfigurationHolder: serialized with __serialize()', strpos($payload, 'O:21:"lcConfigurationHolder"') === 0);
lc_assert_same('lcConfigurationHolder: the same state after a round trip', $expected, $holder_state(unserialize($payload)));

// written by Lightcast 1.5.35 on PHP 7.4
$old = 'C:21:"lcConfigurationHolder":76:{a:2:{i:0;a:1:{s:3:"app";a:1:{s:1:"a";i:1;}}i:1;a:1:{s:5:"app.a";s:3:"app";}}}';
lc_assert_same('lcConfigurationHolder: a "C:" payload from PHP 7.4 still loads', $expected, $holder_state(unserialize($old)));
