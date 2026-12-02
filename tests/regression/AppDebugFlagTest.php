<?php
/**
 * APP_DEBUG is read as a boolean. Before, any non-empty value turned DO_DEBUG on, so APP_DEBUG="false" (as
 * env files write it) ran production with debug output: traces, paths and raw exception messages in responses.
 */

foreach (['1', 'true', 'TRUE', 'on', 'yes', ' true ', true] as $on) {
    lc_assert_same('on: ' . var_export($on, true), true, lcApplicationConfiguration::isEnvFlagOn($on));
}

foreach (['0', 'false', 'FALSE', 'off', 'no', '', ' ', null, false, 'garbage'] as $off) {
    lc_assert_same('off: ' . var_export($off, true), false, lcApplicationConfiguration::isEnvFlagOn($off));
}
