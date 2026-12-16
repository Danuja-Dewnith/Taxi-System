<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Models\Booking;
use Core\Controller;

class BookingController extends Controller
{
    private Booking $bookingModel;

    public function __construct(array $appConfig = [], string $basePath = '')
    {
        parent::__construct($appConfig, $basePath);
        $this->bookingModel = new Booking();
    }

    public function index(): void
    {
        $this->requireAnyRole(['operator', 'admin']);

        $statusFilter = isset($_GET['status']) && is_string($_GET['status']) ? trim($_GET['status']) : '';
        if ($statusFilter !== '' && !in_array($statusFilter, Booking::STATUSES, true)) {
            $statusFilter = '';
        }

        $summary = $this->bookingModel->summaryCounts();
        $bookings = $this->bookingModel->all($statusFilter !== '' ? $statusFilter : null);

        $this->render('bookings/index', [
            'pageTitle' => 'Taxi Bookings',
            'bookings' => $bookings,
            'summary' => $summary,
            'activeStatus' => $statusFilter,
            'statuses' => Booking::STATUSES,
            'vehicleTypes' => Booking::VEHICLE_TYPES,
            'usingSampleData' => $this->bookingModel->isUsingSampleData(),
        ]);
    }

    public function create(): void
    {
        $this->requireAnyRole(['operator', 'admin']);

        $this->render('bookings/create', [
            'pageTitle' => 'New Taxi Booking',
            'vehicleTypes' => Booking::VEHICLE_TYPES,
            'baseFares' => Booking::BASE_FARES,
            'errors' => [],
            'old' => [
                'passenger_name' => '',
                'passenger_phone' => '',
                'pickup_location' => '',
                'dropoff_location' => '',
                'vehicle_type' => 'sedan',
                'pickup_time' => date('Y-m-d\TH:i', strtotime('+30 minutes')),
                'notes' => '',
            ],
        ]);
    }

    public function store(): void
    {
        $this->requireAnyRole(['operator', 'admin']);

        $token = isset($_POST['_token']) && is_string($_POST['_token']) ? $_POST['_token'] : null;
        if (!$this->verifyCsrf($token)) {
            $this->redirect('/bookings/create', 'error', 'Invalid form token. Please try again.');
        }

        $input = [
            'passenger_name' => trim((string) ($_POST['passenger_name'] ?? '')),
            'passenger_phone' => trim((string) ($_POST['passenger_phone'] ?? '')),
            'pickup_location' => trim((string) ($_POST['pickup_location'] ?? '')),
            'dropoff_location' => trim((string) ($_POST['dropoff_location'] ?? '')),
            'vehicle_type' => trim((string) ($_POST['vehicle_type'] ?? 'sedan')),
            'pickup_time' => trim((string) ($_POST['pickup_time'] ?? '')),
            'notes' => trim((string) ($_POST['notes'] ?? '')),
        ];

        $errors = [];
        if ($input['passenger_name'] === '') {
            $errors['passenger_name'] = 'Passenger name is required.';
        }
        if ($input['passenger_phone'] === '') {
            $errors['passenger_phone'] = 'Phone number is required.';
        }
        if ($input['pickup_location'] === '') {
            $errors['pickup_location'] = 'Pickup location is required.';
        }
        if ($input['dropoff_location'] === '') {
            $errors['dropoff_location'] = 'Drop-off location is required.';
        }
        if (!array_key_exists($input['vehicle_type'], Booking::VEHICLE_TYPES)) {
            $errors['vehicle_type'] = 'Please select a valid vehicle type.';
        }
        $formattedTime = str_replace('T', ' ', $input['pickup_time']);
        if (strlen($formattedTime) === 16) {
            $formattedTime .= ':00';
        }
        if ($input['pickup_time'] === '') {
            $errors['pickup_time'] = 'Pickup date and time is required.';
        } elseif (strtotime($formattedTime) === false) {
            $errors['pickup_time'] = 'Please enter a valid pickup date and time.';
        }

        if ($errors !== []) {
            http_response_code(422);
            $this->render('bookings/create', [
                'pageTitle' => 'New Taxi Booking',
                'vehicleTypes' => Booking::VEHICLE_TYPES,
                'baseFares' => Booking::BASE_FARES,
                'errors' => $errors,
                'old' => $input,
            ]);
            return;
        }

        $input['pickup_time'] = date('Y-m-d H:i:s', strtotime($formattedTime));

        $bookingId = $this->bookingModel->createBooking($input);

        $this->redirect(
            '/bookings/' . $bookingId,
            'success',
            'Booking created successfully.'
        );
    }

    public function show(string $id): void
    {
        $this->requireAnyRole(['operator', 'admin']);

        if (!ctype_digit($id)) {
            $this->redirect('/bookings', 'error', 'Booking not found.');
        }

        $booking = $this->bookingModel->findBooking((int) $id);
        if ($booking === null) {
            $this->redirect('/bookings', 'error', 'Booking #' . $id . ' was not found.');
        }

        $this->render('bookings/show', [
            'pageTitle' => 'Booking ' . (string) $booking['booking_code'],
            'booking' => $booking,
            'vehicleTypes' => Booking::VEHICLE_TYPES,
            'usingSampleData' => $this->bookingModel->isUsingSampleData(),
        ]);
    }
}
