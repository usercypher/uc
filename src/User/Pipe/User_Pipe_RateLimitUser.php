<?php

class User_Pipe_RateLimitUser extends Shared_Pipe_RateLimit {
    var $session;

    function args($args) {
        list($this->app, $this->db, $this->dbconn, $this->session) = $args;
        $this->config(isset($args[4]) ? $args[4] : array());
        $this->init();
    }

    function id($input, $output) {
        $userSession = $this->session->get('user');
        return 'user:' . (isset($userSession['username']) ? $userSession['username'] : $input->id) . ':' . $input->match;
    }
}
