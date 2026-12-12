<?php /*
Version: 17.2.0

Copyright 2025 Lloyd Miles M. Bersabe

Licensed under the Apache License, Version 2.0 (the "License");
you may not use this file except in compliance with the License.
You may obtain a copy of the License at

    http://www.apache.org/licenses/LICENSE-2.0

Unless required by applicable law or agreed to in writing, software
distributed under the License is distributed on an "AS IS" BASIS,
WITHOUT WARRANTIES OR CONDITIONS OF ANY KIND, either express or implied.
See the License for the specific language governing permissions and
limitations under the License.
*/

define('APP_UNIT_LIST', 0);
define('APP_UNIT_PATH', 1);
define('APP_UNIT_FILE', 2);
define('APP_UNIT_LOAD', 3);
define('APP_UNIT_ARGS', 4);
define('APP_UNIT_ARGS_TYP', 0);
define('APP_UNIT_ARGS_TYP_UNIT', 0);
define('APP_UNIT_ARGS_TYP_DATA', 1);
define('APP_UNIT_ARGS_VAL', 1);
define('APP_UNIT_BASE', 5);
define('APP_UNIT_BIND', 6);
define('APP_UNIT_INST_CACHE', 7);
define('APP_ROUTE_HANDLER', '!');

while (ob_get_length() !== false) {
    ob_end_clean();
}

function d($var, $detailed = false, $limit = 8192) {
    if (php_sapi_name() !== 'cli' && !headers_sent()) {
        header('content-type: text/plain');
    }

    ob_start();
    $detailed ? var_dump($var) : print_r($var);
    $content = ob_get_contents();
    ob_end_clean();
    echo($content !== false && $limit > -1 && strlen($content) > $limit ? substr($content, 0, $limit) . "\n... [truncated]" : $content);
}

function dd($var, $detailed = false, $limit = 8192) {
    d($var, $detailed, $limit);
    die;
}

class Input {
    var $data = array();

    var $id = '';

    var $header = array();
    var $content = '';
    var $version = '1.1';

    var $method = '';
    var $route = '';
    var $match = '';
    var $query = array();
    var $frame = array();
    var $param = array();

    function init() {}
    function term() {}
    function call($eof = null) {}
}

class InputHttp extends Input {
    var $contentRead = false;

    function init() {
        $contentHeader = array('CONTENT_TYPE' => true, 'CONTENT_LENGTH' => true);

        foreach ($_SERVER as $key => $value) {
            if (substr($key, 0, 5) === 'HTTP_') {
                $this->header[str_replace('_', '-', strtolower(substr($key, 5)))] = $value;
            } elseif (isset($contentHeader[$key])) {
                $this->header[str_replace('_', '-', strtolower($key))] = $value;
            }
        }

        $this->id = isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : '127.0.0.1';
        $this->version = isset($_SERVER['SERVER_PROTOCOL']) ? substr($_SERVER['SERVER_PROTOCOL'], 5) : '1.1';
        $this->method = isset($_SERVER['REQUEST_METHOD']) ? $_SERVER['REQUEST_METHOD'] : '';
        $uri = isset($_SERVER['REQUEST_URI']) ? $_SERVER['REQUEST_URI'] : '';
        $route = ($pos = strpos($uri, '?')) !== false ? substr($uri, 0, $pos) : $uri;
        $this->route = substr($route, strspn($route, '/'));
        $this->query = $_GET + $_COOKIE;
        $this->frame = $_FILES + $_POST;
    }

    function call($eof = null) {
        if (!$this->contentRead && ($handle = fopen('php://input', 'rb'))) {
            $lines = '';

            while (($chunk = fread($handle, 8192)) !== false && $chunk !== '') {
                $lines .= $chunk;
            }

            fclose($handle);
            $this->content = $lines;
            $this->contentRead = true;
        }

        return $this->content;
    }
}

class InputCli extends Input {
    function init() {
        global $argc, $argv;

        $route = '';
        $query = array();

        for ($i = 1; $argc > $i; $i++) {
            $arg = $argv[$i];

            if (substr($arg, 0, 2) === '--') {
                $eq = strpos($arg, '=');

                if ($eq !== false) {
                    $query[] = urlencode(substr($arg, 2, $eq - 2)) . '=' . urlencode(substr($arg, $eq + 1));
                } else {
                    $query[] = urlencode(substr($arg, 2));
                }
            } elseif (substr($arg, 0, 1) !== '-') {
                $route .= '/' . rawurlencode($arg);
            }
        }

        $this->id = get_current_user();
        $queryStr = implode('&', $query);
        $this->route = substr($route, strspn($route, '/'));
        parse_str($queryStr, $this->query);
    }

