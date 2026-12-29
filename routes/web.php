<?php

declare(strict_types=1);

use App\Controllers\AdminController;
use App\Controllers\AuthController;
use App\Controllers\BookingController;
use App\Controllers\DriverController;
use App\Controllers\DutyManagerController;
use App\Controllers\HomeController;
use App\Controllers\OperatorController;
use App\Controllers\OwnerController;
use App\Controllers\PaymentController;
use App\Controllers\SimulatorController;
use Core\Router;

/** @var Router $router */
// Administrator sign-in is the public landing page.
$router->get('/', [AuthController::class, 'adminLogin']);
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
$router->get('/admin/first-login', [AuthController::class, 'adminFirstLogin']);
$router->post('/admin/first-login', [AuthController::class, 'submitAdminFirstLogin']);
$router->get('/operator/first-login', [AuthController::class, 'operatorFirstLogin']);
$router->post('/operator/first-login', [AuthController::class, 'submitOperatorFirstLogin']);
$router->post('/auth/driver-login', [AuthController::class, 'submitDriverLogin']);
$router->post('/auth/owner-login', [AuthController::class, 'submitOwnerLogin']);
$router->post('/auth/admin-login', [AuthController::class, 'submitAdminLogin']);
$router->post('/logout', [AuthController::class, 'logout']);
$router->get('/forgot-password', [AuthController::class, 'forgotPassword']);

// Role-protected dashboards
$router->get('/admin/dashboard', [AdminController::class, 'dashboard']);
$router->get('/admin/monthly-benchmark', [AdminController::class, 'monthlyBenchmark']);
$router->post('/admin/monthly-benchmark', [AdminController::class, 'updateMonthlyBenchmark']);
$router->get('/admin/monthly-fee', [AdminController::class, 'monthlyFee']);
$router->post('/admin/monthly-fee', [AdminController::class, 'updateMonthlyFee']);
$router->get('/admin/settings', [AdminController::class, 'settings']);
$router->get('/admin/settings/create', [AdminController::class, 'createSetting']);
$router->post('/admin/settings/create', [AdminController::class, 'storeSetting']);
$router->post('/admin/settings/update', [AdminController::class, 'updateSetting']);
$router->post('/admin/settings/delete', [AdminController::class, 'deleteSetting']);
$router->post('/admin/settings', [AdminController::class, 'storeSetting']);
$router->post('/admin/monthly-income', [AdminController::class, 'updateMonthlyBenchmark']);
$router->get('/admin/operators', [AdminController::class, 'operators']);
$router->get('/admin/operators/create', [AdminController::class, 'createOperator']);
$router->post('/admin/operators', [AdminController::class, 'storeOperator']);
$router->post('/admin/operators/action', [AdminController::class, 'operatorAction']);
$router->get('/admin/password-resets', [AdminController::class, 'passwordResets']);
$router->post('/admin/password-resets/reset', [AdminController::class, 'resetOperatorPassword']);
$router->post('/admin/password-resets/service-no', [AdminController::class, 'setOperatorServiceNo']);
$router->get('/admin/sale-approvals', [AdminController::class, 'saleApprovals']);
$router->get('/admin/sale-approvals/{id}', [AdminController::class, 'saleDetail']);
$router->get('/admin/sales', [AdminController::class, 'sales']);
$router->post('/admin/sales/start', [AdminController::class, 'startFirstShift']);
$router->post('/admin/sales/{id}/approve', [AdminController::class, 'approveSale']);

// Duty Manager portal
$router->get('/duty/approvals', [DutyManagerController::class, 'approvals']);
$router->get('/duty/approvals/show', [DutyManagerController::class, 'show']);
$router->post('/duty/approvals/approve', [DutyManagerController::class, 'approve']);
$router->post('/duty/approvals/send-back', [DutyManagerController::class, 'sendBack']);
$router->get('/duty/reports', [DutyManagerController::class, 'reports']);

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
$router->post('/operator/sale-end/start', [OperatorController::class, 'startFirstShift']);
$router->post('/operator/sale-end/close', [OperatorController::class, 'closeShift']);
$router->post('/operator/sale-end/manual', [OperatorController::class, 'storeManualSale']);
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

// Live DB Turn Cycle Simulator (Admin / Operator login required; cycle-only DB checks)
$router->get('/simulator', [SimulatorController::class, 'index']);
$router->get('/simulator/api/state', [SimulatorController::class, 'state']);
$router->get('/simulator/api/preview', [SimulatorController::class, 'preview']);
$router->post('/simulator/api/dispatch', [SimulatorController::class, 'dispatch']);
$router->post('/simulator/api/check-in', [SimulatorController::class, 'checkIn']);
$router->post('/simulator/api/check-in-all', [SimulatorController::class, 'checkInAll']);
$router->post('/simulator/api/cancel', [SimulatorController::class, 'cancel']);
$router->post('/simulator/api/register', [SimulatorController::class, 'register']);
$router->post('/simulator/api/vehicle-status', [SimulatorController::class, 'vehicleStatus']);
$router->post('/simulator/api/driver-status', [SimulatorController::class, 'driverStatus']);
$router->post('/simulator/api/permit', [SimulatorController::class, 'permit']);
$router->post('/simulator/api/reset-income', [SimulatorController::class, 'resetIncome']);
$router->post('/simulator/api/benchmark', [SimulatorController::class, 'benchmark']);
$router->post('/simulator/api/cleanup', [SimulatorController::class, 'cleanup']);