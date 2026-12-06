<?php
/**
 * lcWebRequest and lcConsoleRequest keep their state through serialize()/unserialize() on PHP 7.4 and 8.x.
 * They serialize with __serialize()/__unserialize() (Serializable is deprecated since PHP 8.1), and a
 * payload written by the old Serializable methods ("C:" format, e.g. in a cache or a session) still loads.
 */

$prop = function ($object, $class, $name) {
    $p = new ReflectionProperty($class, $name);
    if (PHP_VERSION_ID < 80100) {
        $p->setAccessible(true);
    }
    return $p;
};
$web_state = function ($request) use ($prop) {
    $state = ['env' => $prop($request, 'lcRequest', 'env')->getValue($request)];
    foreach (['files', 'post_params', 'put_params', 'delete_params', 'get_params', 'request_method', 'accept_mimetype',
                 'accept_language', 'accept_encoding', 'accept_charset', 'cookies', 'context'] as $name) {
        $state[$name] = $prop($request, 'lcWebRequest', $name)->getValue($request);
    }
    return $state;
};

$web = (new ReflectionClass('lcWebRequest'))->newInstanceWithoutConstructor();
$expected = ['env' => ['HTTP_HOST' => 'example.com']];
foreach (['files', 'post_params', 'put_params', 'delete_params', 'get_params', 'request_method', 'accept_mimetype',
             'accept_language', 'accept_encoding', 'accept_charset', 'cookies', 'context'] as $name) {
    $expected[$name] = [$name => 'v-' . $name];
    $prop($web, 'lcWebRequest', $name)->setValue($web, $expected[$name]);
}
$prop($web, 'lcRequest', 'env')->setValue($web, $expected['env']);

$payload = serialize($web);
lc_assert_true('lcWebRequest: serialized with __serialize()', strpos($payload, 'O:12:"lcWebRequest"') === 0);
lc_assert_same('lcWebRequest: the same state after a round trip', $expected, $web_state(unserialize($payload)));

// written by Lightcast 1.5.35 on PHP 7.4
$old = 'C:12:"lcWebRequest":657:{a:13:{i:0;a:1:{s:5:"files";s:7:"v-files";}i:1;a:1:{s:11:"post_params";s:13:"v-post_params";}i:2;a:1:{s:10:"put_params";s:12:"v-put_params";}i:3;a:1:{s:13:"delete_params";s:15:"v-delete_params";}i:4;a:1:{s:10:"get_params";s:12:"v-get_params";}i:5;a:1:{s:9:"HTTP_HOST";s:11:"example.com";}i:6;a:1:{s:14:"request_method";s:16:"v-request_method";}i:7;a:1:{s:15:"accept_mimetype";s:17:"v-accept_mimetype";}i:8;a:1:{s:15:"accept_language";s:17:"v-accept_language";}i:9;a:1:{s:15:"accept_encoding";s:17:"v-accept_encoding";}i:10;a:1:{s:14:"accept_charset";s:16:"v-accept_charset";}i:11;a:1:{s:7:"cookies";s:9:"v-cookies";}i:12;a:1:{s:7:"context";s:9:"v-context";}}}';
lc_assert_same('lcWebRequest: a "C:" payload from PHP 7.4 still loads', $expected, $web_state(unserialize($old)));

$console = (new ReflectionClass('lcConsoleRequest'))->newInstanceWithoutConstructor();
$env = ['argv' => ['cmd', 'x']];
$prop($console, 'lcRequest', 'env')->setValue($console, $env);

$payload = serialize($console);
lc_assert_true('lcConsoleRequest: serialized with __serialize()', strpos($payload, 'O:16:"lcConsoleRequest"') === 0);
$copy = unserialize($payload);
lc_assert_same('lcConsoleRequest: the same state after a round trip', $env, $prop($copy, 'lcRequest', 'env')->getValue($copy));

$copy = unserialize('C:16:"lcConsoleRequest":59:{a:1:{i:0;a:1:{s:4:"argv";a:2:{i:0;s:3:"cmd";i:1;s:1:"x";}}}}');
lc_assert_same('lcConsoleRequest: a "C:" payload from PHP 7.4 still loads', $env, $prop($copy, 'lcRequest', 'env')->getValue($copy));
