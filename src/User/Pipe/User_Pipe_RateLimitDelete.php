<?php

class User_Pipe_RateLimitDelete extends Shared_Pipe_RateLimit {
    var $session;
    var $hit = 3;

    function args($args) {
        list($this->app, $this->db, $this->dbconn, $this->session) = $args;
        $this->config(isset($args[4]) ? $args[4] : array());
        $this->init();
    }

    function id($input, $output) {
        $userSession = $this->session->get('user');
        return 'user.delete:' . $userSession['id'] . ':' . $input->match;
    }
}
