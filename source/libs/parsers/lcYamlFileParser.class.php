<?php
/*
 * Lightcast - A PHP MVC Framework
 * Copyright (C) 2005 Nimasystems Ltd
 *
 * This program is NOT free software; you cannot redistribute and/or modify
 * it's sources under any circumstances without the explicit knowledge and
 * agreement of the rightful owner of the software - Nimasystems Ltd.
 *
 * This program is distributed WITHOUT ANY WARRANTY; without even the
 * implied warranty of MERCHANTABILITY or FITNESS FOR A PARTICULAR
 * PURPOSE.  See the LICENSE.txt file for more information.
 *
 * You should have received a copy of LICENSE.txt file along with this
 * program; if not, write to:
 * NIMASYSTEMS LTD
 * Plovdiv, Bulgaria
 * ZIP Code: 4000
 * Address: 95 "Kapitan Raycho" Str.
 * E-Mail: info@nimasystems.com
 */

class lcYamlFileParser extends lcFileParser
{
    const DEFAULT_EXT = '.yml';
    const INDENT_VALUE = 2;
    const WORD_WRAP_VALUE = 0;

    /**
     * Replaces the text placeholders (e.g. `{{app_dir}}`) in the raw YAML. `env(NAME)` placeholders are
     * not touched here: they are resolved after parsing, by resolveEnvVars().
     *
     * @param string $content
     * @param array $vars
     * @return string
     */
    protected function parseConfigVars(string $content, array $vars): string
    {
        if ($vars) {
            foreach ($vars as $key => $value) {
                if (self::isEnvPlaceholder($key)) {
                    continue;
                }

                $content = str_replace($key, $value, $content);
            }
        }

        return $content;
    }

    private static function isEnvPlaceholder($key): bool
    {
        return strncmp((string)$key, 'env(', 4) === 0;
    }

    /**
     * Resolves `env(NAME)` placeholders in parsed YAML data.
     *
     * Substituting the raw text before parsing (the old way) let a value with YAML syntax in it (`: `,
     * ` #`, quotes, newlines) corrupt the file, and left an unset variable as the literal string
     * `env(NAME)`, which is truthy.
     *
     * - A value that is only `env(NAME)` gets the variable typed like a YAML scalar: true/false/yes/no/
     *   on/off, null/~, numbers, and `[...]` / `{...}` flow collections. Any other text stays a string,
     *   exactly as set. An unset variable gives null.
     * - `env(NAME)` inside a longer string is replaced with the raw text; an unset variable gives ''.
     *
     * @param mixed $data Parsed data.
     * @param array $vars Config vars; the `env(NAME)` keys are used.
     * @return mixed
     */
    public static function resolveEnvVars($data, array $vars)
    {
        if (is_array($data)) {
            foreach ($data as $key => $value) {
                $data[$key] = self::resolveEnvVars($value, $vars);
                unset($key, $value);
            }

            return $data;
        }

        if (!is_string($data) || strpos($data, 'env(') === false) {
            return $data;
        }

        if (preg_match('/^\s*(env\([^()\s]+\))\s*$/', $data, $m)) {
            return array_key_exists($m[1], $vars) ? self::typedEnvValue($vars[$m[1]]) : null;
        }

        return preg_replace_callback('/env\([^()\s]+\)/', function ($m) use ($vars) {
            return array_key_exists($m[0], $vars) ? (string)$vars[$m[0]] : '';
        }, $data);
    }

    private static function typedEnvValue($value)
    {
        if (!is_string($value)) {
            return $value;
        }

        $trimmed = trim($value);

        if ($trimmed === '') {
            return null;
        }

        $is_scalar_word = (bool)preg_match('/^(true|false|yes|no|on|off|null|~)$/i', $trimmed);
        $is_flow_collection = ($trimmed[0] === '[' && substr($trimmed, -1) === ']') ||
            ($trimmed[0] === '{' && substr($trimmed, -1) === '}');

        if (($is_scalar_word || is_numeric($trimmed) || $is_flow_collection) && function_exists('yaml_parse')) {
            $parsed = @yaml_parse($trimmed);

            if ($parsed !== false || strtolower($trimmed) === 'false' || strtolower($trimmed) === 'no' ||
                strtolower($trimmed) === 'off') {
                return $parsed;
            }
        }

        return $value;
    }

