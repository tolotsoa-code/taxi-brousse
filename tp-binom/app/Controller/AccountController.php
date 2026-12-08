<?php

declare(strict_types=1);

namespace App\Controller;

use InvalidArgumentException;

class AccountController extends BaseController
{
    public function index(): void
    {
        if ($this->requireUser(['administrateur']) === null) {
            return;
        }
        $this->renderPage('accounts/index', [
            'title' => 'Comptes et rôles',
            'users' => $this->auth->users(),
        ]);
    }

    public function updateRole(string $id): void
    {
        $admin = $this->requireUser(['administrateur']);
        if ($admin === null || !$this->verifyCsrf()) {
            return;
        }
        $data = $this->input();
        try {
            $this->auth->updateUserRole(
                (int) $id,
                (string) ($data['role'] ?? ''),
                isset($data['is_active']),
                (int) $admin['id']
            );
            $this->flash('success', 'Le compte a été mis à jour.');
        } catch (InvalidArgumentException $e) {
            $this->flash('error', $e->getMessage());
        }
        $this->app->redirect('/admin/comptes');
    }
}
