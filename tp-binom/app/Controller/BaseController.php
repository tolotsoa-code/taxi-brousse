<?php

declare(strict_types=1);

namespace App\Controller;

use App\Utils\AuthService;
use flight\Engine;
use flight\Session;

abstract class BaseController
{
    /** @var Engine */
    protected $app;

    /** @var Session */
    protected $session;

    /** @var AuthService */
    protected $auth;

    /**
     * @param Engine $app
     */
    public function __construct(Engine $app, Session $session, AuthService $auth)
    {
        $this->app = $app;
        $this->session = $session;
        $this->auth = $auth;
    }

    /**
     * @param array<int,string> $roles
     * @return array<string,mixed>|null
     */
    protected function requireUser(array $roles = [], ?string $returnTo = null): ?array
    {
        $id = (int) $this->session->get('user_id', 0);
        $user = $id > 0 ? $this->auth->userById($id) : null;
        if ($user === null || (int) $user['is_active'] !== 1) {
            $this->session->delete('user_id');
            if ($returnTo !== null) {
                $this->session->set('intended_url', $returnTo);
            }
            $this->flash('error', 'Veuillez vous connecter pour accéder à cette page.');
            $this->app->redirect('/connexion');
            return null;
        }
        if (($user['email_verified_at'] ?? null) === null) {
            $this->session->delete('user_id');
            $this->flash('error', 'Veuillez vérifier votre adresse e-mail avant de continuer.');
            $this->app->redirect('/connexion');
            return null;
        }
        if ($roles !== [] && !in_array((string) $user['role'], $roles, true)) {
            $this->app->halt(403, 'Vous n’avez pas les droits nécessaires pour effectuer cette action.');
            return null;
        }
        return $user;
    }

    protected function redirectAfterLogin(): void
    {
        $destination = (string) $this->session->get('intended_url', '');
        $this->session->delete('intended_url');
        $allowedDestinations = ['/reservation', '/profil', '/admin/comptes', '/admin/reservations'];

        $this->app->redirect(in_array($destination, $allowedDestinations, true) ? $destination : '/compte');
    }

    protected function verifyCsrf(): bool
    {
        $posted = (string) ($this->input()['csrf_token'] ?? '');
        $expected = (string) $this->session->get('csrf_token', '');
        if ($posted === '' || $expected === '' || !hash_equals($expected, $posted)) {
            $this->app->halt(403, 'Le formulaire a expiré. Rechargez la page et réessayez.');
            return false;
        }
        return true;
    }

    /**
     * @return array<string,mixed>
     */
    protected function input(): array
    {
        return $this->app->request()->data->getData();
    }

    /**
     * @param array<string,mixed> $data
     */
    protected function renderPage(string $template, array $data = []): void
    {
        $token = (string) $this->session->get('csrf_token', '');
        if ($token === '') {
            $token = bin2hex(random_bytes(32));
            $this->session->set('csrf_token', $token);
        }
        $data['current_user'] = $this->currentUser();
        $data['csrf_token'] = $token;
        $data['flash'] = $this->session->get('flash');
        $this->session->delete('flash');
        $this->app->render($template, $data);
    }

    /**
     * @return array<string,mixed>|null
     */
    protected function currentUser(): ?array
    {
        $id = (int) $this->session->get('user_id', 0);
        if ($id < 1) {
            return null;
        }
        $user = $this->auth->userById($id);
        if ($user !== null && ((int) $user['is_active'] !== 1 || ($user['email_verified_at'] ?? null) === null)) {
            $this->session->delete('user_id');
            return null;
        }
        return $user;
    }

    protected function flash(string $type, string $message): void
    {
        $this->session->set('flash', ['type' => $type, 'message' => $message]);
    }

    protected function regenerateSession(): void
    {
        $this->session->delete('csrf_token');
        $this->session->regenerate(true);
    }
}
