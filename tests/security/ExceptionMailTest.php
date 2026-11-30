<?php
/**
 * Exception e-mails: no .env values from $_SERVER, request secrets masked, every value HTML-escaped. Before,
 * $_GET, $_POST and the whole $_SERVER (database password, app secrets, cookies, Authorization) were
 * printed raw into the HTML mail.
 */

$body = lcErrorHandler::buildExceptionMailBody([
    'application' => 'backend',
    'hostname' => 'admin.example.com',
    'client_ip' => '203.0.113.7',
    'type' => 'PDOException',
    'code' => 42,
    'domain' => 'generic',
    'file' => '/app/lib/x.php',
    'line' => 10,
    'message' => 'Bad <script>alert(1)</script> input',
    'cause' => null,
    'trace' => "#0 /app/lib/x.php(10): f('<b>')",
    'get' => ['q' => 'search<img src=x>', 'token' => 'gettoken123'],
    'post' => ['username' => 'ann', 'password' => 'Typed-Secret-1', 'member' => ['password1' => 'Nested-Secret-2']],
    'server' => ['DB_PASSWORD' => 'db-secret-3', 'APP_SECRET' => 'app-secret-4', 'DATABASE_URL' => 'mysql://u:url-secret-5@db/x',
        'HTTP_COOKIE' => 'PHPSESSID=cookie-secret-6', 'HTTP_AUTHORIZATION' => 'Bearer auth-secret-7',
        'REQUEST_URI' => '/members/reset?code=0123456789abcdef0123456789abcdef', 'HTTP_USER_AGENT' => 'Test<UA>', 'REQUEST_METHOD' => 'POST'],
    'request' => ['password' => 'Typed-Secret-1'],
    'debug_snapshot' => ['user' => ['password' => 'snapshot-secret-8']],
]);

foreach (['gettoken123', 'Typed-Secret-1', 'Nested-Secret-2', 'db-secret-3', 'app-secret-4', 'url-secret-5', 'cookie-secret-6',
             'auth-secret-7', '0123456789abcdef0123456789abcdef', 'snapshot-secret-8'] as $secret) {
    lc_assert_true("not in the mail: $secret", strpos($body, $secret) === false);
}

lc_assert_true('no raw HTML from the message, parameters or trace', strpos($body, '<script>') === false &&
    strpos($body, '<img src=x>') === false && strpos($body, "f('<b>')") === false && strpos($body, 'Test<UA>') === false);
lc_assert_true('escaped text kept', strpos($body, '&lt;script&gt;alert(1)&lt;/script&gt;') !== false);
lc_assert_true('allowed request data kept', strpos($body, 'REQUEST_METHOD') !== false && strpos($body, 'search&lt;img') !== false &&
    strpos($body, '[username] =&gt; ann') !== false);
