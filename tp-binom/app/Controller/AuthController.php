<?php

declare(strict_types=1);

namespace App\Controller;

use App\Utils\AuthService;
use App\Utils\Config;
use App\Utils\EmailVerificationMailer;
use flight\Engine;
use flight\Session;
use InvalidArgumentException;

class AuthController extends BaseController
{
    /** @var Config */
    private $config;
    /** @var EmailVerificationMailer */
    private $verificationMailer;

    /**
     * @param Engine $app
     */
    public function __construct(
        Engine $app,
        Session $session,
        AuthService $auth,
        Config $config,
        EmailVerificationMailer $verificationMailer
    )
    {
        parent::__construct($app, $session, $auth);
        $this->config = $config;
        $this->verificationMailer = $verificationMailer;
    }

    public function registerForm(): void
    {
        if ($this->currentUser() !== null) {
            $this->app->redirect('/compte');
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
            $id = $this->auth->register(
                (string) ($data['full_name'] ?? ''),
                (string) ($data['email'] ?? ''),
                (string) ($data['password'] ?? '')
            );
            $verification = $this->auth->createEmailVerification($id);
            if ($verification !== null) {
                $this->verificationMailer->send($verification['email'], $verification['token']);
            }
            $this->flash('info', 'Compte créé. Vérifiez votre adresse e-mail avant de vous connecter.');
            $this->app->redirect('/connexion');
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
            $this->redirectAfterLogin();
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
        $user = $this->auth->userByEmail((string) ($data['email'] ?? ''));
        if ($user === null || (int) $user['is_active'] !== 1
            || !password_verify((string) ($data['password'] ?? ''), (string) $user['password_hash'])) {
            $this->renderPage('auth/login', [
                'title' => 'Connexion',
                'error' => 'Adresse e-mail ou mot de passe incorrect.',
                'values' => ['email' => (string) ($data['email'] ?? '')],
            ]);
            return;
        }
        if (($user['email_verified_at'] ?? null) === null) {
            $this->renderPage('auth/login', [
                'title' => 'Connexion',
                'error' => 'Vérifiez votre adresse e-mail avant de vous connecter.',
                'values' => ['email' => (string) ($data['email'] ?? '')],
            ]);
            return;
        }
        $this->regenerateSession();
        $this->session->set('user_id', (int) $user['id']);
        $this->flash('success', 'Connexion réussie. Bienvenue ' . (string) $user['full_name'] . ' !');
        $this->redirectAfterLogin();
    }

    public function logout(): void
    {
        if (!$this->verifyCsrf()) {
            return;
        }
        $this->session->delete('user_id');
        $this->regenerateSession();
        $this->flash('success', 'Vous êtes déconnecté.');
        $this->app->redirect('/');
    }

    public function resendVerificationForm(): void
    {
        $this->renderPage('auth/resend_verification', [
            'title' => 'Renvoyer le lien de vérification',
        ]);
    }

    public function resendVerification(): void
    {
        if (!$this->verifyCsrf()) {
            return;
        }
        $data = $this->input();
        $verification = $this->auth->createEmailVerificationForEmail((string) ($data['email'] ?? ''));
        if ($verification !== null) {
            $this->verificationMailer->send($verification['email'], $verification['token']);
        }
        $this->renderPage('auth/resend_verification', [
            'title' => 'Renvoyer le lien de vérification',
            'notice' => 'Si un compte actif doit vérifier cette adresse, un lien sera envoyé.',
            'values' => ['email' => (string) ($data['email'] ?? '')],
        ]);
    }

    public function verifyEmailForm(string $token): void
    {
        $this->renderPage('auth/verify_email', [
            'title' => 'Vérifier votre adresse e-mail',
            'token' => $token,
            'token_valid' => $this->auth->isEmailVerificationTokenValid($token),
        ]);
    }

    public function verifyEmail(string $token): void
    {
        if (!$this->verifyCsrf()) {
            return;
        }
        try {
            $this->auth->verifyEmail($token);
            $this->flash('success', 'Votre adresse e-mail est confirmée. Vous pouvez vous connecter.');
            $this->app->redirect('/connexion');
        } catch (InvalidArgumentException $e) {
            $this->renderPage('auth/verify_email', [
                'title' => 'Vérifier votre adresse e-mail',
                'token' => $token,
                'token_valid' => false,
                'error' => $e->getMessage(),
            ]);
        }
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
            ? $this->auth->createPasswordReset((string) ($data['email'] ?? ''))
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
                error_log('Password reset email could not be delivered.');
            }
        } elseif (!$validMailFrom || !$validAppUrl) {
            error_log('Password reset requires APP_URL and MAIL_FROM configuration.');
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
            $this->auth->resetPassword($token, (string) ($data['password'] ?? ''));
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
            $verification = $this->auth->updateProfile(
                (int) $user['id'],
                (string) ($data['full_name'] ?? ''),
                (string) ($data['email'] ?? '')
            );
            if ($verification !== null) {
                $this->verificationMailer->send($verification['email'], $verification['token']);
            }
            $addressPending = $verification !== null
                || ($user['pending_email'] ?? null) !== null
                || strtolower(trim((string) ($data['email'] ?? ''))) !== strtolower((string) $user['email']);
            $this->flash(
                $addressPending ? 'info' : 'success',
                $addressPending
                    ? 'La nouvelle adresse ne remplacera l’ancienne qu’après confirmation du lien envoyé.'
                    : 'Profil mis à jour.'
            );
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
            $this->auth->changePassword(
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