    function call($eof = null) {
        if ($eof === null) {
            return ($line = fgets(STDIN)) !== false ? $line : '';
        }

        $lines = '';

        while (($line = fgets(STDIN)) !== false && substr($line, 0, strcspn($line, "\r\n")) !== $eof) {
            $lines .= $line;
        }

        return $lines;
    }
}

class Output {
    var $header = array();
    var $content = '';
    var $version = '1.1';

    var $code = 200;
    var $text = '';

    function init() {}
    function term() {}
    function call($content = '', $code = 200) {}
}

class OutputHttp extends Output {
    function call($content = '', $code = 200) {
        if (!headers_sent()) {
            if (isset($this->header['location']) && $code !== 201 && (300 > $code || $code > 399)) {
                $code = 302;
            }

            header('HTTP/' . $this->version . ' ' . $code . ' ' . $this->text);

            if (!isset($this->header['content-type'])) {
                $this->header['content-type'] = 'text/html';
            }

            foreach ($this->header as $key => $value) {
                if (is_array($value)) {
                    foreach ($value as $v) {
                        header($key . ': ' . $v, false);
                    }
                } else {
                    header($key . ': ' . $value);
                }
            }
        }

        echo($content);
        flush();
    }
}

class OutputCli extends Output {
    var $code = 0;

    function call($content = '', $code = 0) {
        fwrite($code === 0 ? STDOUT : STDERR, $content);
        flush();
    }
}

class App {
    var $self = '';
    var $version = '17.2.0';
    var $routes = array();
    var $unit = array();
    var $unitList = array();
    var $unitListIndex = 0;
    var $path = array();
    var $pathList = array();
    var $pathListIndex = 0;
    var $env = array(
        'sapi' => '',

        'dir' => array('root' => ''),
        'url' => array('route' => '/'),

        'error_templates' => array(),
        'error_reporting' => E_ALL,
        'error_log_file' => 'error.log',
        'error_max_length' => 4096,
        'error_display' => true,
        'error_logging' => false,

        'log_dir' => '',
        'log_dir_timestamp' => '',
        'log_size_limit_mb' => 5,
        'log_cleanup_interval_days' => 1,
        'log_retention_days' => 7,
        'log_max_files' => 10,
    );
    var $unitInstCache = array();
    var $unitLoadCache = array();

    // Application Setup

    function init() {
        $this->self = get_class($this);

        $this->env['sapi'] = php_sapi_name();
        $this->env['dir']['root'] = $this->pathToSlash(dirname(__FILE__)) . '/';
        $this->env['error_reporting'] = E_ALL & ~E_NOTICE & ~E_USER_NOTICE;

        foreach (array($this->self, 'Input', 'InputHttp', 'InputCli', 'Output', 'OutputHttp', 'OutputCli') as $unit) {
            if (!isset($this->unit[$unit])) {
                $this->unitAdd($unit);
            }
        }

        $this->unitSync();
        $this->unitSet($this->self, array('cache' => true));
        $this->unitInstCache[$this->self] = &$this;
    }

    function inst() {
        $obj = new $this->self;

        foreach (get_object_vars($this) as $k => $v) {
            $obj->$k = $v;
        }

        $obj->unitInstCache[$this->self] = &$obj;
        return $obj;
    }

    function term() {
        $this->unitInstCache = array();
    }

    // State Management

    function save($file) {
        $this->fileWrite($this->env['dir']['root'] . $file, serialize(array($this->routes, $this->unit, $this->unitList, $this->unitListIndex, $this->path, $this->pathList, $this->pathListIndex)));
    }

    function load($file) {
        if ($result = $this->fileRead($this->env['dir']['root'] . $file)) {
            list($this->routes, $this->unit, $this->unitList, $this->unitListIndex, $this->path, $this->pathList, $this->pathListIndex) = unserialize($result);
        }
    }

    // Error Management

