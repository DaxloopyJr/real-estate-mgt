<?php

use App\Http\Controllers\AdminController;
use App\Http\Controllers\AssistantController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\BusinessController;
use App\Http\Controllers\CommunicationController;
use App\Http\Controllers\CommunityController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DocumentController;
use App\Http\Controllers\FinanceController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\InspectionController;
use App\Http\Controllers\InvoiceController;
use App\Http\Controllers\LeaseController;
use App\Http\Controllers\LocaleController;
use App\Http\Controllers\LocationController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\OperationsController;
use App\Http\Controllers\PropertyController;
use App\Http\Controllers\PublicApplicationController;
use App\Http\Controllers\PublicMediaController;
use App\Http\Controllers\RepairController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\TenantController;
use App\Http\Controllers\UnitController;
use Illuminate\Support\Facades\Route;

Route::get('/', HomeController::class)->name('home');
Route::get('/manifest.webmanifest', [HomeController::class, 'manifest'])->name('manifest');
Route::get('/offline', [HomeController::class, 'offline'])->name('offline');
Route::get('/pages/{slug}', [HomeController::class, 'page'])->name('public.pages.show');
Route::post('/locale', LocaleController::class)->name('locale.update');
Route::get('/media/{path}', PublicMediaController::class)->where('path', '.+')->name('public.media');
Route::get('/properties/{property}/units/{unit}/apply', [PublicApplicationController::class, 'create'])->name('public.applications.create');
Route::post('/properties/{property}/units/{unit}/apply', [PublicApplicationController::class, 'store'])->name('public.applications.store');
Route::get('/pay/{token}', [InvoiceController::class, 'publicShow'])->name('pay.public');
Route::post('/pay/{token}', [InvoiceController::class, 'publicPay'])->name('pay.public.store');
Route::get('/lease-offer/{token}', [LeaseController::class, 'publicOffer'])->name('lease.offer');
Route::post('/lease-offer/{token}', [LeaseController::class, 'respondOffer'])->name('lease.offer.respond');

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'create'])->name('login');
    Route::post('/login', [AuthController::class, 'store'])->name('login.store');
    Route::get('/forgot-password', [AuthController::class, 'forgot'])->name('password.request');
    Route::post('/forgot-password', [AuthController::class, 'sendResetLink'])->name('password.email');
    Route::get('/reset-password/{token}', [AuthController::class, 'reset'])->name('password.reset');
    Route::post('/reset-password', [AuthController::class, 'updatePassword'])->name('password.update');
});

