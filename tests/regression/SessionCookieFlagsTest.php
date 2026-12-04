<?php
/**
 * storage.cookie_secure: auto makes the session cookie Secure exactly when the request came over https, as the web
 * server says (HTTPS / REDIRECT_HTTPS; X-Forwarded-Proto is not believed here). One setting for https sites and
 * plain-http development. true / false and the other flags are as before.
 */

lc_assert_same('auto, HTTPS=on: secure', '1', lcSessionStorage::sessionFlagValue('cookie_secure', 'auto', ['HTTPS' => 'on']));
lc_assert_same('auto, plain http: not secure', '0', lcSessionStorage::sessionFlagValue('cookie_secure', 'auto', []));
lc_assert_same('auto, HTTPS=off: not secure', '0', lcSessionStorage::sessionFlagValue('cookie_secure', 'auto', ['HTTPS' => 'off']));
lc_assert_same('auto: a forwarded proto alone does not count', '0', lcSessionStorage::sessionFlagValue('cookie_secure', 'auto',
    ['HTTP_X_FORWARDED_PROTO' => 'https', 'REMOTE_ADDR' => '127.0.0.1']));
lc_assert_same('true', '1', lcSessionStorage::sessionFlagValue('cookie_secure', true, []));
lc_assert_same('false', '0', lcSessionStorage::sessionFlagValue('cookie_secure', false, ['HTTPS' => 'on']));
lc_assert_same('httponly true', '1', lcSessionStorage::sessionFlagValue('cookie_httponly', true, []));
lc_assert_same('auto means nothing for other flags: on', '1', lcSessionStorage::sessionFlagValue('cookie_httponly', 'auto', []));
