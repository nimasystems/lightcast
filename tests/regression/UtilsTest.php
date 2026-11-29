<?php
/**
 * Small utility fixes on the 2.0 line.
 */

// lcStrings::unhtmlentities() passed the match array to chr(): TypeError on PHP 8, entity dropped on 7.4
lc_assert_same('unhtmlentities: named entities', 'Tom & "Jerry" <b>', lcStrings::unhtmlentities('Tom &amp; &quot;Jerry&quot; &lt;b&gt;'));
lc_assert_same('unhtmlentities: numeric and quote entities', "O'Brien é", lcStrings::unhtmlentities('O&#039;Brien &#233;'));
lc_assert_same('unhtmlentities: null', '', lcStrings::unhtmlentities(null));

// lcSys::getTmpDir() fell back to /var (not writable, not a temp dir) when no TMPDIR is set
$saved = getenv('TMPDIR');
putenv('TMPDIR');
unset($_ENV['TMPDIR']);
lc_assert_same('getTmpDir() without TMPDIR', '/tmp', lcSys::getTmpDir());
if ($saved !== false) {
    putenv('TMPDIR=' . $saved);
}
