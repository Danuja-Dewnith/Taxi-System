<?php

declare(strict_types=1);

use App\Controllers\AdminController;
use App\Controllers\AuthController;
use App\Controllers\BookingController;
use App\Controllers\DriverController;
use App\Controllers\HomeController;
use App\Controllers\PaymentController;
use Core\Router;

/** @var Router $router */
// MeterGo front / landing page
$router->get('/', [HomeController::class, 'index']);
$router->get('/index.php', [AuthController::class, 'redirectToHome']);
$router->get('/health/db', [HomeController::class, 'dbHealth']);

// Public Driver Payment flow (no login required — verifies by NIC)
$router->get('/pay', [PaymentController::class, 'index']);
$router->post('/pay/verify', [PaymentController::class, 'verify']);
$router->get('/pay/months', [PaymentController::class, 'months']);
$router->post('/pay/summary', [PaymentController::class, 'summary']);
$router->post('/pay/confirm', [PaymentController::class, 'confirm']);
$router->get('/pay/receipt', [PaymentController::class, 'receipt']);

// Payment URL aliases
$router->get('/payment', [PaymentController::class, 'redirectToPay']);
$router->get('/payment/index.php', [PaymentController::class, 'redirectToPay']);
$router->get('/View/payment/index.php', [PaymentController::class, 'redirectToPay']);

// Authentication pages & CSRF-protected endpoints
$router->get('/driver/login', [AuthController::class, 'driverLogin']);
$router->get('/admin/login', [AuthController::class, 'adminLogin']);
$router->post('/auth/driver-login', [AuthController::class, 'submitDriverLogin']);
$router->post('/auth/admin-login', [AuthController::class, 'submitAdminLogin']);
$router->post('/logout', [AuthController::class, 'logout']);
$router->get('/forgot-password', [AuthController::class, 'forgotPassword']);

// Role-protected dashboards
$router->get('/admin/dashboard', [AdminController::class, 'dashboard']);
$router->get('/driver/dashboard', [DriverController::class, 'dashboard']);

// Legacy / direct login path redirects
$router->get('/driver_login.php', [AuthController::class, 'redirectToDriverLogin']);
$router->get('/admin_login.php', [AuthController::class, 'redirectToAdminLogin']);
$router->get('/View/driver_login.php', [AuthController::class, 'redirectToDriverLogin']);
$router->get('/View/admin_login.php', [AuthController::class, 'redirectToAdminLogin']);
$router->get('/Views/driver_login.php', [AuthController::class, 'redirectToDriverLogin']);
$router->get('/Views/admin_login.php', [AuthController::class, 'redirectToAdminLogin']);

// Taxi Bookings module
$router->get('/bookings', [BookingController::class, 'index']);
$router->get('/bookings/create', [BookingController::class, 'create']);
$router->post('/bookings', [BookingController::class, 'store']);
$router->get('/bookings/{id}', [BookingController::class, 'show']);
