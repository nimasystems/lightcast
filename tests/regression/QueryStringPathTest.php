<?php
/**
 * The index.php?/path rewrite of REQUEST_URI from argv is opt-in (LC_QUERY_STRING_PATH). With
 * register_argc_argv on, GET /?/admin/users was routed as /admin/users, past web server path rules.
 */

$saved = $_SERVER;
$_SERVER['REQUEST_URI'] = '/?/admin/users';
$_SERVER['QUERY_STRING'] = '/admin/users';
$_SERVER['argv'] = ['/admin/users'];
unset($_SERVER['LC_QUERY_STRING_PATH']);
putenv('LC_QUERY_STRING_PATH');

$init = new ReflectionMethod('lcRequest', 'initializeEnvironment');
if (PHP_VERSION_ID < 80100) {
    $init->setAccessible(true);
}

$r = new lcWebRequest();
$init->invoke($r);
lc_assert_same('default: REQUEST_URI left as sent', '/?/admin/users', $_SERVER['REQUEST_URI']);

$_SERVER['LC_QUERY_STRING_PATH'] = '1';
$r = new lcWebRequest();
$init->invoke($r);
lc_assert_true('opted in: rewritten from argv as before', strpos($_SERVER['REQUEST_URI'], '/admin/users') === 0);

$_SERVER = $saved;
