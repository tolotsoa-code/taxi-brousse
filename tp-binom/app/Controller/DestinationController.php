<?php

declare(strict_types=1);

namespace App\Controller;

use App\Utils\AuthService;
use App\Utils\DestinationService;
use flight\Engine;
use flight\Session;

class DestinationController extends BaseController
{
    /** @var DestinationService */
    private $destinations;

    public function __construct(
        Engine $app,
        Session $session,
        AuthService $auth,
        DestinationService $destinations
    ) {
        parent::__construct($app, $session, $auth);
        $this->destinations = $destinations;
    }

    public function index(): void
    {
        $this->renderPage('destinations/index', [
            'title' => 'Destinations',
            'cities' => $this->destinations->cities(),
        ]);
    }
}
