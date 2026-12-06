<?php
/**
 * request.allowed_hosts: lcWebRequest::isAllowedHost() matches host names without the port and case-insensitively,
 * ".example.com" covers the domain and its subdomains, "*" anything; a Host that is not listed is replaced by the
 * first listed host, so it never reaches absolute URLs (e-mail links, redirects).
 */

$allowed = ['example.com', '.example.org'];
lc_assert_same('exact host', true, lcWebRequest::isAllowedHost('example.com', $allowed));
lc_assert_same('port and case ignored', true, lcWebRequest::isAllowedHost('EXAMPLE.com:8080', $allowed));
lc_assert_same('subdomain of an exact entry: no', false, lcWebRequest::isAllowedHost('www.example.com', $allowed));
lc_assert_same('.example.org: the domain', true, lcWebRequest::isAllowedHost('example.org', $allowed));
lc_assert_same('.example.org: a subdomain', true, lcWebRequest::isAllowedHost('a.b.example.org', $allowed));
lc_assert_same('look-alike suffix: no', false, lcWebRequest::isAllowedHost('evilexample.org', $allowed));
lc_assert_same('other host: no', false, lcWebRequest::isAllowedHost('evil.test', $allowed));
lc_assert_same('host with a path or user part: no', false, lcWebRequest::isAllowedHost('example.com/x@evil.test', $allowed));
lc_assert_same('empty: no', false, lcWebRequest::isAllowedHost('', $allowed));
lc_assert_same('"*": any valid host', true, lcWebRequest::isAllowedHost('anything.test', ['*']));
lc_assert_same('IPv6 literal listed', true, lcWebRequest::isAllowedHost('[::1]:80', ['[::1]']));

// a request whose Host is not listed is served as the first listed host
class lcTestAllowedHostsConfig extends ArrayObject
{
    #[\ReturnTypeWillChange]
    public function offsetGet($key)
    {
        return $this->offsetExists($key) ? parent::offsetGet($key) : null;
    }
}

$saved_server = $_SERVER;
$_SERVER['REMOTE_ADDR'] = '203.0.113.9';
$_SERVER['HTTP_HOST'] = 'evil.test';

$init = new ReflectionMethod('lcRequest', 'initializeEnvironment');
if (PHP_VERSION_ID < 80100) {
    $init->setAccessible(true);
}
$conf = new ReflectionProperty('lcSysObj', 'configuration');
if (PHP_VERSION_ID < 80100) {
    $conf->setAccessible(true);
}

$make = function (array $config) use ($init, $conf) {
    $r = new lcWebRequest();
    $init->invoke($r);
    $conf->setValue($r, new lcTestAllowedHostsConfig($config));
    $r->setEventDispatcher(new lcEventDispatcher());
    $r->initialize();
    return $r;
};

$r = $make(['request.allowed_hosts' => ['www.example.com', '.example.com']]);
lc_assert_same('unlisted Host replaced by the first entry', 'www.example.com', $r->getHostname());
lc_assert_same('$_SERVER agrees', 'www.example.com', $_SERVER['HTTP_HOST']);

$_SERVER['HTTP_HOST'] = 'shop.example.com';
$r = $make(['request.allowed_hosts' => ['www.example.com', '.example.com']]);
lc_assert_same('listed Host kept', 'shop.example.com', $r->getHostname());

$_SERVER['HTTP_HOST'] = 'shop.example.com';
$r = $make(['request.allowed_hosts' => 'www.example.com, .example.com']);
lc_assert_same('comma-separated string (env()): listed Host kept', 'shop.example.com', $r->getHostname());
lc_assert_same('parseHostList()', ['a.test', '.b.test'], lcWebRequest::parseHostList(' a.test,, .b.test '));

$_SERVER['HTTP_HOST'] = 'evil.test';
$r = $make(['request.allowed_hosts' => 'www.example.com,.example.com']);
lc_assert_same('comma-separated string: unlisted Host replaced', 'www.example.com', $r->getHostname());

$_SERVER['HTTP_HOST'] = 'evil.test';
$r = $make([]);
lc_assert_same('not configured: Host as sent', 'evil.test', $r->getHostname());

$_SERVER = $saved_server;
