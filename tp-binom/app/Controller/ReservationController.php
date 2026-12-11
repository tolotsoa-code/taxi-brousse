<?php

declare(strict_types=1);

namespace App\Controller;

use App\Utils\ReservationService;
use InvalidArgumentException;

class ReservationController extends BaseController
{
    /** @var ReservationService */
    private $reservations;

    public function __construct(
        \flight\Engine $app,
        \flight\Session $session,
        \App\Utils\AuthService $auth,
        ReservationService $reservations
    ) {
        parent::__construct($app, $session, $auth);
        $this->reservations = $reservations;
    }

    public function create(): void
    {
        $user = $this->requireUser([], '/reservation');
        if ($user === null || !$this->verifyCsrf()) {
            return;
        }

        $data = $this->input();
        $departure = isset($data['departure']) && is_string($data['departure'])
            ? $data['departure']
            : '';
        $destination = isset($data['destination']) && is_string($data['destination'])
            ? $data['destination']
            : '';

        try {
            $this->reservations->create((int) $user['id'], $departure, $destination);
            $this->flash('success', 'Votre demande a été transmise. Elle sera confirmée après validation par un administrateur.');
        } catch (InvalidArgumentException $e) {
            $this->flash('error', $e->getMessage());
        }

        $this->app->redirect('/reservation');
    }
}
