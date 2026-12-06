<?php
/**
 * lcLogRedactor::buildRequestDump() from a real lcWebRequest: no password, cookie value or bearer token
 * reaches the dump, and the layout keeps its lines.
 */

$saved_server = $_SERVER;
$_SERVER['REMOTE_ADDR'] = '203.0.113.7';
$_SERVER['REQUEST_METHOD'] = 'POST';
$_SERVER['REQUEST_URI'] = '/login?next=%2Fhome&token=abc123';
$_SERVER['HTTP_AUTHORIZATION'] = 'Bearer eyJhbGciOi.secret.sig';
$_SERVER['HTTP_COOKIE'] = 'PHPSESSID=sess-value-1';
$_SERVER['HTTP_USER_AGENT'] = 'test-agent';

$init = new ReflectionMethod('lcRequest', 'initializeEnvironment');
if (PHP_VERSION_ID < 80100) {
    $init->setAccessible(true);
}

$r = new lcWebRequest();
$init->invoke($r);

$set = function ($name, $value) use ($r) {
    $p = new ReflectionProperty('lcWebRequest', $name);
    if (PHP_VERSION_ID < 80100) {
        $p->setAccessible(true);
    }
    $p->setValue($r, $value);
};
$set('context', ['request_uri' => '/login?next=%2Fhome&token=abc123']);
$set('post_params', new lcArrayCollection(['username' => 'ann', 'password' => 'hunter2']));
$cookies = new lcCookiesCollection();
$cookies->append(new lcCookie('PHPSESSID', 'sess-value-1'));
$set('cookies', $cookies);

$dump = lcLogRedactor::buildRequestDump($r, 'frontend', '01/01/2026 00:00:00.0000');

lc_assert_true('dump has the REQUEST START line', strpos($dump, '******************** REQUEST START') !== false);
lc_assert_true('dump has the client and request line', strpos($dump, '203.0.113.7') !== false &&
    strpos($dump, '"POST /login?next=%2Fhome&token=[redacted]"') !== false);
lc_assert_true('POST line: username kept, password masked', strpos($dump, 'Post: {username=ann, password=[redacted]}') !== false);
lc_assert_true('cookie names only', strpos($dump, 'Cookies: {PHPSESSID: [redacted]}') !== false);
foreach (['hunter2', 'sess-value-1', 'eyJhbGciOi', 'abc123'] as $secret) {
    lc_assert_true("secret '$secret' absent", strpos($dump, $secret) === false);
}

$_SERVER = $saved_server;
