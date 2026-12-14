<?php

/**
 * Application routes.
 *
 * @var \flight\net\Router $router
 * @var \flight\Engine $app
 * @var \App\Utils\Config $config
 */

use App\Controller\AccountController;
use App\Controller\AuthController;
use App\Controller\AdminReservationController;
use App\Controller\DashboardController;
use App\Controller\ClientController;
use App\Controller\DestinationController;
use App\Controller\ReservationController;
use App\Middleware\SecurityHeadersMiddleware;
use App\Utils\DatabaseFactory;
use flight\net\Router;

$router->group('', function (Router $router) use ($config) {
    if (!DatabaseFactory::isEnabled($config)) {
        return;
    }

    $router->get('/', [DashboardController::class, 'index']);
    $router->get('/compte', [DashboardController::class, 'account']);
    $router->get('/reservation', [DestinationController::class, 'reservation']);
    $router->post('/reservation/creer', [ReservationController::class, 'create']);
    $router->get('/destinations', [DestinationController::class, 'index']);
    $router->get('/destinations/@id:[0-9]+', [DestinationController::class, 'show']);
    $router->get('/inscription', [AuthController::class, 'registerForm']);
    $router->post('/inscription', [AuthController::class, 'register']);
    $router->get('/renvoyer-verification', [AuthController::class, 'resendVerificationForm']);
    $router->post('/renvoyer-verification', [AuthController::class, 'resendVerification']);
    $router->get('/verifier-email/@token:[a-f0-9]{64}', [AuthController::class, 'verifyEmailForm']);
    $router->post('/verifier-email/@token:[a-f0-9]{64}', [AuthController::class, 'verifyEmail']);
    $router->get('/connexion', [AuthController::class, 'loginForm']);
    $router->post('/connexion', [AuthController::class, 'login']);
    $router->post('/deconnexion', [AuthController::class, 'logout']);
    $router->get('/mot-de-passe-oublie', [AuthController::class, 'forgotForm']);
    $router->post('/mot-de-passe-oublie', [AuthController::class, 'forgot']);
    $router->get('/reinitialiser/@token:[a-f0-9]{64}', [AuthController::class, 'resetForm']);
    $router->post('/reinitialiser/@token:[a-f0-9]{64}', [AuthController::class, 'reset']);
    $router->get('/profil', [AuthController::class, 'profile']);
    $router->post('/profil', [AuthController::class, 'updateProfile']);
    $router->post('/profil/mot-de-passe', [AuthController::class, 'changePassword']);

    $router->get('/admin/comptes', [AccountController::class, 'index']);
    $router->post('/admin/comptes/@id:[0-9]+', [AccountController::class, 'updateRole']);
    $router->get('/admin/clients', [ClientController::class, 'index']);
    $router->get('/admin/clients/creer', [ClientController::class, 'createForm']);
    $router->post('/admin/clients/creer', [ClientController::class, 'create']);
    $router->get('/admin/clients/@id:[0-9]+', [ClientController::class, 'show']);
    $router->get('/admin/clients/@id:[0-9]+/modifier', [ClientController::class, 'editForm']);
    $router->post('/admin/clients/@id:[0-9]+/modifier', [ClientController::class, 'update']);
    $router->post('/admin/clients/@id:[0-9]+/supprimer', [ClientController::class, 'delete']);
    $router->get('/admin/reservations', [AdminReservationController::class, 'index']);
    $router->post('/admin/reservations/@id:[0-9]+/valider', [AdminReservationController::class, 'validate']);
    $router->post('/admin/reservations/@id:[0-9]+/supprimer', [AdminReservationController::class, 'delete']);
}, [SecurityHeadersMiddleware::class]);