    function errorHandler($errno, $errstr, $errfile, $errline) {
        $e = $this->error($errno, $errstr, $errfile, $errline, array('trace' => $this->env['error_display'] && function_exists('debug_backtrace') ? debug_backtrace() : array(), 'reporting' => error_reporting()) + (isset($this->env['handle_error_context']) ? $this->env['handle_error_context'] : array()));

        if (!$e) {
            return true;
        }

        while (ob_get_length() !== false) {
            ob_end_clean();
        }

        if ($this->env['sapi'] !== 'cli' && !headers_sent()) {
            header('HTTP/1.1 ' . $e['code']);

            foreach ($e['header'] as $key => $value) {
                if (is_array($value)) {
                    foreach ($value as $v) {
                        header($key . ': ' . $v, false);
                    }
                } else {
                    header($key . ': ' . $value);
                }
            }
        }

        if ($this->env['sapi'] === 'cli') {
            fwrite(STDERR, $e['content']);
        } else {
            echo($e['content']);
        }

        die($e['code'] > 255 ? 1 : $e['code']);
    }

    function error($errno, $errstr, $errfile, $errline, $errcontext = array()) {
        $code = 500;
        $parts = explode('|', $errstr, 2);

        if (is_numeric($parts[0])) {
            $code = (int) $parts[0];
            $errstr = $parts[1];
        }

        if ($this->env['sapi'] === 'cli' && $code > 255) {
            $code = 1;
        }

        if ($this->env['error_max_length'] > -1 && strlen($errstr) > $this->env['error_max_length']) {
            $errstr = substr($errstr, 0, $this->env['error_max_length']) . '...';
        }

        $error = '[php ' . $errno . '] [' . $this->env['sapi'] . ' ' . $code . '] ' . $errstr . ' in ' . $errfile . ':' . $errline;

        if ($this->env['error_logging']) {
            $this->log($error, $this->env['error_log_file']);
        }

        if (!($errno & $this->env['error_reporting'] & (isset($errcontext['reporting']) ? $errcontext['reporting'] : E_ALL))) {
            return array();
        }

        if ($this->env['error_display']) {
            $error .= "\n\n";

            foreach ((isset($errcontext['trace']) ? $errcontext['trace'] : array()) as $i => $frame) {
                $error .= '#' . $i . ' ' . (isset($frame['file']) ? $frame['file'] : '[internal function]') . '(' . (isset($frame['line']) ? $frame['line'] : 'no line') . '): ' . (isset($frame['class']) ? $frame['class'] . (isset($frame['type']) ? $frame['type'] : '') : '') . (isset($frame['function']) ? $frame['function'] : '[unknown function]') . '(...' . (isset($frame['args']) ? sizeof($frame['args']) : 0) . ')' . "\n";
            }
        } else {
            $error = '';
        }

        $content = '';
        $type = $this->httpNegotiate(isset($errcontext['accept']) ? $errcontext['accept'] : '', array_keys($this->env['error_templates']));

        if ($type !== '' && isset($this->env['error_templates'][$type]) && $this->pathExists($this->env['dir']['root'] . $this->env['error_templates'][$type])) {
            $content = $this->template($this->env['dir']['root'] . $this->env['error_templates'][$type], array('app' => $this, 'code' => $code, 'error' => $error));
        } else {
            $type = 'text/plain';
            $content = $code . '. An unexpected error occurred.' . "\n\n" . $error;
        }

        $header = isset($errcontext['header']) ? $errcontext['header'] : array();
        $header['content-type'] = $type;
        unset($header['location']);
        return array('header' => $header, 'content' => $content, 'code' => $code);
    }

    // Route Management

    function routeSet($method, $route, $units) {
        $handler = array();

        foreach ($units as $unit) {
            $handler[] = $this->unit[$unit][APP_UNIT_LIST];
        }

        $node = &$this->routes;
        $routeSegments = explode('/', $route, 128);
        $routeSegments[] = APP_ROUTE_HANDLER;

        foreach ($routeSegments as $segment) {
            if (!isset($node[$segment])) {
                $node[$segment] = array();
            }

            $node = &$node[$segment];
        }

        if (isset($node[$method])) {
            user_error('Duplicate route detected: ' . $route, E_USER_WARNING);
            return;
        }

        $node[$method] = $handler;
    }

    function routeGroup($group, $method, $route, $units, $ignore = array()) {
        $ignore = array_flip($ignore);
        $units = isset($ignore['--all']) ? $units : array_merge(isset($group['prepend']) && !isset($ignore['--prepend']) ? $group['prepend'] : array(), isset($units) ? $units : array(), isset($group['append']) && !isset($ignore['--append']) ? $group['append'] : array());
        $filteredUnits = array();

        foreach ($units as $unit) {
            if (!isset($ignore[$unit])) {
                $filteredUnits[] = $unit;
            }
        }

        $this->routeSet($method, $route, $filteredUnits);
    }

