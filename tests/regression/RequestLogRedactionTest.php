<?php
/**
 * lcLogRedactor: lcFileLoggerNG's per-request dump without secrets (passwords, cookies, tokens).
 */

$M = lcLogRedactor::MASK;

lc_assert_same('password parameter masked, others kept', "username=ann, password=$M",
    lcLogRedactor::formatCollection(['username' => 'ann', 'password' => 'hunter2']));
lc_assert_same('nested key masked', 'member=' . lcLogRedactor::oneLine(var_export(['name' => 'ann', 'pass' => $M], true)),
    lcLogRedactor::formatCollection(['member' => ['name' => 'ann', 'pass' => 'hunter2']]));
lc_assert_same('JSON value: sensitive key masked', 'data={"user":"ann","password":"' . $M . '"}',
    lcLogRedactor::formatCollection(['data' => '{"user":"ann","password":"hunter2"}']));
lc_assert_same('form-encoded value: sensitive pair masked', "__postData=username=ann&password=$M&x=1",
    lcLogRedactor::formatCollection(['__postData' => 'username=ann&password=hunter2&x=1']));
lc_assert_true('double URL-encoded assignment: masked whole',
    strpos(lcLogRedactor::formatCollection(['q' => 'a%253Dpassword%253Dhunter2']), 'hunter2') === false);
lc_assert_same('32+ hex run masked in any value', "ref=$M",
    lcLogRedactor::formatCollection(['ref' => str_repeat('ab12', 10)]));
lc_assert_same('line breaks escaped', 'note=a\\nInjected: line',
    lcLogRedactor::formatCollection(['note' => "a\nInjected: line"]));

lc_assert_same('Bearer header', "Authorization: Bearer $M", lcLogRedactor::redactHeaderLine('Authorization: Bearer abc.def'));
lc_assert_same('Cookie header keeps names only', "Cookie: PHPSESSID=$M; lang=$M",
    lcLogRedactor::redactHeaderLine('Cookie: PHPSESSID=s3cr3t; lang=en'));
lc_assert_same('API key header', "X-Api-Key: $M", lcLogRedactor::redactHeaderLine('X-Api-Key: k'));
lc_assert_same('ordinary header kept', 'Accept: text/html', lcLogRedactor::redactHeaderLine('Accept: text/html'));
lc_assert_same('OAuth header: allow-listed fields kept, token referenced, signature masked',
    'OAuth oauth_consumer_key="ck", oauth_token="ref:' . substr(hash('sha256', 'tk'), 0, 8) . '", oauth_signature="' . $M . '"',
    lcLogRedactor::redactAuthorization('OAuth oauth_consumer_key="ck", oauth_token="tk", oauth_signature="sig"'));
lc_assert_same('OAuth header that does not parse: masked whole', "OAuth $M",
    lcLogRedactor::redactAuthorization('OAuth oauth_token="tk" garbage'));

lc_assert_same('URL: sensitive query value masked', "GET /reset?token=$M&page=2",
    lcLogRedactor::redactUrlish('GET /reset?token=abc&page=2'));
lc_assert_same('URL: path token masked', "/activate/$M", lcLogRedactor::redactUrlish('/activate/' . str_repeat('f', 40)));

// added after review: more key words, every header scrubbed for URL tokens, JWTs
lc_assert_same('session-like keys masked', "sid=$M, remember_me=$M, credentials=$M, reset_code=$M",
    lcLogRedactor::formatCollection(['sid' => 'a', 'remember_me' => 'b', 'credentials' => 'c', 'reset_code' => 'd']));
lc_assert_same('author and zip_code are not secrets', 'author=ann, zip_code=4000',
    lcLogRedactor::formatCollection(['author' => 'ann', 'zip_code' => '4000']));
lc_assert_same('URL-carrying header scrubbed', "X-Original-URL: /reset?token=$M",
    lcLogRedactor::redactHeaderLine('X-Original-URL: /reset?token=abc'));
lc_assert_same('access key header masked', "X-Access-Key: $M", lcLogRedactor::redactHeaderLine('X-Access-Key: k'));
lc_assert_same('JWT in a value masked', "next=/cb?x=$M",
    lcLogRedactor::formatCollection(['next' => '/cb?x=eyJhbGciOiJIUzI1NiJ9.eyJzdWIiOiIxIn0.c2ln']));