Route::middleware('auth')->group(function () {
    Route::post('/logout', [AuthController::class, 'destroy'])->name('logout');
    Route::get('/dashboard', DashboardController::class)->name('dashboard');
    Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::post('/notifications/read-all', [NotificationController::class, 'readAll'])->name('notifications.read');
    Route::post('/notifications/subscribe', [NotificationController::class, 'subscribe'])->name('notifications.subscribe');
    Route::get('/locations/regions', [LocationController::class, 'regions'])->name('locations.regions');
    Route::get('/locations/children', [LocationController::class, 'children'])->name('locations.children');

    Route::middleware('role:owner,staff,tenant,landlord,maintainer')->group(function () {
        Route::get('/invoices', [InvoiceController::class, 'index'])->name('invoices.index');
        Route::get('/invoices/create', [InvoiceController::class, 'create'])->name('invoices.create')->middleware('role:owner,staff');
        Route::post('/invoices', [InvoiceController::class, 'store'])->name('invoices.store')->middleware('role:owner,staff');
        Route::get('/invoices/{invoice}', [InvoiceController::class, 'show'])->name('invoices.show');
        Route::post('/invoices/{invoice}/pay', [InvoiceController::class, 'pay'])->name('invoices.pay');
        Route::get('/invoices/{invoice}/receipt', [InvoiceController::class, 'receipt'])->name('invoices.receipt');
        Route::post('/leases/{lease}/autopay', [InvoiceController::class, 'autopay'])->name('leases.autopay')->middleware('role:tenant');
        Route::get('/leases', [LeaseController::class, 'index'])->name('leases.index');
        Route::post('/leases/{lease}/offer', [LeaseController::class, 'createOffer'])->name('leases.offer')->middleware('role:owner,staff');
        Route::get('/agreements/{agreement}', [LeaseController::class, 'agreement'])->name('agreements.show');
        Route::post('/agreements/{agreement}/sign', [LeaseController::class, 'sign'])->name('agreements.sign')->middleware('role:tenant');
        Route::patch('/agreements/{agreement}/content', [LeaseController::class, 'updateAgreement'])->name('agreements.update')->middleware('role:owner');
        Route::post('/agreements/{agreement}/owner-sign', [LeaseController::class, 'signAsOwner'])->name('agreements.owner-sign')->middleware('role:owner');
        Route::get('/agreements/{agreement}/pdf', [LeaseController::class, 'agreementPdf'])->name('agreements.pdf');
    });

    Route::middleware('role:owner,staff,tenant,maintainer,landlord')->group(function () {
        Route::get('/repairs', [RepairController::class, 'index'])->name('repairs.index');
        Route::get('/repairs/create', [RepairController::class, 'create'])->name('repairs.create')->middleware('role:tenant');
        Route::post('/repairs', [RepairController::class, 'store'])->name('repairs.store')->middleware('role:tenant');
        Route::get('/repairs/{repair}', [RepairController::class, 'show'])->name('repairs.show');
        Route::patch('/repairs/{repair}', [RepairController::class, 'update'])->name('repairs.update')->middleware('role:owner,staff,maintainer');
        Route::post('/repairs/{repair}/rating', [RepairController::class, 'rate'])->name('repairs.rate')->middleware('role:tenant');
        Route::get('/inspections', [InspectionController::class, 'index'])->name('inspections.index');
        Route::post('/inspections', [InspectionController::class, 'store'])->name('inspections.store')->middleware('role:owner,staff');
        Route::patch('/inspections/{inspection}', [InspectionController::class, 'update'])->name('inspections.update')->middleware('role:owner,staff,maintainer');
        Route::post('/inspections/{inspection}/sign', [InspectionController::class, 'sign'])->name('inspections.sign')->middleware('role:tenant');
        Route::get('/documents', [DocumentController::class, 'index'])->name('documents.index');
        Route::post('/documents', [DocumentController::class, 'store'])->name('documents.store')->middleware('role:owner,staff,tenant');
        Route::get('/documents/{document}/download', [DocumentController::class, 'download'])->name('documents.download');
        Route::get('/notices', [CommunicationController::class, 'notices'])->name('notices.index');
        Route::get('/support', [CommunicationController::class, 'support'])->name('support.index');
        Route::post('/support', [CommunicationController::class, 'storeSupport'])->name('support.store');
        Route::get('/support/{ticket}', [CommunicationController::class, 'showSupport'])->name('support.show');
        Route::post('/support/{ticket}/reply', [CommunicationController::class, 'replySupport'])->name('support.reply');
        Route::patch('/support/{ticket}', [CommunicationController::class, 'updateSupport'])->name('support.update')->middleware('role:owner,staff');
    });

    Route::middleware('role:owner,staff,landlord')->group(function () {
        Route::get('/properties', [PropertyController::class, 'index'])->name('properties.index')->middleware('module:properties');
        Route::get('/collections', [BusinessController::class, 'collections'])->name('collections.index');
        Route::post('/collections/{invoice}/remind', [BusinessController::class, 'remind'])->name('collections.remind');
    });

    Route::middleware('role:owner,staff')->group(function () {
        Route::post('/properties', [PropertyController::class, 'store'])->name('properties.store')->middleware('module:properties');
        Route::get('/properties/{property}/edit', [PropertyController::class, 'edit'])->name('properties.edit')->middleware('module:properties');
        Route::patch('/properties/{property}', [PropertyController::class, 'update'])->name('properties.update')->middleware('module:properties');
        Route::delete('/properties/{property}', [PropertyController::class, 'destroy'])->name('properties.destroy')->middleware('module:properties');
        Route::post('/properties/{property}/units', [PropertyController::class, 'bulkUnits'])->name('properties.units')->middleware('module:properties');
        Route::post('/properties/description-draft', [PropertyController::class, 'descriptionDraft'])->name('properties.description')->middleware('module:properties');
        Route::get('/units', [UnitController::class, 'index'])->name('units.index')->middleware('module:units');
        Route::post('/units', [UnitController::class, 'store'])->name('units.store')->middleware('module:units');
        Route::patch('/units/{unit}', [UnitController::class, 'update'])->name('units.update')->middleware('module:units');
        Route::delete('/units/{unit}', [UnitController::class, 'destroy'])->name('units.destroy')->middleware('module:units');
        Route::get('/tenants', [TenantController::class, 'index'])->name('tenants.index')->middleware('module:tenants');
        Route::post('/tenants', [TenantController::class, 'store'])->name('tenants.store')->middleware('module:tenants');
        Route::get('/tenants/{tenant}', [TenantController::class, 'show'])->name('tenants.show')->middleware('module:tenants');
        Route::get('/tenants/{tenant}/photo', [TenantController::class, 'photo'])->name('tenants.photo')->middleware('module:tenants');
        Route::patch('/tenants/{tenant}', [TenantController::class, 'update'])->name('tenants.update')->middleware('module:tenants');
        Route::delete('/tenants/{tenant}', [TenantController::class, 'destroy'])->name('tenants.destroy')->middleware('module:tenants');
        Route::get('/agreements', [LeaseController::class, 'agreements'])->name('agreements.index')->middleware('module:leasing');
        Route::get('/lease-offers', [LeaseController::class, 'offers'])->name('lease-offers.index')->middleware('module:leasing');
        Route::get('/rent-reviews', [LeaseController::class, 'rentReviews'])->name('rent-reviews.index')->middleware('module:leasing');
        Route::post('/rent-reviews', [LeaseController::class, 'storeRentReview'])->name('rent-reviews.store')->middleware('module:leasing');
        Route::patch('/rent-reviews/{review}', [LeaseController::class, 'updateRentReview'])->name('rent-reviews.update')->middleware('module:leasing');
        Route::get('/expenses', [BusinessController::class, 'expenses'])->name('expenses.index')->middleware('module:finance');
        Route::post('/expenses', [BusinessController::class, 'storeExpense'])->name('expenses.store')->middleware('module:finance');
        Route::get('/utilities', [FinanceController::class, 'utilities'])->name('utilities.index')->middleware('module:finance');
        Route::post('/utilities', [FinanceController::class, 'storeUtility'])->name('utilities.store')->middleware('module:finance');
        Route::post('/utilities/{bill}/invoice', [FinanceController::class, 'invoiceUtility'])->name('utilities.invoice')->middleware('module:finance');
        Route::get('/bank-reconciliation', [FinanceController::class, 'banking'])->name('banking.index')->middleware('module:finance');
        Route::post('/bank-reconciliation', [FinanceController::class, 'storeBankTransaction'])->name('banking.store')->middleware('module:finance');
        Route::post('/bank-reconciliation/import', [FinanceController::class, 'importBankTransactions'])->name('banking.import')->middleware('module:finance');
        Route::get('/bank-reconciliation/export', [FinanceController::class, 'exportStatement'])->name('banking.export')->middleware('module:finance');
        Route::post('/bank-reconciliation/{transaction}/match', [FinanceController::class, 'reconcile'])->name('banking.reconcile')->middleware('module:finance');
        Route::get('/maintainers', [OperationsController::class, 'maintainers'])->name('maintainers.index')->middleware('module:maintenance');
        Route::post('/maintainers', [OperationsController::class, 'storeMaintainer'])->name('maintainers.store')->middleware('module:maintenance');
        Route::patch('/maintainers/{maintainer}', [OperationsController::class, 'updateMaintainer'])->name('maintainers.update')->middleware('module:maintenance');
        Route::get('/maintainers/{maintainer}/photo', [OperationsController::class, 'maintainerPhoto'])->name('maintainers.photo')->middleware('module:maintenance');
        Route::get('/maintainers/{maintainer}/documents/{document}', [OperationsController::class, 'downloadMaintainerDocument'])->name('maintainers.documents.download')->middleware('module:maintenance');
        Route::get('/calendar', [OperationsController::class, 'calendar'])->name('calendar.index')->middleware('module:maintenance');
        Route::get('/applications', [BusinessController::class, 'applications'])->name('applications.index')->middleware('module:leasing');
        Route::post('/applications/{application}/approve', [BusinessController::class, 'approveApplication'])->name('applications.approve')->middleware('module:leasing');
        Route::get('/applications/{application}/documents/{document}', [PublicApplicationController::class, 'download'])->name('applications.documents.download')->middleware('module:leasing');
        Route::patch('/leads/{lead}', [BusinessController::class, 'updateLead'])->name('leads.update')->middleware('module:leasing');
        Route::get('/reports', [ReportController::class, 'index'])->name('reports.index')->middleware('module:reports');
        Route::get('/reports/export/{report}', [ReportController::class, 'export'])->name('reports.export')->middleware('module:reports');
        Route::get('/reports/{report}', [ReportController::class, 'show'])->name('reports.show')->middleware('module:reports');
        Route::get('/settings', [BusinessController::class, 'settings'])->name('settings.index')->middleware('module:administration');
        Route::patch('/settings', [BusinessController::class, 'updateSettings'])->name('settings.update')->middleware('module:administration');
        Route::get('/admin/master-data', [AdminController::class, 'masterData'])->name('admin.master-data')->middleware('module:administration');
        Route::post('/admin/master-data', [AdminController::class, 'storeMasterData'])->name('admin.master-data.store')->middleware('module:administration');
        Route::patch('/admin/master-data/{item}', [AdminController::class, 'updateMasterData'])->name('admin.master-data.update')->middleware('module:administration');
        Route::delete('/admin/master-data/{item}', [AdminController::class, 'destroyMasterData'])->name('admin.master-data.destroy')->middleware('module:administration');
        Route::get('/admin/users', [AdminController::class, 'users'])->name('admin.users')->middleware('module:administration');
        Route::post('/admin/users', [AdminController::class, 'storeUser'])->name('admin.users.store')->middleware('module:administration');
        Route::patch('/admin/users/{user}', [AdminController::class, 'updateUser'])->name('admin.users.update')->middleware('module:administration');
        Route::post('/admin/roles', [AdminController::class, 'storeRole'])->name('admin.roles.store')->middleware('module:administration');
        Route::patch('/admin/roles/{role}', [AdminController::class, 'updateRole'])->name('admin.roles.update')->middleware('module:administration');
        Route::get('/admin/activity', [AdminController::class, 'activity'])->name('admin.activity')->middleware('module:administration');
        Route::get('/admin/website', [AdminController::class, 'website'])->name('admin.website')->middleware('module:administration');
        Route::post('/admin/pages', [AdminController::class, 'storePage'])->name('admin.pages.store')->middleware('module:administration');
        Route::patch('/admin/pages/{page}', [AdminController::class, 'updatePage'])->name('admin.pages.update')->middleware('module:administration');
        Route::post('/admin/posts', [AdminController::class, 'storePost'])->name('admin.posts.store')->middleware('module:administration');
        Route::patch('/admin/posts/{post}', [AdminController::class, 'updatePost'])->name('admin.posts.update')->middleware('module:administration');
        Route::delete('/admin/posts/{post}', [AdminController::class, 'destroyPost'])->name('admin.posts.destroy')->middleware('module:administration');
        Route::post('/admin/content', [AdminController::class, 'storeContent'])->name('admin.content.store')->middleware('module:administration');
        Route::patch('/admin/content/{content}', [AdminController::class, 'updateContent'])->name('admin.content.update')->middleware('module:administration');
        Route::delete('/admin/content/{content}', [AdminController::class, 'destroyContent'])->name('admin.content.destroy')->middleware('module:administration');
    });

    Route::middleware('role:owner,staff,tenant,maintainer,landlord')->group(function () {
        Route::get('/messages', [CommunicationController::class, 'messages'])->name('communication.messages');
        Route::post('/messages', [CommunicationController::class, 'sendMessage'])->name('communication.messages.send');
    });
    Route::get('/contact-diary', [CommunicationController::class, 'diary'])->name('communication.diary')->middleware('role:owner,staff')->middleware('module:communication');
    Route::post('/contact-diary', [CommunicationController::class, 'storeDiary'])->name('communication.diary.store')->middleware('role:owner,staff')->middleware('module:communication');
    Route::get('/reviews', [CommunicationController::class, 'reviews'])->name('reviews.index')->middleware('role:owner,staff,tenant');
    Route::post('/reviews', [CommunicationController::class, 'storeReview'])->name('reviews.store')->middleware('role:tenant');
    Route::patch('/reviews/{review}', [CommunicationController::class, 'updateReview'])->name('reviews.update')->middleware('role:owner,staff')->middleware('module:communication');

    Route::middleware('role:owner,staff,tenant')->group(function () {
        Route::get('/community', [CommunityController::class, 'index'])->name('community.index');
        Route::post('/community/notices', [CommunityController::class, 'storeNotice'])->name('community.notices')->middleware('role:owner,staff');
        Route::post('/community/bookings', [CommunityController::class, 'book'])->name('community.book')->middleware('role:tenant');
        Route::post('/community/visitors', [CommunityController::class, 'visitor'])->name('community.visitors')->middleware('role:tenant');
        Route::post('/community/gate/{code}', [CommunityController::class, 'gateCheck'])->name('community.gate')->middleware('role:owner,staff');
        Route::post('/community/polls/{poll}', [CommunityController::class, 'vote'])->name('community.vote')->middleware('role:tenant');
    });

    Route::get('/assistant', [AssistantController::class, 'index'])->name('assistant.index')->middleware('role:tenant');
    Route::post('/assistant', [AssistantController::class, 'respond'])->name('assistant.respond')->middleware('role:tenant');
    Route::post('/admin/organizations', [BusinessController::class, 'createOrganization'])->name('admin.organizations')->middleware('role:super_admin')->middleware('module:administration');
    Route::post('/admin/workspaces/{organization}/open', [AdminController::class, 'openWorkspace'])->name('admin.workspaces.open')->middleware('role:super_admin')->middleware('module:administration');
    Route::post('/admin/workspaces/exit', [AdminController::class, 'exitWorkspace'])->name('admin.workspaces.exit')->middleware('role:super_admin')->middleware('module:administration');
});
