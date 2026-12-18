<?php

declare(strict_types=1);

use App\Controllers\AdminController;
use App\Controllers\AuthController;
use App\Controllers\BookingController;
use App\Controllers\DriverController;
use App\Controllers\HomeController;
use App\Controllers\OperatorController;
use App\Controllers\OwnerController;
use App\Controllers\PaymentController;
use Core\Router;

/** @var Router $router */
// AASL Taxi Go front / landing page
$router->get('/', [HomeController::class, 'index']);
$router->get('/index.php', [AuthController::class, 'redirectToHome']);
$router->get('/health/db', [HomeController::class, 'dbHealth']);

// Public Driver & Owner Payment flow (no login required — verifies by NIC)
$router->get('/pay', [PaymentController::class, 'index']);
$router->post('/pay/verify', [PaymentController::class, 'verify']);
$router->post('/pay/summary', [PaymentController::class, 'summary']);
$router->get('/pay/receipt', [PaymentController::class, 'receipt']);
$router->post('/pay/start', [PaymentController::class, 'start']);
$router->post('/pay/notify', [PaymentController::class, 'notify']);
$router->get('/pay/return', [PaymentController::class, 'returnPage']);
$router->get('/pay/cancel', [PaymentController::class, 'cancelPage']);
$router->get('/pay/status', [PaymentController::class, 'status']);

// Payment URL aliases
$router->get('/payment', [PaymentController::class, 'redirectToPay']);
$router->get('/payment/index.php', [PaymentController::class, 'redirectToPay']);
$router->get('/View/payment/index.php', [PaymentController::class, 'redirectToPay']);

// Authentication pages & CSRF-protected endpoints
$router->get('/driver/login', [AuthController::class, 'driverLogin']);
$router->get('/driver/first-login', [AuthController::class, 'driverFirstLogin']);
$router->post('/driver/first-login', [AuthController::class, 'submitDriverFirstLogin']);
$router->get('/owner/login', [AuthController::class, 'ownerLogin']);
$router->get('/owner/first-login', [AuthController::class, 'ownerFirstLogin']);
$router->post('/owner/first-login', [AuthController::class, 'submitOwnerFirstLogin']);
$router->get('/admin/login', [AuthController::class, 'adminLogin']);
$router->post('/auth/driver-login', [AuthController::class, 'submitDriverLogin']);
$router->post('/auth/owner-login', [AuthController::class, 'submitOwnerLogin']);
$router->post('/auth/admin-login', [AuthController::class, 'submitAdminLogin']);
$router->post('/logout', [AuthController::class, 'logout']);
$router->get('/forgot-password', [AuthController::class, 'forgotPassword']);

// Role-protected dashboards
$router->get('/admin/dashboard', [AdminController::class, 'dashboard']);
$router->get('/driver/dashboard', [DriverController::class, 'dashboard']);
$router->get('/driver/payments', [DriverController::class, 'payments']);
$router->get('/driver/trips', [DriverController::class, 'trips']);
$router->get('/driver/profile', [DriverController::class, 'profile']);
$router->get('/owner/dashboard', [OwnerController::class, 'dashboard']);
$router->get('/owner/vehicles', [OwnerController::class, 'vehicles']);
$router->get('/owner/drivers', [OwnerController::class, 'drivers']);
$router->get('/owner/payments', [OwnerController::class, 'payments']);
$router->get('/owner/trips', [OwnerController::class, 'trips']);
$router->get('/owner/profile', [OwnerController::class, 'profile']);
$router->get('/operator/dashboard', [OperatorController::class, 'dashboard']);

// Protected operator sub-sections & registration pages
$router->get('/operator/pax-bill', [OperatorController::class, 'paxBill']);
$router->get('/operator/pax-bill/create', [OperatorController::class, 'paxBill']);
$router->get('/operator/pax-bill/next-vehicle', [OperatorController::class, 'nextPaxVehicle']);
$router->post('/operator/pax-bill', [OperatorController::class, 'storePaxBill']);
$router->post('/operator/rfid-activate', [OperatorController::class, 'rfidActivateTurn']);
$router->post('/api/rfid/activate', [OperatorController::class, 'rfidGateActivate']);
$router->post('/operator/check-in', [OperatorController::class, 'checkInVehicle']);
$router->get('/operator/manual-payment', [OperatorController::class, 'manualPayment']);
$router->post('/operator/manual-payment/lookup', [OperatorController::class, 'lookupManualPaymentOwner']);
$router->post('/operator/manual-payment/finalize', [OperatorController::class, 'finalizeManualPayment']);
$router->get('/operator/manual-payment/bill', [OperatorController::class, 'manualPaymentBill']);
$router->get('/operator/vehicle-reg', [OperatorController::class, 'registration']);
$router->post('/operator/vehicle-reg', [OperatorController::class, 'storeStepRegistration']);
$router->get('/operator/registration', [OperatorController::class, 'registration']);
$router->post('/operator/registration', [OperatorController::class, 'storeStepRegistration']);
$router->post('/operator/vehicle-reg/update', [OperatorController::class, 'updateStepRegistration']);
$router->post('/operator/registration/update', [OperatorController::class, 'updateStepRegistration']);
$router->post('/operator/vehicle-reg/toggle', [OperatorController::class, 'toggleVehicle']);
$router->post('/operator/vehicle-reg/suspend', [OperatorController::class, 'suspendVehicle']);
$router->get('/operator/sale-end', [OperatorController::class, 'saleEnd']);
$router->get('/operator/bills', [OperatorController::class, 'bills']);
$router->get('/operator/bills/{id}', [OperatorController::class, 'billDetail']);
$router->post('/operator/bills/{id}/cancel', [OperatorController::class, 'cancelBill']);
$router->get('/operator/reports', [OperatorController::class, 'reports']);
$router->get('/operator/notifications', [OperatorController::class, 'notifications']);
$router->get('/operator/help', [OperatorController::class, 'help']);
$router->get('/operator/profile', [OperatorController::class, 'profile']);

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