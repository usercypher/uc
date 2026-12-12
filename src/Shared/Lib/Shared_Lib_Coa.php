<?php

class Shared_Lib_Coa {
    var $COA_BUF = 8192;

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

    function writeAll($fp, $data) {
        $size = strlen($data);
        $pos = 0;

        while ($size > $pos) {
            $n = fwrite($fp, substr($data, $pos));

            if ($n === false || $n === 0) {
                return false;
            }

            $pos += $n;
        }

        return true;
    }

    function readAll($fp, $size) {
        $data = '';

        while ($size > strlen($data)) {
            $part = fread($fp, $size - strlen($data));

            if ($part === false || $part === '') {
                return false;
            }

            $data .= $part;
        }

        return $data;
    }

    function archiveDir($out, $dir, $archive, $ignore = array()) {
        $dh = opendir($dir);

        if (!$dh) {
            return false;
        }

        while (($item = readdir($dh)) !== false) {
            if ($item === '.' || $item === '..') {
                continue;
            }

            $path = $dir . '/' . $item;

            foreach ($ignore as $pattern) {
                if ($this->strMatch($pattern, $path)) {
                    continue 2;
                }
            }

            if ($path === $archive || is_link($path)) {
                continue;
            }

            if (is_dir($path)) {
                if (!$this->writeAll($out, 'D' . pack('N', strlen($item)) . $item) || !$this->archiveDir($out, $path, $archive, $ignore) || !$this->writeAll($out, 'U')) {
                    closedir($dh);
                    return false;
                }

                continue;
            }

            if (!is_file($path)) {
                continue;
            }

            if (!$this->writeAll($out, 'F' . pack('N', strlen($item)) . $item)) {
                closedir($dh);
                return false;
            }

            $in = fopen($path, 'rb');

            if (!$in) {
                closedir($dh);
                return false;
            }

            while (!feof($in)) {
                $data = fread($in, $this->COA_BUF);

                if ($data === false || ($data === '' && !feof($in))) {
                    fclose($in);
                    closedir($dh);
                    return false;
                }

                if ($data === '') {
                    continue;
                }

                if (!$this->writeAll($out, pack('N', strlen($data)) . pack('H*', str_pad(dechex(crc32($data)), 8, '0', STR_PAD_LEFT)) . $data)) {
                    fclose($in);
                    closedir($dh);
                    return false;
                }
            }

            fclose($in);

            if (!$this->writeAll($out, pack('N', 0))) {
                closedir($dh);
                return false;
            }
        }

        closedir($dh);
        return true;
    }

    function create($folder, $archive, $ignore = array()) {
        if (!is_dir($folder)) {
            return false;
        }

        $base = realpath($folder);
        $parent = realpath(dirname($archive));

        if ($base === false || $parent === false) {
            return false;
        }

        $archive = $parent . '/' . basename($archive);
        $out = fopen($archive, 'wb');

        if (!$out) {
            return false;
        }

        $result = $this->writeAll($out, '.COA') && $this->archiveDir($out, $base, $archive, $ignore) && $this->writeAll($out, 'E');

        return fclose($out) && $result;
    }

    function extract($archive, $folder = '.') {
        $info = pathinfo(basename($archive));
        $folder = rtrim(str_replace('\\', '/', $folder), '/');

        if ($folder === '') {
            $folder = '.';
        }

        return $this->extractTo($archive, $folder . '/' . $info['filename']);
    }

    function extractTo($archive, $folder = '.') {
        $in = fopen($archive, 'rb');

        if (!$in) {
            return false;
        }

        if ($this->readAll($in, 4) !== '.COA') {
            fclose($in);
            return false;
        }

        if (!is_dir($folder) && !mkdir($folder, 0777)) {
            fclose($in);
            return false;
        }

        $root = realpath($folder);

        if ($root === false) {
            fclose($in);
            return false;
        }

        $dirs = array();

        while (true) {
            $type = $this->readAll($in, 1);

            if ($type === false) {
                fclose($in);
                return false;
            }

            if ($type === 'E') {
                if (count($dirs) !== 0) {
                    fclose($in);
                    return false;
                }
                $end = fread($in, 1);
                fclose($in);
                return $end === '';
            }

            if ($type === 'U') {
                if (count($dirs) === 0) {
                    fclose($in);
                    return false;
                }

                array_pop($dirs);
                continue;
            }

            if ($type !== 'D' && $type !== 'F') {
                fclose($in);
                return false;
            }

            $data = $this->readAll($in, 4);

            if ($data === false) {
                fclose($in);
                return false;
            }

            $n = unpack('N', $data);
            $length = $n[1];

            if (1 > $length || $length > 4096) {
                fclose($in);
                return false;
            }

            $name = $this->readAll($in, $length);

            if ($name === false || $name === '.' || $name === '..' || strcspn($name, "/\\\0:") !== strlen($name) || substr($name, -1) === '.' || substr($name, -1) === ' ') {
                fclose($in);
                return false;
            }

            $path = $root . (count($dirs) ? '/' . implode('/', $dirs) : '') . '/' . $name;

            if (file_exists($path) || is_link($path)) {
                fclose($in);
                return false;
            }

            if ($type === 'D') {
                if (!mkdir($path, 0777)) {
                    fclose($in);
                    return false;
                }

                $dirs[] = $name;
                continue;
            }

            $out = fopen($path, 'wb');

            if (!$out) {
                fclose($in);
                return false;
            }

            while (true) {
                $data = $this->readAll($in, 4);

                if ($data === false) {
                    fclose($out);
                    fclose($in);
                    unlink($path);
                    return false;
                }

                $n = unpack('N', $data);
                $length = $n[1];

                if ($length > $this->COA_BUF) {
                    fclose($out);
                    fclose($in);
                    unlink($path);
                    return false;
                }

                if ($length === 0) {
                    break;
                }

                $crc = $this->readAll($in, 4);
                $data = $this->readAll($in, $length);

                if ($crc === false || $data === false || pack('H*', str_pad(dechex(crc32($data)), 8, '0', STR_PAD_LEFT)) !== $crc || !$this->writeAll($out, $data)) {
                    fclose($out);
                    fclose($in);
                    unlink($path);
                    return false;
                }
            }

            if (!fclose($out)) {
                fclose($in);
                unlink($path);
                return false;
            }
        }
    }
}
