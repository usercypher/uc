<?php

class Shared_Pipe_RateLimit {
    var $app, $db, $dbconn;
    var $hit = 60;
    var $time = 60;
    var $timecleanup = 300;

    function args($args) {
        list($this->app, $this->db, $this->dbconn) = $args;
        $this->config(isset($args[3]) ? $args[3] : array());
        $this->init();
    }

    function config($config) {
        $this->hit = isset($config['hit']) ? $config['hit'] : $this->hit;
        $this->time = isset($config['time']) ? $config['time'] : $this->time;
        $this->timecleanup = isset($config['timecleanup']) ? $config['timecleanup'] : $this->timecleanup;
        return $this->hit;
    }

    function init() {
        $this->dbconn->set('rate_limit', array(
            'dsn' => 'sqlite:' . $this->app->dir('root', '/var/lib/rate_limit.sqlite'),
            'user' => 'root',
            'pass' => '',
            'exec' => 'PRAGMA busy_timeout = 10000;',
        ));

        $this->db->setTable('sqlite_master');
        $this->db->setDb($this->dbconn->get('rate_limit'));

        if ($this->db->count('WHERE type = ? AND name = ?', array('table', 'rate_limit')) === 0) {
            $this->db->execute('
                PRAGMA journal_mode = WAL;
                PRAGMA synchronous = NORMAL;
                PRAGMA cache_size = -64000;

                CREATE TABLE rate_limit (
                    id   VARCHAR(255) PRIMARY KEY,
                    hit  INTEGER NOT NULL,
                    time INTEGER NOT NULL
                );

                CREATE INDEX idx_rate_limit_time
                ON rate_limit(time);
             ');
        }

        if ($this->db->count('WHERE type = ? AND name = ?', array('table', 'cleanuptimestamp')) === 0) {
            $this->db->execute('
                PRAGMA journal_mode = WAL;
                PRAGMA synchronous = NORMAL;
                PRAGMA cache_size = -64000;

                CREATE TABLE cleanuptimestamp (
                    id INTEGER PRIMARY KEY,
                    time INTEGER
                );

                INSERT INTO cleanuptimestamp (id, time) VALUES
                (0, ' . time() . ');
            ');
        }

        $this->db->setTable('rate_limit');
    }

    function call($input, $output) {
        $success = true;

        $id = $this->id($input, $output);
        if (!$id) {
            return array($input, $output, $success);
        }
        $time = time();

        $this->db->begin();

        $ratelimit = $this->db->one('WHERE id = ?', array($id));
        if (!$ratelimit) {
            $ratelimit = array(
                'id' => $id,
                'hit' => $this->hit,
                'time' => $time,
            );
            if (!$this->db->insert($ratelimit)) {
                $this->db->commit();
                $this->db->db->disconnect();
                $output->header['Retry-After'] = 1;
                $output->header['content-type'] = 'text/plain';
                $output->code = 429;
                $output->content = '429. Too many requests. Please try again in ' . $output->header['Retry-After'] . ' seconds.';
                $success = false;
                return array($input, $output, $success);
            }
        }

        $refillrate = $this->time / $this->hit;
        $lastrefillcalc = $time - $ratelimit['time'];
        if ($lastrefillcalc >= $refillrate) {
            $refilled = floor($lastrefillcalc / $refillrate);
            $ratelimit['hit'] = min($this->hit, $ratelimit['hit'] + $refilled);
            $ratelimit['time'] += $refilled * $refillrate;
        }

        $ratelimit['hit']--;

        if (0 > $ratelimit['hit']) {
            $this->db->commit();
            $output->header['Retry-After'] = max(1, ($ratelimit['time'] + $refillrate) - $time);
            $output->header['content-type'] = 'text/plain';
            $output->code = 429;
            $output->content = '429. Too many requests. Please try again in ' . $output->header['Retry-After'] . ' seconds.';
            $success = false;
        } else {
            if ($this->db->update($ratelimit)) {
                $this->db->commit();
                $this->cleanupTask();
            } else {
                $this->db->commit();
                $output->header['Retry-After'] = 1;
                $output->header['content-type'] = 'text/plain';
                $output->code = 429;
                $output->content = '429. Too many requests. Please try again in ' . $output->header['Retry-After'] . ' seconds.';
            }
        }

        $this->db->db->disconnect();

        return array($input, $output, $success);
    }

    function id($input, $output) {
        return ':' . $input->id . ':' . $input->match;
    }

    function cleanupTask() {
        $table = $this->db->table;
        $this->db->setTable('cleanuptimestamp');
        $cleanuptimestamp = $this->db->one('WHERE id = ?', array(0));
        if (!$cleanuptimestamp) {
            return;
        }
        $interval = $this->timecleanup;

        $lastCleanup = $cleanuptimestamp['time'];
        $time = time();

        if ($time - $lastCleanup >= $interval) {
            $this->db->setTable($table);
            $this->cleanup();
            $this->db->setTable('cleanuptimestamp');
            $cleanuptimestamp['time'] = $time;
            $this->db->update($cleanuptimestamp);
        }

        $this->db->setTable($table);
    }

    function cleanup() {
        $ids = array();
        $ratelimits = $this->db->all('WHERE time < ?', array(time() - $this->timecleanup), 'id');

        if (!$ratelimits) {
            return;
        }

        foreach ($ratelimits as $ratelimit) {
            $ids[] = $ratelimit['id'];
        }

        if ($ids) {
            $this->db->deleteBatch($ids);
        }
    }
}
