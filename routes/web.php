<?php

use Illuminate\Support\Facades\Route;
use Livewire\Volt\Volt;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use App\Http\Controllers\MedicalHistoryDocumentController;
use App\Http\Controllers\DeliveryReportController;
use App\Http\Controllers\SupplyOrderController;
use App\Http\Controllers\StaffPaymentController;

Route::get('/', function () {
    return redirect()->route('login');
});

Volt::route('/dashboard', 'dashboard')
    ->middleware(['auth', 'verified'])
    ->name('dashboard');

Route::middleware(['auth'])->group(function () {
    // Rutas para Médicos, Recepción y Farmacia
    // Rutas para todos los roles autorizados (incluyendo Farmacia para ver pacientes)
    Route::middleware(['role:super_admin,admin,doctor,receptionist,pharmacist,nurse'])->group(function () {
        Volt::route('/patients', 'patients.index')->name('patients.index');
        Volt::route('/patients/{patient}', 'patients.show')->name('patients.show');
    });

    // Rutas EXCLUYENDO Farmacia (Citas Médicas)
    Route::middleware(['role:super_admin,admin,doctor,receptionist,nurse'])->group(function () {
        Volt::route('/appointments', 'appointments.index')->name('appointments.index');
        Volt::route('/queue', 'queue.index')->name('queue.index');
    });

    // Rutas para Médicos y Admin (NO Recepción, NO Farmacia)
    Route::middleware(['role:super_admin,admin,doctor,nurse'])->group(function () {
        Volt::route('/medical-histories', 'medical-histories.index')->name('medical-histories.index');
    });

    // Rutas restringidas (Solo Admin + Farmacéutico para insumos)
    Route::middleware(['role:super_admin,admin'])->group(function () {
        Volt::route('/users', 'users.index')->name('users.index');
        Volt::route('/medical-specialties', 'medical-specialties.index')->name('medical-specialties.index');
        Volt::route('/medical-doctors', 'medical-doctors.index')->name('medical-doctors.index');
        Volt::route('/consulting-rooms', 'consulting-rooms.index')->name('consulting-rooms.index');
        Volt::route('/cash', 'cash.index')->name('cash.index');
        Volt::route('/staff-payments', 'staff-payments.index')->name('staff-payments.index');
        Route::get('/staff-payments/{payment}/print', [StaffPaymentController::class, 'print'])->name('staff-payments.print');
        Volt::route('/reports', 'reports.index')->name('reports.index');
    });

    Route::middleware(['role:doctor,admin,super_admin'])->group(function () {
        Volt::route('/medical-profile/{user?}', 'medical-doctors.profile')->name('medical-doctors.profile');
    });

    Route::middleware(['role:super_admin,admin,pharmacist,nurse'])->group(function () {
        Volt::route('/supplies', 'supplies.index')->name('supplies.index');
    });

    // Inventario: órdenes de entrada y salida, solo administración
    Route::middleware(['role:super_admin,admin'])->group(function () {
        Volt::route('/supply-orders', 'supply-orders.index')->name('supply-orders.index');
        Route::get('/supply-orders/{order}/print', [SupplyOrderController::class, 'print'])->name('supply-orders.print');
    });

    // Récipes por despachar en la farmacia de la fundación
    Route::middleware(['role:super_admin,admin,pharmacist'])->group(function () {
        Volt::route('/prescriptions', 'prescriptions.index')->name('prescriptions.index');
        Route::get('/prescriptions/report', DeliveryReportController::class)->name('prescriptions.report');
    });

    // Impresión: la ordena el médico tratante (admins pueden reimprimir). Permiso fino en el controlador.
    Route::middleware(['role:super_admin,admin,doctor'])->group(function () {
        Route::get('/medical-histories/{history}/print/{documents}', [MedicalHistoryDocumentController::class, 'print'])
            ->name('medical-histories.print');
    });

    // Exámenes adjuntos (permiso fino en el controlador)
    Route::middleware(['role:super_admin,admin,doctor,nurse'])->group(function () {
        Route::get('/medical-attachments/{attachment}', [MedicalHistoryDocumentController::class, 'attachment'])
            ->name('medical-attachments.show');
    });

    Route::post('logout', function (Request $request) {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        return redirect('/');
    })->name('logout');
});

Route::view('profile', 'profile')
    ->middleware(['auth'])
    ->name('profile');

require __DIR__ . '/auth.php';
