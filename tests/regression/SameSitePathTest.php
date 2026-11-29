<?php
/**
 * lcWebRequest::toSameSitePath(): a client-supplied redirect target reduced to a same-site path, or null
 * (no open redirects).
 */

$h = 'admin.example.com';
lc_assert_same('path kept', '/members?page=2', lcWebRequest::toSameSitePath('/members?page=2', $h));
lc_assert_same('protocol-relative refused', null, lcWebRequest::toSameSitePath('//evil.example/x', $h));
lc_assert_same('backslash trick refused', null, lcWebRequest::toSameSitePath('/\\evil.example', $h));
lc_assert_same('other host refused', null, lcWebRequest::toSameSitePath('https://evil.example/login', $h));
lc_assert_same('same host: reduced to the path', '/dash?x=1', lcWebRequest::toSameSitePath('https://admin.example.com/dash?x=1', $h));
lc_assert_same('same host with a port', '/dash', lcWebRequest::toSameSitePath('https://admin.example.com:8443/dash', 'admin.example.com:8443'));
lc_assert_same('javascript: refused', null, lcWebRequest::toSameSitePath('javascript:alert(1)', $h));
lc_assert_same('userinfo trick refused', null, lcWebRequest::toSameSitePath('https://admin.example.com@evil.example/', $h));
lc_assert_same('array refused', null, lcWebRequest::toSameSitePath(['/x'], $h));
lc_assert_same('control characters refused', null, lcWebRequest::toSameSitePath("/x\r\nLocation: //evil", $h));
lc_assert_same('same host, protocol-relative path refused', null, lcWebRequest::toSameSitePath('https://admin.example.com//evil.example/x', $h));
lc_assert_same('same host, backslash path refused', null, lcWebRequest::toSameSitePath('https://admin.example.com/\\evil.example', $h));
