<?php

declare(strict_types=1);

namespace App\Controller;

use App\Utils\AuthService;
use App\Utils\EmailVerificationMailer;
use flight\Engine;
use flight\Session;
use InvalidArgumentException;

class ClientController extends BaseController
{
    /** @var EmailVerificationMailer */
    private $verificationMailer;

    public function __construct(
        Engine $app,
        Session $session,
        AuthService $auth,
        EmailVerificationMailer $verificationMailer
    ) {
        parent::__construct($app, $session, $auth);
        $this->verificationMailer = $verificationMailer;
    }

    public function index(): void
    {
        if ($this->requireUser(['administrateur']) === null) {
            return;
        }

        $requestedPage = $this->app->request()->query['page'] ?? 1;
        $page = is_scalar($requestedPage) && ctype_digit((string) $requestedPage)
            ? (int) $requestedPage
            : 1;
        $clients = $this->auth->clientsPaginated($page);

        $this->renderPage('clients/index', [
            'title' => 'Clients',
            'clients' => $clients['items'],
            'pagination' => $clients,
        ]);
    }

    public function show(string $id): void
    {
        if ($this->requireUser(['administrateur']) === null) {
            return;
        }
        $client = $this->clientOr404((int) $id);
        if ($client === null) {
            return;
        }
        $this->renderPage('clients/show', [
            'title' => 'Détail du client',
            'client' => $client,
        ]);
    }

    public function createForm(): void
    {
        if ($this->requireUser(['administrateur']) === null) {
            return;
        }
        $this->renderPage('clients/form', [
            'title' => 'Créer un client',
            'client' => null,
            'action' => '/admin/clients/creer',
        ]);
    }

    public function create(): void
    {
        if ($this->requireUser(['administrateur']) === null || !$this->verifyCsrf()) {
            return;
        }

        $data = $this->input();
        $name = $this->stringValue($data, 'full_name');
        $email = $this->stringValue($data, 'email');
        $password = $this->stringValue($data, 'password');
        try {
            if ($password !== $this->stringValue($data, 'password_confirmation')) {
                throw new InvalidArgumentException('Les deux mots de passe ne correspondent pas.');
            }
            $id = $this->auth->createClient($name, $email, $password);
            $verification = $this->auth->createEmailVerification($id);
            if ($verification !== null) {
                $this->verificationMailer->send($verification['email'], $verification['token']);
            }
            $this->flash('info', 'Le client a été créé. Son adresse e-mail doit être confirmée avant la connexion.');
            $this->app->redirect('/admin/clients/' . $id);
        } catch (InvalidArgumentException $e) {
            $this->renderPage('clients/form', [
                'title' => 'Créer un client',
                'client' => null,
                'action' => '/admin/clients/creer',
                'error' => $e->getMessage(),
                'values' => ['full_name' => $name, 'email' => $email],
            ]);
        }
    }

    public function editForm(string $id): void
    {
        if ($this->requireUser(['administrateur']) === null) {
            return;
        }
        $client = $this->clientOr404((int) $id);
        if ($client === null) {
            return;
        }
        $this->renderPage('clients/form', [
            'title' => 'Modifier un client',
            'client' => $client,
            'action' => '/admin/clients/' . (int) $id . '/modifier',
        ]);
    }

    public function update(string $id): void
    {
        if ($this->requireUser(['administrateur']) === null) {
            return;
        }
        $client = $this->clientOr404((int) $id);
        if ($client === null || !$this->verifyCsrf()) {
            return;
        }

        $data = $this->input();
        $name = $this->stringValue($data, 'full_name');
        $email = $this->stringValue($data, 'email');
        try {
            $verification = $this->auth->updateClient((int) $id, $name, $email);
            if ($verification !== null) {
                $this->verificationMailer->send($verification['email'], $verification['token']);
            }
            $addressPending = $verification !== null || ($client['pending_email'] ?? null) !== null
                || strtolower(trim($email)) !== strtolower((string) $client['email']);
            $this->flash(
                $addressPending ? 'info' : 'success',
                $addressPending
                    ? 'La nouvelle adresse restera en attente de confirmation; l’adresse actuelle est conservée.'
                    : 'Les informations du client ont été mises à jour.'
            );
            $this->app->redirect('/admin/clients/' . (int) $id);
        } catch (InvalidArgumentException $e) {
            $this->renderPage('clients/form', [
                'title' => 'Modifier un client',
                'client' => $client,
                'action' => '/admin/clients/' . (int) $id . '/modifier',
                'error' => $e->getMessage(),
                'values' => ['full_name' => $name, 'email' => $email],
            ]);
        }
    }

    public function delete(string $id): void
    {
        if ($this->requireUser(['administrateur']) === null || !$this->verifyCsrf()) {
            return;
        }

        if ($this->auth->deleteClient((int) $id)) {
            $this->flash('success', 'Le client et ses données associées ont été supprimés.');
        } else {
            $this->flash('error', 'Ce client n’existe plus.');
        }
        $this->app->redirect('/admin/clients');
    }

    /**
     * @return array<string,mixed>|null
     */
    private function clientOr404(int $id): ?array
    {
        $client = $this->auth->clientById($id);
        if ($client === null) {
            $this->app->response()->status(404);
            $this->renderPage('errors/404', ['title' => 'Client introuvable']);
            return null;
        }

        return $client;
    }

    /**
     * @param array<string,mixed> $data
     */
    private function stringValue(array $data, string $key): string
    {
        return isset($data[$key]) && is_string($data[$key]) ? $data[$key] : '';
    }
}
