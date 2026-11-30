<?php
/**
 * HTTPS detection: HTTPS=off (IIS) is plain HTTP, and X-Forwarded-Proto counts only from a trusted proxy.
 * Before, any client could send X-Forwarded-Proto: https, and HTTPS=off counted as HTTPS.
 */

$trusted = ['127.0.0.1/32', '10.0.0.0/8'];

lc_assert_same('HTTPS=on', true, lcWebRequest::isHttpsEnv(['HTTPS' => 'on'], $trusted));
lc_assert_same('HTTPS=1', true, lcWebRequest::isHttpsEnv(['HTTPS' => '1'], $trusted));
lc_assert_same('HTTPS=off (IIS): http', false, lcWebRequest::isHttpsEnv(['HTTPS' => 'off'], $trusted));
lc_assert_same('nothing: http', false, lcWebRequest::isHttpsEnv([], $trusted));
lc_assert_same('X-Forwarded-Proto from a trusted proxy: https', true,
    lcWebRequest::isHttpsEnv(['HTTP_X_FORWARDED_PROTO' => 'https', 'REMOTE_ADDR_REAL' => '10.1.2.3'], $trusted));
lc_assert_same('X-Forwarded-Proto from anyone else: ignored', false,
    lcWebRequest::isHttpsEnv(['HTTP_X_FORWARDED_PROTO' => 'https', 'REMOTE_ADDR_REAL' => '203.0.113.9'], $trusted));
lc_assert_same('X-Forwarded-Proto, no trusted proxies: ignored', false,
    lcWebRequest::isHttpsEnv(['HTTP_X_FORWARDED_PROTO' => 'https', 'REMOTE_ADDR_REAL' => '10.1.2.3'], []));