    function routeResolve($method, $route) {
        $current = $this->routes;
        $match = array();
        $param = array();
        $routeSegments = explode('/', $route, 128);
        $foundSegment = false;
        $last = sizeof($routeSegments) - 1;

        foreach ($routeSegments as $index => $routeSegment) {
            if ($routeSegment === '' && ($foundSegment || $last !== $index)) {
                continue;
            }

            $foundSegment = true;

            if (isset($current[$routeSegment])) {
                $match[] = $routeSegment;
                $current = $current[$routeSegment];
                continue;
            }

            $matched = false;

            foreach ($current as $key => $value) {
                if ($key !== '' && $key[0] === ':') {
                    $match[] = $key;
                    $current = $value;

                    if (substr($key, -1) === '*') {
                        $param[substr($key, 1, -1)] = implode('/', array_slice($routeSegments, $index));
                        if (isset($current[APP_ROUTE_HANDLER])) {
                            break 2;
                        }
                    } else {
                        $param[substr($key, 1)] = rawurldecode($routeSegment);
                    }

                    $matched = true;
                    break;
                }
            }

            if (!$matched) {
                return array('error' => 404);
            }
        }

        while (!isset($current[APP_ROUTE_HANDLER])) {
            $matched = false;

            foreach ($current as $key => $value) {
                if ($key !== '' && $key[0] === ':') {
                    $match[] = $key;
                    $current = $value;
                    $matched = true;
                    break;
                }
            }

            if (!$matched) {
                return array('error' => 404);
            }
        }

        $current = $current[APP_ROUTE_HANDLER];

        if (!isset($current[$method])) {
            return array('error' => 405, 'header' => array('allow' => implode(', ', array_keys($current))));
        }

        $handler = array();

        foreach ($current[$method] as $unit) {
            $handler[] = $this->unitList[$unit];
        }

        return array('handler' => $handler, 'match' => implode('/', $match), 'param' => $param);
    }

    // Unit Management

    function unitSync() {
        $units = array();
        $loads = array();

        foreach (get_declared_classes() as $unit) {
            $units[strtolower($unit)] = true;
        }

        foreach (get_required_files() as $load) {
            $loads[$this->pathToSlash($load)] = true;
        }

        foreach ($this->unit as $unit => $data) {
            if (!isset($this->unitLoadCache[$unit]) && (isset($units[strtolower($unit)]) || isset($loads[$this->env['dir']['root'] . $this->pathList[$data[APP_UNIT_PATH]] . $data[APP_UNIT_FILE] . '.php']))) {
                $this->unitLoadCache[$unit] = true;
            }
        }
    }

    function unitScan($path, $option = array()) {
        if (!isset($option['depth'])) {
            $option['depth'] = 1;
        }

        if (!isset($option['max'])) {
            $option['max'] = -1;
        }

        if (!isset($option['ignore'])) {
            $option['ignore'] = array();
        }

        if (!isset($option['namespace'])) {
            $option['namespace'] = '';
        }

        if (!isset($option['dir_as_namespace'])) {
            $option['dir_as_namespace'] = false;
        }

        $relative = implode('/', array_slice(explode('/', $path), -$option['depth']));

        if ($handle = $this->dopen($this->env['dir']['root'] . $path)) {
            while ($item = $this->dread($handle)) {
                if ($item === '.' || $item === '..') {
                    continue;
                }

                foreach ($option['ignore'] as $pattern) {
                    if ($this->strMatch($pattern, $relative . $item)) {
                        continue 2;
                    }
                }

                $isDir = $this->pathIsDir($this->env['dir']['root'] . $path . $item);

                if ($isDir && ($option['max'] === -1 || $option['max'] >= $option['depth'])) {
                    $subOption = $option;
                    $subOption['depth']++;
                    $subOption['namespace'] .= $item . '\\';
                    $this->unitScan($path . $item . '/', $subOption);
                } elseif (!$isDir && substr($item, -4) === '.php') {
                    $this->unitAdd(($option['dir_as_namespace'] ? $option['namespace'] : '') . substr($item, 0, -4), $path);
                }
            }

            $this->dclose($handle);
        }
    }

