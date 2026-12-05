<?php
/**
 * security.csrf (lcCsrfGuard): origin mode refuses a data-changing request the browser marks as cross-site;
 * token mode also needs the session token. Servers (no browser headers), XHR and exempt modules pass.
 */

class lcTestCsrfStorage
{
    public $data = [];

    public function get($key, $ns = null)
    {
        return isset($this->data[$ns][$key]) ? $this->data[$ns][$key] : null;
    }

    public function set($key, $value, $ns = null)
    {
        $this->data[$ns][$key] = $value;
    }
}

$O = lcCsrfGuard::MODE_ORIGIN;
$post = ['REQUEST_METHOD' => 'POST', 'HTTP_HOST' => 'www.example.com'];

lc_assert_same('mode: unset is off', lcCsrfGuard::MODE_OFF, lcCsrfGuard::parseMode(null));
lc_assert_same('mode: "origin"', $O, lcCsrfGuard::parseMode('Origin'));
lc_assert_same('mode: unknown is off', lcCsrfGuard::MODE_OFF, lcCsrfGuard::parseMode('maybe'));

lc_assert_same('off: anything passes', true, lcCsrfGuard::isAllowed(lcCsrfGuard::MODE_OFF,
    $post + ['HTTP_SEC_FETCH_SITE' => 'cross-site'], 'members', 'save'));
lc_assert_same('GET from another site passes', true, lcCsrfGuard::isAllowed($O,
    ['REQUEST_METHOD' => 'GET', 'HTTP_SEC_FETCH_SITE' => 'cross-site'] + $post, 'members', 'save'));
lc_assert_same('Sec-Fetch-Site cross-site: refused', false, lcCsrfGuard::isAllowed($O,
    $post + ['HTTP_SEC_FETCH_SITE' => 'cross-site'], 'members', 'save'));
lc_assert_same('same-origin: passes', true, lcCsrfGuard::isAllowed($O,
    $post + ['HTTP_SEC_FETCH_SITE' => 'same-origin', 'HTTP_ORIGIN' => 'https://www.example.com'], 'members', 'save'));
lc_assert_same('Origin of another host: refused', false, lcCsrfGuard::isAllowed($O,
    $post + ['HTTP_ORIGIN' => 'https://evil.test'], 'members', 'save'));
lc_assert_same('Origin "null": refused', false, lcCsrfGuard::isAllowed($O,
    $post + ['HTTP_ORIGIN' => 'null'], 'members', 'save'));
lc_assert_same('same-site sibling not allowed: refused', false, lcCsrfGuard::isAllowed($O,
    $post + ['HTTP_SEC_FETCH_SITE' => 'same-site', 'HTTP_ORIGIN' => 'https://shop.example.com'], 'members', 'save'));
lc_assert_same('same-site sibling in request.allowed_hosts: passes', true, lcCsrfGuard::isAllowed($O,
    $post + ['HTTP_SEC_FETCH_SITE' => 'same-site', 'HTTP_ORIGIN' => 'https://shop.example.com'], 'members', 'save',
    [], ['.example.com']));
lc_assert_same('"*" in request.allowed_hosts does not trust every Origin', false, lcCsrfGuard::isAllowed($O,
    $post + ['HTTP_ORIGIN' => 'https://evil.test'], 'members', 'save', [], ['*']));
lc_assert_same('Referer of another host (no Origin): refused', false, lcCsrfGuard::isAllowed($O,
    $post + ['HTTP_REFERER' => 'https://evil.test/form'], 'members', 'save'));
lc_assert_same('Referer of this host: passes', true, lcCsrfGuard::isAllowed($O,
    $post + ['HTTP_REFERER' => 'https://www.example.com:443/form'], 'members', 'save'));
lc_assert_same('no browser headers (a server): passes', true, lcCsrfGuard::isAllowed($O, $post, 'members', 'save'));
lc_assert_same('XHR: passes', true, lcCsrfGuard::isAllowed($O,
    $post + ['HTTP_SEC_FETCH_SITE' => 'cross-site', 'HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest'], 'members', 'save'));
lc_assert_same('exempt module: passes', true, lcCsrfGuard::isAllowed($O,
    $post + ['HTTP_ORIGIN' => 'https://pay.test'], 'payment_return', 'index', ['payment-return']));
lc_assert_same('exempt module/action: that action passes', true, lcCsrfGuard::isAllowed($O,
    $post + ['HTTP_ORIGIN' => 'https://pay.test'], 'checkout', 'notify', ['checkout/notify']));
lc_assert_same('exempt module/action: another action refused', false, lcCsrfGuard::isAllowed($O,
    $post + ['HTTP_ORIGIN' => 'https://pay.test'], 'checkout', 'confirm', ['checkout/notify']));
lc_assert_same('PUT and DELETE are checked', [false, false], [
    lcCsrfGuard::isAllowed($O, ['REQUEST_METHOD' => 'PUT', 'HTTP_ORIGIN' => 'https://evil.test'] + $post, 'm', 'a'),
    lcCsrfGuard::isAllowed($O, ['REQUEST_METHOD' => 'DELETE', 'HTTP_ORIGIN' => 'https://evil.test'] + $post, 'm', 'a')]);

// token mode
$T = lcCsrfGuard::MODE_TOKEN;
$s = new lcTestCsrfStorage();
lc_assert_same('token: none issued yet, refused', false, lcCsrfGuard::isAllowed($T, $post, 'm', 'a', [], [], $s, 'x'));
$token = lcCsrfGuard::getToken($s);
lc_assert_same('token: 64 hex characters', true, strlen($token) === 64 && ctype_xdigit($token));
lc_assert_same('token: stable per session', $token, lcCsrfGuard::getToken($s));
lc_assert_same('token: form field', true, lcCsrfGuard::isAllowed($T, $post, 'm', 'a', [], [], $s, $token));
lc_assert_same('token: header', true, lcCsrfGuard::isAllowed($T,
    $post + [lcCsrfGuard::TOKEN_HEADER_ENV => $token], 'm', 'a', [], [], $s));
lc_assert_same('token: wrong value refused', false, lcCsrfGuard::isAllowed($T, $post, 'm', 'a', [], [], $s, str_repeat('0', 64)));
lc_assert_same('token: missing refused', false, lcCsrfGuard::isAllowed($T, $post, 'm', 'a', [], [], $s));
lc_assert_same('token: right token but cross-site refused', false, lcCsrfGuard::isAllowed($T,
    $post + ['HTTP_SEC_FETCH_SITE' => 'cross-site'], 'm', 'a', [], [], $s, $token));
lc_assert_same('token: XHR passes without it', true, lcCsrfGuard::isAllowed($T,
    $post + ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest'], 'm', 'a', [], [], $s));
lc_assert_same('token: isValidToken never creates one', false, lcCsrfGuard::isValidToken(new lcTestCsrfStorage(), 'abc'));
