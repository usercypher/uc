<?php

class User_Pipe_RateLimitSessionVerify extends Shared_Pipe_RateLimit {
    var $userRepo;
    var $hit = 5;

    function args($args) {
        list($this->app, $this->db, $this->dbconn, $this->userRepo) = $args;
        $this->config(isset($args[4]) ? $args[4] : array());
        $this->init();
    }

    function id($input, $output) {
        $user = $input->frame['user'];

        $error = false;

        if (empty($user['username']) || empty($user['password'])) {
            $error = true;
        }

        if (!$error && !($userFound = $this->userRepo->one('WHERE username = ? OR email = ?', array($user['username'], $user['username'])))) {
            $error = true;
        }

        if ($error) {
            return null;
        }

        return 'user.session-verify:' . $user['username'] . ':' . $input->match;
    }
}
