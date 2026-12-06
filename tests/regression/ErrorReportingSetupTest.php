<?php
/**
 * lcProjectConfiguration::setupErrorReporting() runs on PHP 8: ASSERT_QUIET_EVAL no longer exists (an
 * "undefined constant" error on every boot), E_STRICT is deprecated since 8.4, assert_options() and the
 * assert.* settings since 8.3. Debug mode reports everything, otherwise everything but deprecations, and
 * assertions are switched off outside debug mode, as before.
 */

$saved = [error_reporting(), ini_get('display_errors'), ini_get('zend.assertions'),
    PHP_VERSION_ID < 80300 ? assert_options(ASSERT_ACTIVE) : null];

$setup = new ReflectionMethod('lcProjectConfiguration', 'setupErrorReporting');
if (PHP_VERSION_ID < 80100) {
    $setup->setAccessible(true);
}
$debugging = new ReflectionProperty('lcProjectConfiguration', 'debugging');
if (PHP_VERSION_ID < 80100) {
    $debugging->setAccessible(true);
}
$assertions_on = function () {
    return PHP_VERSION_ID < 80300 ? (bool)assert_options(ASSERT_ACTIVE) : ini_get('zend.assertions') === '1';
};

$errors = [];
set_error_handler(function ($no, $message) use (&$errors) {
    $errors[] = $message;
    return true;
});

foreach ([true => 'debug', false => 'no debug'] as $debug => $label) {
    $cfg = (new ReflectionClass('lcProjectConfiguration'))->newInstanceWithoutConstructor();
    $debugging->setValue($cfg, (bool)$debug);

    try {
        $setup->invoke($cfg);
        $result = [error_reporting(), (bool)ini_get('display_errors')];
    } catch (Throwable $e) {
        $result = get_class($e) . ': ' . $e->getMessage();
    }

    lc_assert_same($label . ': error reporting and display_errors', [$debug ? E_ALL : E_ALL ^ E_DEPRECATED, (bool)$debug], $result);

    if (!$debug && $saved[2] === '1') {
        lc_assert_same($label . ': assertions off', false, $assertions_on());
    }

    error_reporting($saved[0]);
    ini_set('display_errors', $saved[1]);
    if (PHP_VERSION_ID < 80300) {
        assert_options(ASSERT_ACTIVE, $saved[3]);
    } elseif ($saved[2] !== '-1') {
        ini_set('zend.assertions', $saved[2]);
    }
}

restore_error_handler();
lc_assert_same('no deprecation or warning', [], $errors);
