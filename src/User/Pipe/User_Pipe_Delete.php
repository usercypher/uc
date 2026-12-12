<?php

class User_Pipe_Delete {
    private $app, $session, $translator;
    private $userRepo, $userEvent;

    public function args($args) {
        list(
            $this->app, 
            $this->session, 
            $this->userRepo,
            $this->translator,
            $this->userEvent,
        ) = $args;
    } 

    public function call($input, $output) {
        $success = true;

        $route = $input->query['redirect'];
        $user = $input->frame['user'];
        $userSession = $this->session->get('user');
        $t = $this->translator->get('user');

        if ($userSession['role'] !== 'root') {
            $user['id'] = $userSession['id'];
        }

        $errorEarly = array();
        $error = array();

        if ($tmp = $this->userRepo->passwordVerify($user['password'], $userSession['password'], 'Password is incorrect', array('field' => 'password'))) {
            $errorEarly[] = $tmp;
        }

        if (!$errorEarly) {
            list($user, $error) = $this->app->cast($user, $this->userRepo->getSchema('delete'));
        }

        $error = array_merge($errorEarly, $error);

        if ($error) {
            foreach ($error as $e) {
                $this->userRepo->addMessage('error', $e['data']['content'], $e['data']);
            }
        } elseif ($this->userRepo->delete($user['id'])) {
            $userEvent = $userSession;
            if ($this->userEvent && $userSession['id'] !== $user['id']) {
                $userEvent = $this->userRepo->one('WHERE id = ?', array($user['id']));
            }
            $route = $input->query['redirect_alt'];
            $this->userRepo->addMessage('success', $t->t('user_deleted_successfully'));
            if ($this->userEvent) {
                $input->data['user_event'] = $userEvent;
                list($input, $output, $success) = $this->userEvent->call($input, $output);
            }
        }

        $flash = array();
        foreach (array(
            $this->userRepo->getMessages(),
        ) as $messages) {
            foreach ($messages as $m) {
                $m['data']['route'] = $input->route;
                $flash[] = $m;
            }
        }

        $this->session->set('flash', $flash);

        $output->header['location'] = $this->app->url('route', $route);

        return array($input, $output, $success);
    }
}