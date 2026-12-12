<?php

class User_Pipe_RateLimitUpdate extends Shared_Pipe_RateLimit {
    var $session;
    var $hit = 10;

    function args($args) {
        list($this->app, $this->db, $this->dbconn, $this->session) = $args;
        $this->config(isset($args[4]) ? $args[4] : array());
        $this->init();
    }

    function id($input, $output) {
        $context = $input->frame['context'];
        $contexttext = 'update-account';
        $userSession = $this->session->get('user');

        if (isset($context['update_password'])) {
            $contexttext = 'update-password';
            $this->hit = 3;
        }

        return $contexttext . ':' . $userSession['username'] . ':' . $input->match;
    }
}
