<?php
/**
 * Small utility fixes ported to 1.5.x.
 */

// lcStrings::unhtmlentities() used the /e modifier, removed in PHP 7, and always returned null
lc_assert_same('unhtmlentities: named entities', 'Tom & "Jerry" <b>', lcStrings::unhtmlentities('Tom &amp; &quot;Jerry&quot; &lt;b&gt;'));
lc_assert_same('unhtmlentities: numeric and quote entities', "O'Brien é", lcStrings::unhtmlentities('O&#039;Brien &#233;'));
lc_assert_same('unhtmlentities: null', '', lcStrings::unhtmlentities(null));

// lcPageIterateCounter::getStats() threw on page 0 instead of treating it as page 1
$stats = lcPageIterateCounter::getStats(25, 10, 0);
$first = lcPageIterateCounter::getStats(25, 10, 1);
lc_assert_same('getStats: page 0 is page 1', $first, $stats);