    function unitAdd($unit, $path = '') {
        $pathListIndex = null;

        if (isset($this->path[$path])) {
            $pathListIndex = $this->path[$path];
        } else {
            $pathListIndex = $this->pathListIndex++;
            $this->path[$path] = $pathListIndex;
            $this->pathList[$pathListIndex] = $path;
        }

        $pos = strrpos($unit, '\\');
        $file = $pos === false ? $unit : substr($unit, $pos + 1);

        if (isset($this->unit[$unit])) {
            if (($newFile = $path . $file) !== ($oldFile = $this->pathList[$this->unit[$unit][APP_UNIT_PATH]] . $this->unit[$unit][APP_UNIT_FILE])) {
                user_error('Duplicate unit detected: ' . $unit . ' from ' . $newFile . '.php and ' . $oldFile . '.php', E_USER_WARNING);
            }

            return;
        }

        $unitListIndex = $this->unitListIndex++;
        $this->unit[$unit] = array($unitListIndex, $pathListIndex, $file, array(), array(), $unitListIndex, $unitListIndex, false);
        $this->unitList[$unitListIndex] = $unit;
    }

    function unitSet($unit, $option = array()) {
        $this->unit[$unit];

        if (isset($option['args'])) {
            $this->unit[$unit][APP_UNIT_ARGS] = array();
            foreach ($option['args'] as $tmpUnit) {
                if (is_string($tmpUnit)) {
                    $tmpUnit = array(APP_UNIT_ARGS_TYP_UNIT, $tmpUnit);
                }

                $this->unit[$unit][APP_UNIT_ARGS][] = array($tmpUnit[APP_UNIT_ARGS_TYP], $tmpUnit[APP_UNIT_ARGS_TYP] === APP_UNIT_ARGS_TYP_UNIT ? $this->unit[$tmpUnit[APP_UNIT_ARGS_VAL]][APP_UNIT_LIST] : $tmpUnit[APP_UNIT_ARGS_VAL]);
            }
        }

        if (isset($option['load'])) {
            $this->unit[$unit][APP_UNIT_LOAD] = array();
            foreach ($option['load'] as $tmpUnit) {
                $this->unit[$unit][APP_UNIT_LOAD][] = $this->unit[$tmpUnit][APP_UNIT_LIST];
            }
        }

        if (isset($option['base'])) {
            $this->unit[$unit][APP_UNIT_BASE] = $this->unit[$option['base']][APP_UNIT_LIST];
        }

        if (isset($option['bind'])) {
            $this->unit[$unit][APP_UNIT_BIND] = $this->unit[$option['bind']][APP_UNIT_LIST];
        }

        if (isset($option['cache'])) {
            $this->unit[$unit][APP_UNIT_INST_CACHE] = $option['cache'];
        }
    }

    function unitGroup($group, $unit, $option = array()) {
        foreach (array('args', 'load') as $type) {
            $option[$type] = ($p = isset($group[$type . '_prepend'])) + ($m = isset($option[$type])) + ($a = isset($group[$type . '_append'])) ? array_merge($p ? $group[$type . '_prepend'] : array(), $m ? $option[$type] : array(), $a ? $group[$type . '_append'] : array()) : null;
        }

        foreach (array('base', 'bind', 'cache') as $type) {
            $option[$type] = isset($option[$type]) ? $option[$type] : (isset($group[$type]) ? $group[$type] : null);
        }

        $this->unitSet($unit, $option);
    }

    function unitLoad($unit) {
        $stack = array($this->unitList[$this->unit[$unit][APP_UNIT_BIND]]);
        $top = 0;
        $seen = array();
        $md = array();

        while ($top > -1) {
            $unit = $stack[$top--];
            $previousUnit = $top > -1 ? $stack[$top] : '';
            $seen[$previousUnit] = true;

            if (isset($seen[$unit])) {
                user_error('Circular load detected: ' . implode(' -> ', array_slice($stack, 0, $top + 2)), E_USER_WARNING);
                return;
            }

            $load = $this->unit[$unit][APP_UNIT_LOAD];

            if ($load) {
                if (!isset($md[$unit])) {
                    $md[$unit] = array(0, sizeof($load));
                }

                if ($md[$unit][1] > $md[$unit][0]) {
                    $stack[($top += 2)] = $this->unitList[$this->unit[$this->unitList[$load[$md[$unit][0]]]][APP_UNIT_BIND]];
                    ++$md[$unit][0];
                    continue;
                }

                unset($md[$unit]);
            }

            $base = $this->unitList[$this->unit[$unit][APP_UNIT_BASE]];
            unset($seen[$previousUnit]);

            if (!isset($this->unitLoadCache[$base])) {
                require $this->env['dir']['root'] . $this->pathList[$this->unit[$base][APP_UNIT_PATH]] . $this->unit[$base][APP_UNIT_FILE] . '.php';
                $this->unitLoadCache[$base] = true;
            }

            $this->unitLoadCache[$unit] = true;
        }
    }

