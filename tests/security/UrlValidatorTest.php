<?php
/**
 * lcUrlValidator is anchored at both ends: "javascript:...//host" and values with a trailing newline do
 * not pass (the pattern was not anchored at the start).
 */

require_once ROOT . DS . "source" . DS . "libs" . DS . "validators" . DS . "lcValidatorDeprecations.class.php";

$v = (new ReflectionClass('lcUrlValidator'))->newInstanceWithoutConstructor();

foreach (['http://example.com', 'https://example.com/path/to?x=1&y=2', 'example.com', 'ftp://files.example.org/a.zip'] as $ok) {
    lc_assert_true("valid: $ok", (bool)$v->validate($ok));
}

foreach (['javascript:alert(1)//example.com', 'javascript:alert(document.cookie)//x.com/', "http://example.com\n",
             'data:text/html,<script>alert(1)</script>//a.com', '"><script>//example.com', 'not a url'] as $bad) {
    lc_assert_true('invalid: ' . json_encode($bad), !$v->validate($bad));
}

lc_assert_true('not a string: invalid', !$v->validate(['http://example.com']));
