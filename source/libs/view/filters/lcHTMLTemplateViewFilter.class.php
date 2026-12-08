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

class lcHTMLTemplateViewFilter extends lcViewFilter
{
    protected $debug;

    /** @var lcHTMLTemplateView */
    protected $view;

    protected function getShouldApplyFilter()
    {
        // we support only lcHTMLTemplateView
        if (!($this->view instanceof lcHTMLTemplateView)) {
            return false;
        }

        return true;
    }

    protected function applyFilter($content, $content_type = null)
    {
        // we support only text/html
        if ($content_type != 'text/html') {
            return $content;
        }

        $this->debug = $this->view->getViewDebuggingEnabled();

        // compile deep
        $params = $this->view->getParams();
        $content = $this->parseNodeTemplate($params, $content);
        $content = $this->postCompile($content);

        // braces are restored now (this filter's own passes are done; later filters such as i18n see the
        // values as before). `<!--` is restored by lcHTMLTemplateView after it has looked for partials and
        // fragments; other views get it back here.
        $content = self::restoreValues($content, !($this->view instanceof lcHTMLTemplateView));

        return $content;
    }

    protected function parseNodeTemplate(lcIterateParamHolder $params, $data)
    {
        return $this->parseNodeComplete($data, $params);
    }

    protected function parseNodeComplete($template, lcIterateParamHolder $holder)
    {
        $replacement_policy = $holder->getReplacementPolicy();

        switch ($replacement_policy) {
            case lcIterateParamHolder::REPLACE_DEEP:
            {
                $template = $this->parseTemplateCycle($holder, $template);
                $template = $this->parseSubnodesCycle($holder, $template);

                break;
            }
            case lcIterateParamHolder::REPLACE_LEVEL:
            {
                $template = $this->parseSubnodesCycle($holder, $template);
                $template = $this->parseTemplateCycle($holder, $template);

                break;
            }
        }

        // clear template
        $template = $this->clearHtmlNode($template);

        return $template;
    }

    protected function parseTemplateCycle(lcIterateParamHolder $holder, $template)
    {
        // parse repeats
        $repeats = $holder->getRepeats();

        if ($repeats && count($repeats)) {
            $out_repeat = '';
            $parses = [];

            foreach ($repeats as $repeat) {
                $node_name = $repeat->getNodeName();

                $tmp_tem = $this->getHtmlNode($node_name, $template);

                if (!$tmp_tem) {
                    continue;
                }

                $original = $tmp_tem;

                // top level params
                $tmp_tem = $this->parseNodeComplete($tmp_tem, $repeat);

                $repeat->clear();

                $parses[$node_name][] = $tmp_tem;

                unset($original, $tmp_tem, $repeat, $node_name);
            }

            unset($repeats);

            $un = array_unique(array_keys($parses));

            foreach ($un as $template_name1) {
                $out = '';

                foreach ($parses as $name => $parsed) {
                    if ($template_name1 != $name) {
                        continue;
                    }

                    $out .= implode('', $parsed);

                    unset($name, $parsed);
                }

                $template = $this->insertHtmlNode($template_name1, $template, $out);

                unset($out, $template_name1);
            }

            unset($parses, $tmp_tem, $out_repeat, $un);
        }

        $template = $this->parseTemplate($template, $holder);

        unset($repeats);

        return $template;
    }

    protected function getHtmlNode($getwhat, $getfrom)
    {
        $getfrom = str_replace("\n", '[---n---]', $getfrom);

        $conditions = "/<!--\s*BEGIN\s*" . preg_quote($getwhat) . "\s*-->(.*)<!--\s*END\s*" . preg_quote($getwhat) . "\s*-->/";

        preg_match($conditions, $getfrom, $matches);

        if (!$matches) {
            return false;
        }

        $matches[1] = str_replace('[---n---]', "\n", $matches[1]);

        unset($getfrom);

        return $matches[1];
    }

    protected function insertHtmlNode($insertwhere, $ret, $content = null, $noinsert_ifempty = false)
    {
        if ((strlen($content) < 1) && (!$noinsert_ifempty)) {
            $content = $this->insertHtmlNode($insertwhere, $ret);
        }

        $ret = str_replace("\n", '[---n---]', $ret);
        $condition = "/<!--\s*BEGIN\s*" . preg_quote($insertwhere) . "\s*-->.*<!--\s*END\s*" . preg_quote($insertwhere) . "\s*-->/";
        // the content is literal text, not a replacement pattern (`$0`, `\\1` in values were interpreted)
        $ret = preg_replace($condition, addcslashes((string)$content, '\\$'), $ret);
        $ret = str_replace('[---n---]', "\n", $ret);

        return $ret;
    }