    function &unitMake($unit, $new = false) {
        $stack = array($this->unitList[$this->unit[$unit][APP_UNIT_BIND]]);
        $top = 0;
        $seen = array();
        $md = array();
        $resolvedArgs = array();
        $class = null;

        while ($top > -1) {
            $unit = $stack[$top--];
            $previousUnit = $top > -1 ? $stack[$top] : '';
            $seen[$previousUnit] = true;

            if (isset($seen[$unit])) {
                user_error('Circular args detected: ' . implode(' -> ', array_slice($stack, 0, $top + 2)), E_USER_WARNING);
                return $class;
            }

            $cache = !$new && $this->unit[$unit][APP_UNIT_INST_CACHE];

            if ($cache && isset($this->unitInstCache[$unit])) {
                if (0 > $top) {
                    return $this->unitInstCache[$unit];
                }

                unset($seen[$previousUnit]);
                $resolvedArgs[$previousUnit][] = &$this->unitInstCache[$unit];
                continue;
            }

            $args = $this->unit[$unit][APP_UNIT_ARGS];

            if ($args) {
                if (!isset($md[$unit])) {
                    $md[$unit] = array(0, sizeof($args));
                }

                if ($md[$unit][1] > $md[$unit][0]) {
                    ++$top;

                    if ($args[$md[$unit][0]][APP_UNIT_ARGS_TYP] === APP_UNIT_ARGS_TYP_UNIT) {
                        $stack[++$top] = $this->unitList[$this->unit[$this->unitList[$args[$md[$unit][0]][APP_UNIT_ARGS_VAL]]][APP_UNIT_BIND]];
                    } else {
                        $resolvedArgs[$unit][] = $args[$md[$unit][0]][APP_UNIT_ARGS_VAL];
                    }

                    ++$md[$unit][0];
                    continue;
                }

                unset($md[$unit]);
            }

            unset($seen[$previousUnit]);
            $this->unitLoad($unit);
            $class = new $this->unitList[$this->unit[$unit][APP_UNIT_BASE]]();

            if (isset($resolvedArgs[$unit])) {
                $class->args($resolvedArgs[$unit]);
                unset($resolvedArgs[$unit]);
            }

            if ($cache) {
                $this->unitInstCache[$unit] = $class;
            }

            $resolvedArgs[$previousUnit][] = $class;
        }

        return $class;
    }

    function unitReset($unit) {
        $this->unitInstCache[$unit] = null;
    }

    function unitArgUnit($arg) {
        return array(APP_UNIT_ARGS_TYP_UNIT, $arg);
    }

    function unitArgData($arg) {
        return array(APP_UNIT_ARGS_TYP_DATA, $arg);
    }

    // Utility

    function dir($k, $s = '') {
        return $this->env['dir'][$k] . $s;
    }

    function url($k, $s = '', $param = array()) {
        if (strpos($this->env['url'][$k], '?') !== false && ($q = strpos($s, '?')) !== false) {
            $s[$q] = '&';
        }

        $s = $this->env['url'][$k] . $s;
        return $param ? strtr($s, $param) : $s;
    }

