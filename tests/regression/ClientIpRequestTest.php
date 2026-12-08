<?php
/**
 * lcWebRequest built from $_SERVER behind a trusted proxy: getRemoteAddr() and getRealRemoteAddr() give
 * the single client address; Client-IP and the spoofed leftmost X-Forwarded-For entry are ignored.
 */

$saved_server = $_SERVER;
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
$_SERVER['HTTP_X_FORWARDED_FOR'] = '6.6.6.6, 198.51.100.20';
$_SERVER['HTTP_CLIENT_IP'] = '9.9.9.9';

$init = new ReflectionMethod('lcRequest', 'initializeEnvironment');
if (PHP_VERSION_ID < 80100) {
    $init->setAccessible(true);
}

$r = new lcWebRequest();
$init->invoke($r);
lc_assert_same('getRemoteAddr(): the client', '198.51.100.20', $r->getRemoteAddr());
lc_assert_same('getRealRemoteAddr(): the client', '198.51.100.20', $r->getRealRemoteAddr());
lc_assert_same('REMOTE_ADDR_REAL: the proxy', '127.0.0.1', $r->env('REMOTE_ADDR_REAL'));

$r = new lcWebRequest();
$init->invoke($r);
lc_assert_same('getRealRemoteAddr(false): client, then the proxy', ['198.51.100.20', '127.0.0.1'], $r->getRealRemoteAddr(false));

// a peer on a private network is not a trusted proxy by default: its X-Forwarded-For is not believed
$_SERVER['REMOTE_ADDR'] = '10.0.0.5';
$r = new lcWebRequest();
$init->invoke($r);
lc_assert_same('default trust, private peer: the peer itself', '10.0.0.5', $r->getRemoteAddr());

$_SERVER = $saved_server;
