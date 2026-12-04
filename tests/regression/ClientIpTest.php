<?php
/**
 * lcRequest::resolveClientIp(): the client address behind trusted proxies only.
 *
 * Before: REMOTE_ADDR was replaced by the raw X-Forwarded-For header (a comma-separated chain, and set by
 * anyone), and getRealRemoteAddr() trusted Client-IP and the leftmost X-Forwarded-For entry.
 */

// a configured list (request.trusted_proxies) with a proxy on the private network
$trusted = ['127.0.0.0/8', '10.0.0.0/8', '172.16.0.0/12', '192.168.0.0/16', '::1/128', 'fc00::/7'];

// the default trusts loopback only: a peer on a private network cannot set the client address unless configured
$default = lcRequest::DEFAULT_TRUSTED_PROXIES;
lc_assert_same('default: a private peer sending X-Forwarded-For is not believed', '10.0.0.5',
    lcRequest::resolveClientIp('10.0.0.5', '6.6.6.6', $default));
lc_assert_same('default: a proxy on loopback is', '198.51.100.20',
    lcRequest::resolveClientIp('127.0.0.1', '198.51.100.20', $default));
lc_assert_same('default: IPv6 loopback too', '198.51.100.20', lcRequest::resolveClientIp('::1', '198.51.100.20', $default));
lc_assert_true('default: no private range', !lcRequest::ipInRanges('192.168.1.1', $default) && !lcRequest::ipInRanges('172.18.0.2', $default));

lc_assert_same('no proxy: the peer', '203.0.113.7', lcRequest::resolveClientIp('203.0.113.7', null, $trusted));
lc_assert_same('untrusted peer sending X-Forwarded-For: header ignored', '203.0.113.7',
    lcRequest::resolveClientIp('203.0.113.7', '1.2.3.4', $trusted));
lc_assert_same('trusted proxy: the client it forwarded', '198.51.100.20',
    lcRequest::resolveClientIp('10.0.0.5', '198.51.100.20', $trusted));
lc_assert_same('spoofed leftmost entry is not taken', '198.51.100.20',
    lcRequest::resolveClientIp('10.0.0.5', '6.6.6.6, 198.51.100.20', $trusted));
lc_assert_same('two trusted hops are skipped', '198.51.100.20',
    lcRequest::resolveClientIp('127.0.0.1', '198.51.100.20, 172.18.0.3', $trusted));
lc_assert_same('all hops trusted: the rightmost (an internal client cannot spoof another internal IP)', '192.168.1.10',
    lcRequest::resolveClientIp('10.0.0.5', '10.1.1.1, 192.168.1.10', $trusted));
lc_assert_same('result is one address, never a chain', false,
    strpos((string)lcRequest::resolveClientIp('10.0.0.5', '198.51.100.20, 10.0.0.9', $trusted), ','));
lc_assert_same('IPv6 client through a trusted proxy', '2001:db8::1',
    lcRequest::resolveClientIp('::1', '2001:db8::1', $trusted));
lc_assert_same('garbage entries are skipped', '198.51.100.20',
    lcRequest::resolveClientIp('10.0.0.5', 'unknown, 198.51.100.20, <script>', $trusted));
lc_assert_same('ports and brackets are stripped', '198.51.100.20',
    lcRequest::resolveClientIp('10.0.0.5', '198.51.100.20:4711', $trusted));
lc_assert_same('empty trusted list trusts nothing', '10.0.0.5',
    lcRequest::resolveClientIp('10.0.0.5', '198.51.100.20', []));
lc_assert_same('configured CIDR (e.g. a CDN range)', '198.51.100.20',
    lcRequest::resolveClientIp('173.245.48.10', '198.51.100.20', ['173.245.48.0/20']));

lc_assert_true('ipInRanges: /12 boundary inside', lcRequest::ipInRanges('172.31.255.255', ['172.16.0.0/12']));
lc_assert_true('ipInRanges: /12 boundary outside', !lcRequest::ipInRanges('172.32.0.1', ['172.16.0.0/12']));
lc_assert_true('ipInRanges: single IP', lcRequest::ipInRanges('192.0.2.1', ['192.0.2.1']));
lc_assert_true('ipInRanges: v4 never matches a v6 range', !lcRequest::ipInRanges('10.0.0.1', ['fc00::/7']));
lc_assert_true('ipInRanges: fc00::/7 covers fd00::', lcRequest::ipInRanges('fd12::1', ['fc00::/7']));