    function log($msg, $file = 'default.log') {
        $mt = explode(' ', microtime());
        $time = (int) $mt[1];
        $msg = date(sprintf('[Y-m-d H:i:s.%s O]', substr($mt[0], 2, 6)), $time) . ' ' . $msg . "\n";

        $ext = '';

        if (($pos = strrpos($file, '.')) !== false && $pos > 0) {
            $ext = substr($file, $pos);
            $file = substr($file, 0, $pos);
        }

        $logDir = $this->env['dir']['root'] . $this->env['log_dir'];
        $logFile = $logDir . $file . $ext;

        if ($this->fileWrite($logFile, $msg, true) === false) {
            return false;
        }

        if ($this->pathSize($logFile) >= $this->env['log_size_limit_mb'] * 1048576) {
            $newLogFile = $logDir . '/' . $file . '_' . date('Y-m-d_H-i-s') . $ext;
            $this->pathMove($logFile, $newLogFile);
        }

        $timestampFile = $this->env['dir']['root'] . $this->env['log_dir_timestamp'] . $file . '_last-log-cleanup-timestamp.txt';
        $lastCleanup = $this->pathExists($timestampFile) ? (int) $this->fileRead($timestampFile) : 0;

        if ($time - $lastCleanup >= $this->env['log_cleanup_interval_days'] * 86400) {
            $prefix = $file . '_';
            $prefixLen = strlen($prefix);
            $logFilesMTime = array();

            if ($handle = $this->dopen($logDir)) {
                while ($item = $this->dread($handle)) {
                    if ($item === '.' || $item === '..' || substr($item, 0, $prefixLen) !== $prefix) {
                        continue;
                    }

                    $lf = $logDir . $item;
                    $lfmtime = $this->pathMtime($lf);

                    if ($time - $lfmtime > $this->env['log_retention_days'] * 86400) {
                        $this->pathDel($lf);
                        continue;
                    }

                    $logFilesMTime[$lf] = $lfmtime;
                }

                $this->dclose($handle);
            }

            asort($logFilesMTime);
            $logFiles = array_keys($logFilesMTime);

            if (sizeof($logFiles) > $this->env['log_max_files']) {
                $maxIndex = sizeof($logFiles) - $this->env['log_max_files'];

                for ($i = 0; $maxIndex > $i; $i++) {
                    $this->pathDel($logFiles[$i]);
                }
            }

            $this->fileWrite($timestampFile, $time);
        }

        return true;
    }

    function pipe($input, $output, $pipe) {
        foreach ($pipe as $p) {
            $p = $this->unitMake($p);
            list($input, $output, $success) = $p->call($input, $output);

            if (!$success) {
                break;
            }
        }

        return array($input, $output);
    }

    function cast($data, $schema, $meta = array()) {
        $valid = array();
        $error = array();

        foreach ($schema as $field => $rules) {
            $valid[$field] = isset($data[$field]) ? $data[$field] : null;
        }

        foreach ($schema as $field => $rules) {
            foreach ($rules as $rule) {
                list($valid[$field], $err) = $rule->call($valid[$field], $valid);

                if ($err) {
                    $error[] = array('type' => 'system:message:error', 'data' => array('content' => $err, 'field' => $field) + $meta);
                    break;
                }
            }
        }

        return array($valid, $error);
    }

    function template($file, $data = array()) {
        ob_start();
        require $file;
        $output = ob_get_contents();
        ob_end_clean();
        return $output;
    }

    function data($file, $data = array()) {
        if (!is_array($output = require $file)) {
            user_error('Data file must return an array', E_USER_WARNING);
            return array();
        }

        return $output;
    }

    function strSlug($s) {
        $s = strtolower(trim($s));
        $slug = '';

        for ($i = 0, $ilen = strlen($s); $ilen > $i; $i++) {
            $char = $s[$i];

            if (($char >= 'a' && 'z' >= $char) || ($char >= '0' && '9' >= $char)) {
                $slug .= $char;
            } elseif (($char === ' ' || $char === '-') && substr($slug, -1) !== '-') {
                $slug .= '-';
            }
        }

        return $slug;
    }

    function strMatch($pattern, $s) {
        switch ($pattern === '' ? $pattern : $pattern[0]) {
            case '^' : return substr($pattern, 1) === substr($s, 0, strlen($pattern) - 1);
            case '$' :
                $suffix = substr($pattern, 1);
                return $suffix === '' || substr($s, -strlen($suffix)) === $suffix;
            case '*' : return strpos($s, substr($pattern, 1)) !== false;
            case '=' : return $s === substr($pattern, 1);
            default  : return $s === $pattern;
        }
    }

    function htmlEncode($s, $f = ENT_QUOTES) {
        return isset($s) ? htmlspecialchars($s, $f) : '';
    }