    protected function parseTemplate($template, lcIterateParamHolder $node)
    {
        $tmp_node_params1 = $node->getParams();

        // parse node params
        // do not count on the number of params in $node_params
        // there may be other automatic params in the code as well!
        // we must parse it always!

        $self = $this;
        $tmp_node_params = $tmp_node_params1;
        $template = preg_replace_callback(["/{{(.*?)}}/i", "/{[\$]([\w\d\s.:]+)}/i"], function ($m) use ($self, $tmp_node_params) {
            return $m && isset($m[0]) && isset($m[1]) ? $self->parseParam($m[0], $m[1], $tmp_node_params) : null;
        }, $template);

        $tmp_node_params1 = null;

        return $template;
    }

    /**
     * HTML-escapes a template value for element content and quoted attributes.
     *
     * @param mixed $value Scalar value to escape.
     * @return string The escaped value (ENT_QUOTES | ENT_SUBSTITUTE, UTF-8).
     */
    public static function escapeHtml($value)
    {
        return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    /** Marks a protected character in a substituted value (removed from values first, so it cannot be forged). */
    const VALUE_MARK = "\x02";

    /**
     * Protects a substituted value from being read as template code later.
     *
     * Repeat blocks and subnodes are filled in and then the enclosing template is parsed again, and the view
     * looks for PARTIAL/FRAGMENT directives in the filtered output. A value (escaped or not) containing
     * `{{...}}`, `{$...}` or `<!-- PARTIAL/FRAGMENT -->` was therefore executed: a stored comment could read
     * config and env secrets, reach the eval() behind `:config`, or include files. `{`, `}` and `<!--` in values
     * become markers here; applyFilter() restores the braces when its own passes are done, and
     * lcHTMLTemplateView::didApplyFilters() restores `<!--` after it has looked for partials and fragments.
     *
     * @param mixed $value
     * @return mixed
     */
    public static function protectValue($value)
    {
        if ($value === null || is_array($value) || is_object($value)) {
            return $value;
        }

        // the marker characters (and lcHTMLTemplateView's directive placeholder mark) cannot come from a value
        $value = str_replace([self::VALUE_MARK, "\x03"], '', (string)$value);

        return strtr($value, [
            '<!--' => self::VALUE_MARK . 'C',
            '{' => self::VALUE_MARK . 'L',
            '}' => self::VALUE_MARK . 'R',
        ]);
    }

    /**
     * Restores the characters protectValue() marked.
     *
     * @param string|null $content
     * @param bool $comments Also restore `<!--` (only once PARTIAL/FRAGMENT directives have been looked for).
     * @return string|null
     */
    public static function restoreValues($content, $comments = true)
    {
        if ($content === null || strpos((string)$content, self::VALUE_MARK) === false) {
            return $content;
        }

        $map = [
            self::VALUE_MARK . 'L' => '{',
            self::VALUE_MARK . 'R' => '}',
        ];

        if ($comments) {
            $map[self::VALUE_MARK . 'C'] = '<!--';
        }

        return strtr((string)$content, $map);
    }

    /**
     * @param $query
     * @param $param
     * @param array|null $all_params
     * @return bool|mixed|null|string
     * @warning Leave as public for PHP 5.3x compatibility (some methods are calling from lambdas below)
     */
    public function parseParam($query, $param, ?array $all_params = null)
    {
        $p = explode(':', $param);

        $param_default = '{$' . $param . '}';

        assert(isset($p[0]));

        $param_one = $p[0];
        $param_two = isset($p[1]) ? (string)$p[1] : null;

        $is_var = $param_one && lcStrings::startsWith($query, '{$');

        // normal / asis
        if (!$param_two || $param_two == 'asis') {
            if (!$is_var) {
                return self::protectValue($param_one);
            } else if (isset($all_params[$param_one])) {
                $param_one_set = isset($all_params[$param_one]) ? $all_params[$param_one] : null;
                $val = null;

                if (!is_array($param_one_set)) {
                    // ENT_QUOTES so a value can never close a single-quoted attribute either,
                    // ENT_SUBSTITUTE so invalid UTF-8 degrades to U+FFFD instead of silently
                    // blanking the whole value (security audit 2026-08-14, V1.2.1, F057/F067)
                    $val = !$param_two ? self::escapeHtml($param_one_set) : $param_one_set;
                    $val = $this->debug ? '{' . $val . '}' : $val;
                }

                return self::protectValue($val);
            } else {
                return $param_default;
            }
        } else if ($param_two) {
            // check with a custom modifier method
            if ($is_var) {
                $internal_value = isset($all_params[$param_one]) ? $all_params[$param_one] : null;
            } else {
                $internal_value = $param_one;
            }

            $value = $this->parsedParamValue($param_one, $param_two, $internal_value);
            $value = $this->debug ? '{' . $value . '}' : $value;

            return self::protectValue($value);
        }

        $param_default = $this->debug ? '{' . $param_default . '}' : $param_default;

        return $param_default;
    }

    /** @var pCore */
    private $pcore;

    public function parsedParamValue($name, $category, $default_value = null)
    {
        $ret = $default_value;

        // custom categories - which are handled by this class
        if ($category == 'keylink') {
            if ($ret) {
                $ret = lcStrings::keyLink($ret);
                return $ret;
            }
        } else if ($category == 'res-img') {
            if ($ret) {
                if (!$this->pcore) {
                    $this->pcore = lcApp::getInstance()->getPlugin('Core');
                }

                return $this->pcore->getImageResourceUrl($default_value);
            }
        } else if ($category == 'seopath') {
            if ($ret) {
                $ret = preg_replace('/\s{2,}/', '', $ret);
                $ret = preg_replace('/\s{1,}/', '-', $ret);
                $ret = str_replace('/', '_', $ret);
                return $ret;
            }
        } else if ($category == 'sp') {
            if ($ret) {
                $ret = self::escapeHtml($ret);
                return $ret;
            }
        } else if ($category == 'js') {
            // {$var:js} - the value escaped for use inside a quoted JavaScript string literal
            // ('{$var:js}' or "{$var:js}"), in a <script> block or an inline event handler.
            // Unlike the default HTML escaping, it cannot be decoded back into a quote by the
            // HTML parser before the JS parser sees it. Security audit 2026-08-14, F057/F067.
            return lcStrings::escapeJsString($ret);
        } else if ($category == '*') {
            return '*';
        } else if ($category == 'urlencode' || $category == 'encode') {
            return urlencode($name);
        } else if ($category == 'urldecode' || $category == 'decode') {
            return urldecode($name);
        } else if ($category == 'env') {
            /** @var lcWebRequest $request */
            $request = $this->view->getController()->getRequest();
            $env = $request->getEnv();
            $value = strtoupper($name);
            // escaped: environment values (and HTTP_* request headers among them) are never markup
            $ret = isset($env[$value]) ? self::escapeHtml((string)$env[$value]) : null;
            return $ret;
        } else if ($category == 'config') {
            $config = $this->configuration;
            return $config[$name];
        } else if ($category == 'controller') {
            $ctrl = $this->view->getController();

            if ($ctrl && ($ctrl instanceof iKeyValueProvider)) {
                $ret = $ctrl->getValueForKey($name);
                return $ret;
            }
        } else {
            // try to fetch from loaders - through the view's controller
            /** @var lcWebController $controller */
            $controller = $this->view->getController();

            $loaders = [
                'request' => $controller->getRequest(),
                'response' => $controller->getResponse(),
                'routing' => $controller->getRouting(),
                'database_manager' => $controller->getDatabaseManager(),
                'storage' => $controller->getStorage(),
                'data_storage' => $controller->getDataStorage(),
                'cache' => $controller->getCache(),
                'mailer' => $controller->getMailer(),
            ];

            $loader = isset($loaders[$category]) ? $loaders[$category] : null;

            if ($loader && ($loader instanceof iKeyValueProvider)) {
                $ret = $loader->getValueForKey($name);
            }

            return $ret;
        }

        return null;
    }

    /*
     * Keep public for PHP 5.3 compatibility
     */

    protected function parseSubnodesCycle(lcIterateParamHolder $holder, $template)
    {
        // parse subnodes
        $subnodes = $holder->getNodes();

        if ($subnodes) {
            foreach ($subnodes as $subnode) {
                $node_name = $subnode->getNodeName();
                $tmp_tem = $this->getHtmlNode($node_name, $template);

                if (!$tmp_tem) {
                    continue;
                }

                $tmp_tem = $this->parseNodeComplete($tmp_tem, $subnode);

                $subnode->clear();

                $template = $this->insertHtmlNode($node_name, $template, $tmp_tem);

                unset($tmp_tem, $subnode, $node_name);
            }
        }

        // cleanup
        unset($subnodes);

        return $template;
    }

    protected function clearHtmlNode($text)
    {
        $text_prepared = str_replace("\n", '[---n---]', $text);

        preg_match_all("/<!--\s*BEGIN\s*(.*?)\s*-->/", $text_prepared, $matches);

        if (!$matches) {
            return $text;
        }

        $total_count = count($matches[1]);

        if (!$total_count) {
            return $text;
        }

        for ($i = 0; $i <= $total_count; $i++) {
            if (!isset($matches[1][$i])) {
                continue;
            }

            $conditions = "/<!--\s*BEGIN\s*" . preg_quote($matches[1][$i]) . " .*? END\s*" . preg_quote($matches[1][$i]) . "\s*-->/";
            $text_prepared = preg_replace($conditions, '', $text_prepared);
        }

        $text_prepared = str_replace('[---n---]', "\n", $text_prepared);

        return $text_prepared;
    }

    protected function postCompile($data)
    {
        // clear template
        $data = preg_replace("/{\\$(.*?)}/i", '', $data);
        $data = preg_replace("/{{(.*?)}}/i", '', $data);

        // clear empty lines
        // TODO: Test the speed of this!
        //$data = preg_replace("/(^[\r\n]*|[\r\n]+)[\s\t]*[\r\n]+/", "\n", $data);

        return $data;
    }
}
