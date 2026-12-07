<?php

declare(strict_types=1);

namespace App\Controller;

use App\Utils\Config;
use App\Utils\TaxiService;
use flight\Engine;
use flight\Session;
use InvalidArgumentException;

class AuthController extends BaseController
{
    /** @var Config */
    private $config;

    /**
     * @param Engine $app
     */
    public function __construct(Engine $app, Session $session, TaxiService $taxi, Config $config)
    {
        parent::__construct($app, $session, $taxi);
        $this->config = $config;
    }

    public function registerForm(): void
    {
        if ($this->currentUser() !== null) {
            $this->app->redirect('/');
            return;
        }
        $this->renderPage('auth/register', ['title' => 'Créer un compte']);
    }

    public function register(): void
    {
        if (!$this->verifyCsrf()) {
            return;
        }
        $data = $this->input();
        try {
            $id = $this->taxi->register(
                (string) ($data['full_name'] ?? ''),
                (string) ($data['email'] ?? ''),
                (string) ($data['password'] ?? '')
            );
            $this->regenerateSession();
            $this->session->set('user_id', $id);
            $this->flash('success', 'Votre compte a été créé.');
            $this->app->redirect('/');
        } catch (InvalidArgumentException $e) {
            $this->renderPage('auth/register', [
                'title' => 'Créer un compte',
                'error' => $e->getMessage(),
                'values' => ['full_name' => (string) ($data['full_name'] ?? ''), 'email' => (string) ($data['email'] ?? '')],
            ]);
        }
    }

    public function loginForm(): void
    {
        if ($this->currentUser() !== null) {
            $this->app->redirect('/');
            return;
        }
        $this->renderPage('auth/login', ['title' => 'Connexion']);
    }

    public function login(): void
    {
        if (!$this->verifyCsrf()) {
            return;
        }
        $data = $this->input();
        $user = $this->taxi->userByEmail((string) ($data['email'] ?? ''));
        if ($user === null || (int) $user['is_active'] !== 1
            || !password_verify((string) ($data['password'] ?? ''), (string) $user['password_hash'])) {
            $this->renderPage('auth/login', [
                'title' => 'Connexion',
                'error' => 'Adresse e-mail ou mot de passe incorrect.',
                'values' => ['email' => (string) ($data['email'] ?? '')],
            ]);
            return;
        }
        $this->regenerateSession();
        $this->session->set('user_id', (int) $user['id']);
        $this->flash('success', 'Connexion réussie. Bienvenue ' . (string) $user['full_name'] . ' !');
        $this->app->redirect('/');
    }

    public function logout(): void
    {
        if (!$this->verifyCsrf()) {
            return;
        }
        $this->session->delete('user_id');
        $this->regenerateSession();
        $this->flash('success', 'Vous êtes déconnecté.');
        $this->app->redirect('/connexion');
    }

    public function forgotForm(): void
    {
        $this->renderPage('auth/forgot', ['title' => 'Mot de passe oublié']);
    }

    public function forgot(): void
    {
        if (!$this->verifyCsrf()) {
            return;
        }
        $data = $this->input();
        $mailFrom = trim((string) $this->config->get('mail.from', ''));
        $appUrl = rtrim((string) $this->config->get('app.url', ''), '/');
        $validMailFrom = filter_var($mailFrom, FILTER_VALIDATE_EMAIL) !== false;
        $validAppUrl = filter_var($appUrl, FILTER_VALIDATE_URL) !== false
            && preg_match('#^https?://#i', $appUrl) === 1;
        $reset = $validMailFrom && $validAppUrl
            ? $this->taxi->createPasswordReset((string) ($data['email'] ?? ''))
            : null;
        if ($reset !== null) {
            $link = $appUrl . '/reinitialiser/' . rawurlencode($reset['token']);
            $headers = ['From: ' . $mailFrom, 'Content-Type: text/plain; charset=UTF-8'];
            $sent = mail(
                $reset['email'],
                'Réinitialisation de votre mot de passe',
                "Pour choisir un nouveau mot de passe, ouvrez ce lien :\n{$link}\n\n"
                . "Ce lien expire dans 60 minutes.",
                implode("\r\n", $headers)
            );
            if (!$sent) {
                error_log('Taxi-brousse password reset email could not be delivered.');
            }
        } elseif (!$validMailFrom || !$validAppUrl) {
            error_log('Taxi-brousse password reset requires APP_URL and MAIL_FROM configuration.');
        }
        $this->renderPage('auth/forgot', [
            'title' => 'Mot de passe oublié',
            'notice' => 'Si cette adresse correspond à un compte actif, un lien de réinitialisation sera envoyé.',
        ]);
    }

    public function resetForm(string $token): void
    {
        $this->renderPage('auth/reset', ['title' => 'Nouveau mot de passe', 'token' => $token]);
    }

    public function reset(string $token): void
    {
        if (!$this->verifyCsrf()) {
            return;
        }
        $data = $this->input();
        try {
            if (($data['password'] ?? '') !== ($data['password_confirmation'] ?? '')) {
                throw new InvalidArgumentException('Les deux mots de passe ne correspondent pas.');
            }
            $this->taxi->resetPassword($token, (string) ($data['password'] ?? ''));
            $this->flash('success', 'Mot de passe modifié. Vous pouvez vous connecter.');
            $this->app->redirect('/connexion');
        } catch (InvalidArgumentException $e) {
            $this->renderPage('auth/reset', [
                'title' => 'Nouveau mot de passe',
                'token' => $token,
                'error' => $e->getMessage(),
            ]);
        }
    }

    public function profile(): void
    {
        $user = $this->requireUser();
        if ($user === null) {
            return;
        }
        $this->renderPage('auth/profile', ['title' => 'Mon profil', 'profile' => $user]);
    }

    public function updateProfile(): void
    {
        $user = $this->requireUser();
        if ($user === null || !$this->verifyCsrf()) {
            return;
        }
        $data = $this->input();
        try {
            $this->taxi->updateProfile(
                (int) $user['id'],
                (string) ($data['full_name'] ?? ''),
                (string) ($data['email'] ?? '')
            );
            $this->flash('success', 'Profil mis à jour.');
            $this->app->redirect('/profil');
        } catch (InvalidArgumentException $e) {
            $this->renderPage('auth/profile', [
                'title' => 'Mon profil',
                'profile' => array_merge($user, $data),
                'error' => $e->getMessage(),
            ]);
        }
    }

    public function changePassword(): void
    {
        $user = $this->requireUser();
        if ($user === null || !$this->verifyCsrf()) {
            return;
        }
        $data = $this->input();
        try {
            if (($data['new_password'] ?? '') !== ($data['new_password_confirmation'] ?? '')) {
                throw new InvalidArgumentException('Les deux nouveaux mots de passe ne correspondent pas.');
            }
            $this->taxi->changePassword(
                (int) $user['id'],
                (string) ($data['current_password'] ?? ''),
                (string) ($data['new_password'] ?? '')
            );
            $this->regenerateSession();
            $this->flash('success', 'Mot de passe modifié.');
            $this->app->redirect('/profil');
        } catch (InvalidArgumentException $e) {
            $this->renderPage('auth/profile', [
                'title' => 'Mon profil',
                'profile' => $user,
                'password_error' => $e->getMessage(),
            ]);
        }
    }
}