    function httpNegotiate($accept, $offers) {
        $prefs = array();

        foreach (explode(',', $accept) as $type) {
            $parts = explode(';', trim($type));
            $mime = strtolower(trim(array_shift($parts)));
            $q = 1.0;

            foreach ($parts as $p) {
                $p = explode('=', trim($p));

                if (isset($p[1]) && strtolower(trim($p[0])) === 'q') {
                    $q = (float) trim($p[1]);
                }
            }

            if ($q > 0) {
                $q += substr($mime, -2) === '/*' ? 0 : 0.01;
                $prefs[$mime] = isset($prefs[$mime]) && $prefs[$mime] > $q ? $prefs[$mime] : $q;
            }
        }

        arsort($prefs);

        foreach (array_keys($prefs) as $p) {
            foreach ($offers as $o) {
                $o = strtolower($o);

                if ($p === $o || $p === '*' || $p === '*/*' || (substr($p, -2) === '/*' && strpos($o, substr($p, 0, -1)) === 0)) {
                    return $o;
                }
            }
        }

        return '';
    }

    function versionCompare($required, $available) {
        $r = explode('.', $required, 3);
        $a = explode('.', $available, 3);

        if ((int) $a[0] > (int) $r[0]) {
            return 1;
        }

        if ((int) $r[0] > (int) $a[0] || (isset($r[1]) ? ((int) $r[1]) : 0) > (isset($a[1]) ? ((int) $a[1]) : 0)) {
            return -1;
        }

        return 0;
    }

    function &dig(&$arr, $default) {
        $current = &$arr;
        for ($i = 2, $ilen = func_num_args(); $ilen > $i; $i++) {
            $segment = func_get_arg($i);
            if (!isset($current[$segment])) {
                return $default;
            }
            $current = &$current[$segment];
        }
        return $current;
    }

    function fileRead($path) {
        $result = false;

        if ($handle = $this->fopen($path, 'rb')) {
            $content = '';

            while (($result = $this->fread($handle, 8192)) !== false && $result !== '') {
                $content .= $result;
            }

            $this->fclose($handle);

            if ($result !== false) {
                $result = $content;
            }
        }

        return $result;
    }

    function fileWrite($path, $content, $append = false) {
        $result = false;

        if ($handle = $this->fopen($path, $append ? 'ab' : 'wb')) {
            $result = $this->fwrite($handle, (string) $content);
            $this->fclose($handle);
        }

        return $result;
    }

    function fopen($path, $mode = 'r') {
        return fopen($path, $mode);
    }

    function fclose($handle) {
        return fclose($handle);
    }

    function feof($handle) {
        return feof($handle);
    }

    function fread($handle, $length) {
        return fread($handle, $length);
    }

    function fwrite($handle, $data, $length = null) {
        return $length !== null ? fwrite($handle, $data, $length) : fwrite($handle, $data);
    }

    function dopen($path) {
        return opendir($path);
    }

    function dclose($handle) {
        return closedir($handle);
    }

    function dread($handle) {
        return readdir($handle);
    }

    function drewind($handle) {
        return rewinddir($handle);
    }

    function pathToSlash($s) {
        return str_replace('\\', '/', $s);
    }

    function pathMake($path, $dir = false, $recursive = false) {
        if ($dir ? $this->pathIsDir($path) : $this->pathIsFile($path)) {
            return true;
        }

        if (!$dir && $this->pathIsDir($path)) {
            return false;
        }

        if ($recursive && ($parent = dirname($path)) !== '.' && !$this->pathIsDir($parent)) {
            $this->pathMake($parent, true, true);
        }

        return $dir ? mkdir($path, 0777) : touch($path);
    }

    function pathDrop($path, $dir = false, $recursive = false) {
        if (!$dir) {
            return unlink($path);
        }

        if ($recursive && ($dh = $this->dopen($path))) {
            $base = substr($path, 0, strlen($path) - strspn(strrev($path), '/\\'));

            while (($item = $this->dread($dh)) !== false) {
                if ($item === '.' || $item === '..') {
                    continue;
                }

                $child = $base . '/' . $item;

                if (!(!is_link($child) && is_dir($child) ? $this->pathDrop($child, true, true) : unlink($child))) {
                    $this->dclose($dh);
                    return false;
                }
            }

            $this->dclose($dh);
        }

        return rmdir($path);
    }

    function pathCopy($source, $destination) {
        return copy($source, $destination);
    }

    function pathMove($oldname, $newname) {
        return rename($oldname, $newname);
    }

    function pathIsDir($path) {
        return is_dir($path);
    }

    function pathIsFile($path) {
        return is_file($path);
    }

    function pathStat($path) {
        return stat($path);
    }

    function pathExists($path) {
        return file_exists($path);
    }

    function pathSize($path) {
        return filesize($path);
    }

    function pathMtime($path) {
        return filemtime($path);
    }

    function pathAtime($path) {
        return fileatime($path);
    }
}
