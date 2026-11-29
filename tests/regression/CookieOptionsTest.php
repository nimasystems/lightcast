<?php
/**
 * lcCookie HttpOnly and SameSite, and the setcookie() options lcWebResponse builds from a cookie.
 * Defaults are unchanged: not secure, not HttpOnly, no SameSite attribute.
 */

$c = new lcCookie('a', 'b');
lc_assert_same('defaults', ['expires' => 0, 'path' => '/', 'domain' => '', 'secure' => false, 'httponly' => false],
    lcWebResponse::getCookieOptions($c));

$c = new lcCookie('sid', 'x', '/app', 'example.com', 1700000000, true, true, 'lax');
lc_assert_same('all attributes', ['expires' => 1700000000, 'path' => '/app', 'domain' => 'example.com', 'secure' => true,
    'httponly' => true, 'samesite' => 'Lax'], lcWebResponse::getCookieOptions($c));

$c->setSameSite('');
lc_assert_true('empty SameSite sends no attribute', !array_key_exists('samesite', lcWebResponse::getCookieOptions($c)));

$threw = false;
try {
    $c->setSameSite('sometimes');
} catch (lcInvalidArgumentException $e) {
    $threw = true;
}
lc_assert_true('invalid SameSite throws', $threw);
