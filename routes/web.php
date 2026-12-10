<?php

declare(strict_types=1);

use App\Controllers\BookingController;
use Core\Router;

/** @var Router $router */
$router->get('/', [BookingController::class, 'index']);
$router->get('/bookings', [BookingController::class, 'index']);
$router->get('/bookings/create', [BookingController::class, 'create']);
$router->post('/bookings', [BookingController::class, 'store']);
$router->get('/bookings/{id}', [BookingController::class, 'show']);