    public function parse(?array $options = null)
    {
        $filename = $this->filename;

        try {
            require_once(ROOT . DS . 'source' . DS . '3rdparty' . DS . 'spyc' . DS . DS . 'spyc.php');

            $config_vars = isset($options['config_vars']) ? (array)$options['config_vars'] : [];

            // syck / yaml are MUCH FASTER!
            if (function_exists('yaml_parse')) {
                $contents = @file_get_contents($filename);

                if (!$contents) {
                    return false;
                }

                $contents = $this->parseConfigVars($contents, $config_vars);

                $data = yaml_parse($contents);
            } else if (function_exists('syck_load')) {
                $contents = @file_get_contents($filename);

                if (!$contents) {
                    return false;
                }

                $data = syck_load($contents);
            } else if (class_exists('Spyc')) {
                // manually load the configuration and parse it
                // Spyc does not strictly adhere to YAML 1.1 so if there is no
                // space
                // before array members it messes them up - so we add them
                // ourselves!
                $data = @file_get_contents($filename);

                $data = $this->parseConfigVars($data, $config_vars);

                $data = $data ? $this->fixSpycContent($data) : null;
                $data = $data ? Spyc::YAMLLoadString($data) : null;
            } else {
                throw new lcSystemException('No YAML parser available');
            }

            return self::resolveEnvVars($data, $config_vars);
        } catch (Exception $e) {
            throw new lcSystemException('Could not parse config file (' . $filename . '): ' . $e->getMessage());
        }
    }

    private function fixSpycContent($yaml_content): string
    {
        // iterate thru string
        $final = '';
        $lines = explode("\n", $yaml_content);

        foreach ($lines as $line) {
            // check for dash...
            $trim = ltrim($line);
            if (substr($trim, 0, 1) === '-') {
                // bump space
                $line = '  ' . $line;
            }

            // add back to string
            $final .= $line . "\n";
        }

        // return
        return $final;
    }

    public function writeData($data, ?array $options = null): bool
    {
        $filename = $this->filename;
        $data = is_array($data) ? $data : null;

        $indent = isset($options['indent']) ? $options['indent'] : self::INDENT_VALUE;
        $word_wrap = isset($options['word_wrap']) ? $options['word_wrap'] : self::WORD_WRAP_VALUE;

        try {
            try {
                // trim all values to fix non-visual empty spaces which may cause
                // problems later
                if ($data && !array_walk_recursive($data, [
                        $this,
                        'trimYamlValue',
                    ])
                ) {
                    throw new lcSystemException('Could not walk YAML configuration');
                }

                // syck / yaml are MUCH FASTER!
                if (function_exists('yaml_emit')) {
                    $data = yaml_emit($data);
                } else if (function_exists('syck_dump')) {
                    $data = syck_dump($data);
                } else if (class_exists('Spyc')) {
                    $data = Spyc::YAMLDump($data, $indent, $word_wrap);
                } else {
                    throw new lcSystemException('YAML Parser missing');
                }
            } catch (Exception $ee) {
                throw new lcSystemException('YAML Dump error: ' . $ee->getMessage(), $ee->getCode(), $ee);
            }

            return lcFiles::putFile($filename, $data);
        } catch (Exception $e) {
            throw new lcSystemException('Error while trying to save data to config file (' . $filename . '): ' . $e->getMessage(), $e->getCode(), $e);
        }
    }

    protected function trimYamlValue($val)
    {
        if (is_array($val)) {
            return $val;
        }

        $val = trim($val);

        return $val;
    }
}
