<?php
/**
 * lcStrings::randomString() comes from random_int(): it no longer reseeds mt_rand() (mt_srand(microtime))
 * for the whole process, so the mt_rand() sequence after it is not reset and the output is not predictable
 * from the time.
 */

mt_srand(12345);
$expected = [mt_rand(), mt_rand()];
mt_srand(12345);
$first = mt_rand();
lcStrings::randomString(16);
lc_assert_same('mt_rand() sequence not reseeded by randomString()', $expected[1], mt_rand());

$a = lcStrings::randomString(32);
lc_assert_true('32 alphanumeric characters', (bool)preg_match('/^[a-zA-Z0-9]{32}$/', $a));
lc_assert_true('readable alphabet only', (bool)preg_match('/^[abcdefghmnprstuvwz23457ABCDEFGHMNPRSTUVWYZ]{40}$/', lcStrings::randomString(40, true)));
lc_assert_true('two calls differ', $a !== lcStrings::randomString(32));
lc_assert_same('length 0: empty', '', lcStrings::randomString(0));
