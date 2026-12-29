<?php

use App\Http\Controllers\ApprovalController;
use App\Http\Controllers\AttendanceController;
use App\Http\Controllers\Admin\SihtericaAuditController;
use App\Http\Controllers\Admin\UserPagesController;
use App\Http\Controllers\EmployeeController;
use App\Http\Controllers\HolidayController;
use App\Http\Controllers\HR\AnnualLeaveApiController;
use App\Http\Controllers\HR\AnnualLeaveDecisionPagesController;
use App\Http\Controllers\KapijaController;
use App\Http\Controllers\HR\AnnualLeaveUsagePagesController;
use App\Http\Controllers\HR\AutoPassApprovalPagesController;
use App\Http\Controllers\HR\BulkDayStatusPagesController;
use App\Http\Controllers\HR\DepartmentShiftPagesController;
use App\Http\Controllers\HR\EmployeePagesController;
use App\Http\Controllers\HR\OvertimeApprovalPagesController;
use App\Http\Controllers\HR\OvertimePagesController;
use App\Http\Controllers\HR\OvertimeUsagePagesController;
use App\Http\Controllers\HR\PassGridPagesController;
use App\Http\Controllers\HR\PassSummaryPagesController;
use App\Http\Controllers\HR\SihtericaController;
use App\Http\Controllers\HR\StimulationPagesController;
use App\Http\Controllers\HR\SickLeavePagesController;
use App\Http\Controllers\HR\TravelOrderPagesController;
use App\Http\Controllers\LeaveController;
use App\Http\Controllers\PartnerController;
use App\Http\Controllers\PassController;
use App\Http\Controllers\PreglediController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\ProductionOrderController;
use App\Http\Controllers\ProductionPlanningController;
use App\Http\Controllers\ProductsController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ReportsController;
use App\Http\Controllers\Rizici\RiskAccessSettingsController;
use App\Http\Controllers\Rizici\RiskAssessmentPagesController;
use App\Http\Controllers\Rizici\RiskDepartmentEntryController;
use App\Http\Controllers\Rizici\RiskItemPagesController;
use App\Http\Controllers\Rizici\RiskReportPagesController;
use App\Http\Controllers\Rizici\RiskSettingsPagesController;
use App\Http\Controllers\TrecaLica\AnnouncementController;
use App\Http\Controllers\TrecaLica\EmergencyRequestController;
use App\Http\Controllers\TrecaLica\ExternalCompanyController;
use App\Http\Controllers\TrecaLica\GateController;
use App\Http\Controllers\TrecaLica\SettingsController as TrecaLicaSettingsController;
use App\Http\Controllers\TrecaLica\ThirdPartyController;
use App\Http\Controllers\TrecaLica\VisitLogController;
use App\Http\Controllers\UpcomingExamsController;
use App\Services\OvertimeService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Sekcije:
|   1. Općenito (dashboard, profil, privatnost)
|   2. Admin
|   3. PPZ / ZNR (+ procjena rizika, treća lica)
|   4. Proizvodnja (planiranje)
|   5. Prodaja (dashboard, izvještaji, proizvodi, kupci, nalozi, odobrenja)
|   6. Resursi, izlaznice, HR
|   7. API endpointi (liste proizvoda, CE oznaka)
|   8. Signed email linkovi
|
*/

// ╔═══════════════════════════════════════════════════════════════════════╗
// ║  1. OPĆENITO — dashboard, profil, privatnost                       ║
// ╚═══════════════════════════════════════════════════════════════════════╝

Route::get('/', function () {
    return Inertia::render('Dashboard');
})->middleware(['auth']);

Route::get('/dashboard', function () {
    return redirect('/');
})->middleware(['auth', 'verified'])->name('dashboard');

Route::get('/private', function () {
    return Inertia::render('PrivacyPolicy');
})->middleware(['auth'])->name('private');

Route::middleware(['auth'])->group(function () {
    Route::get('/kapija', [KapijaController::class, 'index'])
    ->middleware(['adminOrFunkcije:HR, Šef HR, Kapija, Šef PPZ'])
    ->name('kapija');
    Route::get('/kapija/data', [KapijaController::class, 'data'])->name('kapija.data');
    Route::get('/kapija/poredjenje', [KapijaController::class, 'poredjenje'])
    ->middleware(['adminOrFunkcije:HR, Šef HR, Kapija, Šef PPZ'])
    ->name('kapija.poredjenje');
});

// ╔═══════════════════════════════════════════════════════════════════════╗
// ║  2. ADMIN                                                          ║
// ╚═══════════════════════════════════════════════════════════════════════╝

Route::middleware(['auth', 'adminOnly'])->prefix('admin')->group(function () {
    Route::get('/', function () {
        return Inertia::render('Admin/Dashboard');
    })->name('admin.dashboard');

    Route::get('/sihterica-audit', [SihtericaAuditController::class, 'index'])
        ->name('admin.sihterica-audit');

    Route::get('/korisnici', [UserPagesController::class, 'index'])
        ->name('admin.korisnici');
    Route::post('/korisnici', [UserPagesController::class, 'store'])
        ->name('admin.korisnici.store');
    Route::put('/korisnici/{user}', [UserPagesController::class, 'update'])
        ->name('admin.korisnici.update');
    Route::put('/korisnici/{user}/lozinka', [UserPagesController::class, 'resetPassword'])
        ->name('admin.korisnici.lozinka');
});

// ╔═══════════════════════════════════════════════════════════════════════╗
// ║  3. PPZ / ZNR                                                      ║
// ╚═══════════════════════════════════════════════════════════════════════╝

Route::middleware(['auth', 'adminOrFunkcije:Šef PPZ,PPZ'])->group(function () {
    Route::get('/ppz/dashboard', function () {
        return Inertia::render('PPZ/Dashboard');
    })->name('ppz.dashboard');

    Route::get('/pregledi/index', [PreglediController::class, 'index'])->name('pregledi.index');
    Route::get('/pregledi/upcoming', [PreglediController::class, 'reportUpcoming'])->name('pregledi.upcoming');
    Route::get('/pregledi/nextMonth', [PreglediController::class, 'reportUpcomingNextMonth'])->name('pregledi.nextMonth');
    Route::get('/pregledi/kontrolni', function () {
        return Inertia::render('Pregledi/KontrolniPregledi');
    })->name('pregledi.kontrolni');
    Route::get('/pregledi/za-sedam-dana', [PreglediController::class, 'zaSedamDana']);

    Route::get('/ppz/izvjestaj-pregledi', function () {
        return Inertia::render('PPZ/IzvjestajPregledi');
    })->name('ppz.izvjestajPregledi');

    Route::get('/send-pregledi-email', [UpcomingExamsController::class, 'send']);
});

// ╔═══════════════════════════════════════════════════════════════════════╗
// ║  PROCJENA RIZIKA                                                   ║
// ╚═══════════════════════════════════════════════════════════════════════╝

// Postavke (šifarnik procesa) — registrovano prije /rizici/{riskAssessment}.
Route::middleware(['auth', 'adminOrFunkcije:Šef službe za SZOI'])->prefix('rizici/postavke')->name('rizici.postavke.')->group(function () {
    Route::get('/', [RiskSettingsPagesController::class, 'index'])->name('index');
    Route::post('/procesi', [RiskSettingsPagesController::class, 'storeProcess'])->name('procesi.store');
    Route::put('/procesi/{riskProcess}', [RiskSettingsPagesController::class, 'updateProcess'])->name('procesi.update');
    Route::delete('/procesi/{riskProcess}', [RiskSettingsPagesController::class, 'destroyProcess'])->name('procesi.destroy');

    Route::post('/pristup', [RiskAccessSettingsController::class, 'store'])->name('pristup.store');
    Route::put('/pristup/{access}', [RiskAccessSettingsController::class, 'update'])->name('pristup.update');
    Route::delete('/pristup/{access}', [RiskAccessSettingsController::class, 'destroy'])->name('pristup.destroy');
});

// Unos za odjel: korisnik s pravom iz Postavke → Prava pristupa (registrovano prije /rizici/{riskAssessment}).
Route::middleware(['auth'])->prefix('rizici/odjel-unos')->name('rizici.unos.')->group(function () {
    Route::get('/', [RiskDepartmentEntryController::class, 'index'])->name('index');
    Route::get('/{riskAssessment}/{department}', [RiskDepartmentEntryController::class, 'odjel'])->middleware('riskDepartment:read')->name('odjel');
    Route::get('/{riskAssessment}/{department}/create', [RiskDepartmentEntryController::class, 'create'])->middleware('riskDepartment:write')->name('create');
    Route::post('/{riskAssessment}/{department}', [RiskDepartmentEntryController::class, 'store'])->middleware('riskDepartment:write')->name('store');
    Route::get('/{riskAssessment}/{department}/{riskItem}/edit', [RiskDepartmentEntryController::class, 'edit'])->middleware('riskDepartment:write')->name('edit');
    Route::put('/{riskAssessment}/{department}/{riskItem}', [RiskDepartmentEntryController::class, 'update'])->middleware('riskDepartment:write')->name('update');
    Route::delete('/{riskAssessment}/{department}/{riskItem}', [RiskDepartmentEntryController::class, 'destroy'])->middleware('riskDepartment:write')->name('destroy');
});

// Procjena rizika: samo admin i Šef službe za SZOI (unos za odjel ide kroz posebnu karticu).
Route::middleware(['auth', 'adminOrFunkcije:Šef službe za SZOI'])->prefix('rizici')->name('rizici.')->group(function () {
    Route::get('/', [RiskAssessmentPagesController::class, 'index'])->name('index');
    Route::post('/', [RiskAssessmentPagesController::class, 'store'])->name('store');
    Route::get('/{riskAssessment}', [RiskAssessmentPagesController::class, 'show'])->name('show');
    Route::get('/{riskAssessment}/obrazac', [RiskReportPagesController::class, 'show'])->name('obrazac');
    Route::get('/{riskAssessment}/obrazac.docx', [RiskReportPagesController::class, 'docx'])->name('obrazac.docx');
    Route::post('/{riskAssessment}/odobri', [RiskReportPagesController::class, 'approve'])->name('odobri');
    Route::post('/{riskAssessment}/vrati', [RiskReportPagesController::class, 'revert'])->name('vrati');

    Route::get('/{riskAssessment}/odjel/{department}', [RiskItemPagesController::class, 'index'])->name('odjel');
    Route::get('/{riskAssessment}/odjel/{department}/create', [RiskItemPagesController::class, 'create'])->name('items.create');
    Route::post('/{riskAssessment}/odjel/{department}', [RiskItemPagesController::class, 'store'])->name('items.store');
    Route::get('/{riskAssessment}/odjel/{department}/{riskItem}/edit', [RiskItemPagesController::class, 'edit'])->name('items.edit');
    Route::put('/{riskAssessment}/odjel/{department}/{riskItem}', [RiskItemPagesController::class, 'update'])->name('items.update');
    Route::delete('/{riskAssessment}/odjel/{department}/{riskItem}', [RiskItemPagesController::class, 'destroy'])->name('items.destroy');
});

// ╔═══════════════════════════════════════════════════════════════════════╗
// ║  TREĆA LICA — eksterne firme, najave (Obrazac 8.4.01.5), lica      ║
// ╚═══════════════════════════════════════════════════════════════════════╝
// Faza 1: registar. Najave unosi samo ZNR/PPZ.

Route::middleware(['auth', 'adminOrFunkcije:Šef PPZ,PPZ'])->prefix('treca-lica')->name('treca-lica.')->group(function () {
    Route::get('/', fn () => redirect()->route('treca-lica.najave.index'))->name('index');

    // Firme
    Route::get('/firme', [ExternalCompanyController::class, 'index'])->name('firme.index');
    Route::post('/firme', [ExternalCompanyController::class, 'store'])->name('firme.store');
    Route::put('/firme/{externalCompany}', [ExternalCompanyController::class, 'update'])->name('firme.update');

    // Najave (Obrazac 8.4.01.5)
    Route::get('/najave', [AnnouncementController::class, 'index'])->name('najave.index');
    Route::get('/najave/create', [AnnouncementController::class, 'create'])->name('najave.create');
    Route::post('/najave', [AnnouncementController::class, 'store'])->name('najave.store');
    Route::get('/najave/{announcement}/edit', [AnnouncementController::class, 'edit'])->name('najave.edit');
    Route::put('/najave/{announcement}', [AnnouncementController::class, 'update'])->name('najave.update');
    Route::delete('/najave/{announcement}', [AnnouncementController::class, 'destroy'])->name('najave.destroy');
    Route::get('/najave/{announcement}/sken', [AnnouncementController::class, 'scan'])->name('najave.sken');

    // Lica
    Route::get('/lica', [ThirdPartyController::class, 'index'])->name('lica.index');
    Route::get('/lica/{thirdParty}', [ThirdPartyController::class, 'show'])->name('lica.show');

    // Provjera postojećeg lica / vozila pri unosu najave (JSON)
    Route::get('/provjera/lice', [ThirdPartyController::class, 'lookupPerson'])->name('provjera.lice');
    Route::get('/provjera/vozilo', [ThirdPartyController::class, 'lookupVehicle'])->name('provjera.vozilo');

    // Faza 3: hitni ulaz — odluka službe ZNR i PPZ (ekran i link iz maila).
    // Link iz maila je signed (12 h); potpis se provjerava u kontroleru, a ova grupa
    // traži prijavu i funkciju Šef PPZ / PPZ (kao kod naloga iz maila).
    Route::get('/hitni', [EmergencyRequestController::class, 'index'])->name('hitni.index');
    Route::post('/hitni/{emergencyRequest}/odluka', [EmergencyRequestController::class, 'decide'])->name('hitni.odluka');
    Route::get('/hitni/{emergencyRequest}/email/{decision}', [EmergencyRequestController::class, 'emailDecision'])->name('hitni.email');
});

// Faza 2: kapija. Provjeru, edukaciju i upis ulaza/izlaza radi Kapija (i ZNR/PPZ).
Route::middleware(['auth', 'adminOrFunkcije:Kapija,Šef PPZ,PPZ'])->prefix('treca-lica')->name('treca-lica.')->group(function () {
    Route::get('/kapija', [GateController::class, 'index'])->name('kapija');

    Route::post('/edukacije', [GateController::class, 'storeTraining'])->name('edukacije.store');
    Route::get('/edukacije/{training}/spisak', [GateController::class, 'printTraining'])->name('edukacije.spisak');
    Route::post('/edukacije/{training}/zakljuci', [GateController::class, 'closeTraining'])->name('edukacije.zakljuci');
    Route::get('/edukacije/{training}/sken', [GateController::class, 'trainingScan'])->name('edukacije.sken');

    Route::post('/lica/{thirdParty}/ulaz', [GateController::class, 'storeEntry'])->name('posjete.ulaz');
    Route::post('/posjete/{visit}/izlaz', [GateController::class, 'storeExit'])->name('posjete.izlaz');

    // Faza 3: zahtjev za hitni ulaz i upis ulaza po odobrenju.
    Route::post('/hitni', [EmergencyRequestController::class, 'store'])->name('hitni.store');
    Route::post('/hitni/{emergencyRequest}/ulaz', [EmergencyRequestController::class, 'enter'])->name('hitni.ulaz');
});

// Trenutno u krugu: HR i Šef HR samo čitaju (izlaz upisuje samo Kapija/PPZ).
Route::middleware(['auth', 'adminOrFunkcije:Kapija,Šef PPZ,PPZ,HR,Šef HR'])->prefix('treca-lica')->name('treca-lica.')->group(function () {
    Route::get('/u-krugu', [GateController::class, 'present'])->name('u-krugu');
});

// Faza 4: evidencija posjeta i export u Excel. HR i Šef HR samo čitaju.
Route::middleware(['auth', 'adminOrFunkcije:Šef PPZ,PPZ,HR,Šef HR'])->prefix('treca-lica')->name('treca-lica.')->group(function () {
    Route::get('/posjete', [VisitLogController::class, 'index'])->name('posjete.index');
    Route::get('/posjete/export', [VisitLogController::class, 'export'])->name('posjete.export');
});

// Faza 4: postavke modula (važenje obuke). Samo Šef PPZ i admin.
Route::middleware(['auth', 'adminOrFunkcije:Šef PPZ'])->prefix('treca-lica')->name('treca-lica.')->group(function () {
    Route::get('/postavke', [TrecaLicaSettingsController::class, 'edit'])->name('postavke.edit');
    Route::put('/postavke', [TrecaLicaSettingsController::class, 'update'])->name('postavke.update');
});

// ╔═══════════════════════════════════════════════════════════════════════╗
// ║  4. PROIZVODNJA — planiranje                                       ║
// ╚═══════════════════════════════════════════════════════════════════════╝

Route::middleware(['auth', 'adminOrFunkcije:Proizvodnja, Direktor Proizvodnje'])->group(function () {
    Route::get('/planiranje/proizvodnja', [ProductionPlanningController::class, 'index'])->name('planning.index');
    Route::post('/planiranje/proizvodnja', [ProductionPlanningController::class, 'store'])->name('planning.store');
    Route::get('/planiranje/gantt', [ProductionPlanningController::class, 'gantt'])->name('planning.gantt');
    Route::post('/planiranje/gantt/insert', [ProductionPlanningController::class, 'insert'])->name('planning.insert');
    Route::post('/planiranje/gantt/bulk-insert', [ProductionPlanningController::class, 'bulkInsert'])->name('planning.bulkInsert');
    Route::post('/planiranje/vezivanje-naloga', [ProductionPlanningController::class, 'linkOrder'])->name('planning.linkOrder');
    Route::get('/planiranje/praznici', [HolidayController::class, 'index'])->name('planning.holidays.index');
    Route::post('/planiranje/praznici', [HolidayController::class, 'store'])->name('planning.holidays.store');
    Route::delete('/planiranje/praznici/{holiday}', [HolidayController::class, 'destroy'])->name('planning.holidays.destroy');
});

// ╔═══════════════════════════════════════════════════════════════════════╗
// ║  5. PRODAJA — dashboard, izvještaji, proizvodi, kupci              ║
// ╚═══════════════════════════════════════════════════════════════════════╝

Route::middleware(['auth', 'adminOrFunkcije:Prodaja,Direktor Proizvodnje'])->group(function () {
    // Dashboard
    Route::get('/prodaja/dashboard', function () {
        return Inertia::render('Nalozi/ProdajaDashboard');
    })->name('prodaja.dashboard');

    // Proizvodi
    Route::get('/proizvodi', [ProductsController::class, 'index'])->name('products.ui.index');
    Route::get('/proizvodi/novi', [ProductsController::class, 'create'])->name('products.ui.create');
    Route::post('/proizvodi', [ProductsController::class, 'store'])->name('products.ui.store');
    Route::get('/proizvodi/{product}/edit', [ProductsController::class, 'edit'])->name('products.ui.edit');
    Route::put('/proizvodi/{product}', [ProductsController::class, 'update'])->name('products.ui.update');

    // Izvještaji
    Route::get('/izvjestaji/kupci', [ReportsController::class, 'byCustomers'])->name('reports.customers');
    Route::get('/izvjestaji/proizvodi', [ReportsController::class, 'byProducts'])->name('reports.products');
    Route::get('/izvjestaji/mjesecni', [ReportsController::class, 'monthly'])->name('reports.monthly');
    Route::get('/izvjestaji/godisnji', [ReportsController::class, 'yearly'])->name('reports.yearly');

    // Izvještaji — JSON za grafove
    Route::get('/api/izvjestaji/kupci', [ReportsController::class, 'byCustomersJson'])->name('api.reports.customers');
    Route::get('/api/izvjestaji/proizvodi', [ReportsController::class, 'byProductsJson'])->name('api.reports.products');
    Route::get('/api/izvjestaji/mjesecni', [ReportsController::class, 'monthlyJson'])->name('api.reports.monthly');
    Route::get('/api/izvjestaji/godisnji', [ReportsController::class, 'yearlyJson'])->name('api.reports.yearly');

    // Kupci (partneri)
    Route::get('/kupci', [PartnerController::class, 'index'])->name('partners.index');
    Route::get('/kupci/novi', [PartnerController::class, 'create'])->name('partners.create');
    Route::post('/kupci', [PartnerController::class, 'store'])->name('partners.store');
    Route::get('/kupci/{partner}/edit', [PartnerController::class, 'edit'])->name('partners.edit');
    Route::put('/kupci/{partner}', [PartnerController::class, 'update'])->name('partners.update');
});

// ── Nalozi — kreiranje (Radnik, Šef Komercijale) ──
Route::get('/nalozi/nalozi-za-proizvodnju', [ProductionOrderController::class, 'showForm'])
    ->middleware(['auth', 'adminOrFunkcije:Prodaja,Šef Komercijale'])
    ->name('nalozi.za-proizvodnju');

Route::get('/nalozi/kreirani', function () {
    return Inertia::render('Nalozi/KreiraniNalozi');
})->middleware(['auth', 'verified', 'adminOrFunkcije:Prodaja,Šef Komercijale'])->name('nalozi.kreirani');

Route::get('/nalozi/radnik/odobreni', function () {
    return Inertia::render('Nalozi/OdobreniNaloziRadnik');
})->middleware(['auth', 'verified', 'adminOrFunkcije:Prodaja'])->name('nalozi.radnik.odobreni');

// ── Nalozi — CRUD, pregled, export ──
Route::middleware('auth')->group(function () {
    Route::get('/productionorders/createorder', [ProductionOrderController::class, 'create'])->name('productionorders.createorder');
    Route::get('/productionorders/mine/created', [ProductionOrderController::class, 'myCreated'])->name('productionorders.mine.created');
    Route::get('/productionorders/mine/for-sending', [ProductionOrderController::class, 'myForSending'])->name('productionorders.mine.forSending');
    Route::get('/productionorders/radnik/approved', [ProductionOrderController::class, 'radnikApproved'])->name('productionorders.radnik.approved');
    Route::get('/productionorders/created', [ProductionOrderController::class, 'created'])->name('productionorders.created');
    Route::post('/productionorders', [ProductionOrderController::class, 'store'])->name('productionorders.store');
    Route::get('/productionorders/{order}', [ProductionOrderController::class, 'details'])->name('productionorders.show');
    Route::get('/api/productionorders/{order}', [ProductionOrderController::class, 'detailsJson'])->name('productionorders.show.json');
    Route::get('/productionorders/{order}/export-word', [ProductionOrderController::class, 'exportWordSimple'])->name('productionorders.export-word');
    Route::put('/productionorders/{order}', [ProductionOrderController::class, 'update'])->name('productionorders.update');
    Route::post('/productionorders/{order}/duplicate', [ProductionOrderController::class, 'duplicate'])->name('productionorders.duplicate');
    Route::delete('/productionorders/{order}', [ProductionOrderController::class, 'destroy'])->name('productionorders.destroy');
});

// ── Odobrenja ──
Route::middleware('auth')->group(function () {
    Route::post('/approvals/send', [ApprovalController::class, 'sendForApproval'])->name('approvals.send');
    Route::get('/approvals/pending', [ApprovalController::class, 'pending'])->name('approvals.pending');
    Route::post('/approvals/{approval}/approve', [ApprovalController::class, 'approve'])->name('approvals.approve');
    Route::post('/approvals/bulk-approve', [ApprovalController::class, 'bulkApprove'])->name('approvals.bulkApprove');
    Route::post('/approvals/{approval}/reject', [ApprovalController::class, 'reject'])->name('approvals.reject');
    Route::post('/approvals/order/{order}/approve-one-up', [ApprovalController::class, 'approveOneUp'])->name('approvals.approveOneUp');

    Route::get('/odobrenja/moja', function () { return Inertia::render('Nalozi/OdobrenjaZaSefaKomercijale'); })
        ->middleware(['adminOrFunkcije:Šef Komercijale,Direktor Komercijale,Direktor Proizvodnje,Zamjenik1,Zamjenik2,Šef Operative'])
        ->name('approvals.mine');
    Route::get('/nalozi/status', function () { return Inertia::render('Nalozi/StatusNaloga'); })
        ->middleware(['adminOrFunkcije:Šef Komercijale,Direktor Komercijale,Direktor Proizvodnje,Zamjenik1,Zamjenik2,Šef Operative'])
        ->name('orders.status');
    Route::get('/odobrenja/direktor-komercijale', function () { return Inertia::render('Nalozi/OdobrenjaDirektoraKomercijale'); })
        ->middleware(['adminOrFunkcije:Direktor Komercijale'])
        ->name('approvals.director.sales');
    Route::get('/odobrenja/direktor-proizvodnje', function () { return Inertia::render('Nalozi/OdobrenjaDirektoraProizvodnje'); })
        ->middleware(['adminOrFunkcije:Direktor Proizvodnje,Zamjenik1,Zamjenik2'])
        ->name('approvals.director.production');
    Route::get('/odobrenja/sef-operative', function () { return Inertia::render('Nalozi/OdobrenjaSefaOperative'); })
        ->middleware(['adminOrFunkcije:Šef Operative'])
        ->name('approvals.chief.operations');
});

// ╔═══════════════════════════════════════════════════════════════════════╗
// ║  6. RESURSI, IZLAZNICE, HR                                        ║
// ╚═══════════════════════════════════════════════════════════════════════╝

Route::middleware('auth', 'adminOrFunkcije:HR,Šef HR,IT,Radnik, Šef PPZ,Šef finansija,Šef službe za SZOI,Izvršni direktor ekonomskih i KOP poslova,Direktor Komercijale
,Šef Komercijale')->group(function () {

    // ── Profil ──
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    // ── Resursi (uposlenici, prisustvo, odsustvo) ──
    Route::resource('employees', EmployeeController::class);
    Route::resource('attendances', AttendanceController::class);
    Route::resource('leaves', LeaveController::class);

    // ── Izlaznice ──
    Route::get('/passes/active', [PassController::class, 'active'])
        ->name('passes.active');
    Route::get('/passes/approved', [PassController::class, 'approved'])
        ->name('passes.approved');
    Route::get('/hr/izlaznice-danas', [PassSummaryPagesController::class, 'today'])
        ->name('hr.izlaznice.danas');
    Route::get('/hr/auto-izlaznice', [AutoPassApprovalPagesController::class, 'index'])
        ->name('hr.izlaznice.auto');
    Route::post('/hr/auto-izlaznice/{pass}/odobri', [AutoPassApprovalPagesController::class, 'approve'])
        ->name('hr.izlaznice.auto.approve');
    Route::get('/hr/izlaznice-sumarno', [PassSummaryPagesController::class, 'index'])
        ->name('hr.izlaznice.sumarno');
    Route::get('/hr/izlaznice-mjesec', [PassGridPagesController::class, 'index'])
        ->name('hr.izlaznice.mjesec');
    Route::get('/hr/izlaznice-mjesec/export', [PassGridPagesController::class, 'export'])
        ->name('hr.izlaznice.mjesec.export');
    Route::patch('/passes/{pass}/type', [PassController::class, 'updateType'])->name('passes.updateType');
    Route::post('/passes/{pass}/confirm', [PassController::class, 'confirm'])->name('passes.confirm');
    Route::resource('passes', PassController::class);

    // ┌───────────────────────────────────────────────────────────────────┐
    // │  HR — samo HR korisnik ili admin                                │
    // └───────────────────────────────────────────────────────────────────┘
    Route::middleware('adminOrFunkcije:HR, Šef HR, IT, Šef PPZ,Šef finansija,Šef službe za SZOI,Šef Komercijale, Izvršni direktor ekonomskih i KOP poslova,
    Direktor Komercijale')->group(function () {

        Route::get('/sector/hr', function () {
            return Inertia::render('Sector/Hr');
        })->name('sector.hr');

        Route::get('/hr/poredjenje-kapije', [KapijaController::class, 'poredjenjeHr'])
            ->name('hr.poredjenje');
        Route::post('/hr/poredjenje-kapije/korekcija', [KapijaController::class, 'storeComparison'])
            ->name('hr.poredjenje.store');
        Route::patch('/hr/poredjenje-kapije/korekcija', [KapijaController::class, 'updateComparison'])
            ->name('hr.poredjenje.update');
        Route::delete('/hr/poredjenje-kapije/korekcija', [KapijaController::class, 'deleteComparison'])
            ->name('hr.poredjenje.delete');

        // Godišnji odmori
        Route::get('/hr/godisnji-saldo', function () {
            return Inertia::render('HR/GodisnjiSaldo');
        })->name('hr.godisnji.saldo');

        Route::get('/hr/godisnji-rjesenja', [AnnualLeaveDecisionPagesController::class, 'index'])->name('hr.godisnji.rjesenja');
        Route::get('/hr/godisnji-rjesenja/lista', [AnnualLeaveDecisionPagesController::class, 'lista'])->name('hr.godisnji.rjesenja.lista');
        Route::post('/hr/godisnji-rjesenja', [AnnualLeaveDecisionPagesController::class, 'store'])->name('hr.godisnji.rjesenja.store');
        Route::put('/hr/godisnji-rjesenja/{decision}', [AnnualLeaveDecisionPagesController::class, 'update'])->name('hr.godisnji.rjesenja.update');
        Route::delete('/hr/godisnji-rjesenja/{decision}', [AnnualLeaveDecisionPagesController::class, 'destroy'])->name('hr.godisnji.rjesenja.destroy');
        Route::get('/hr/godisnji-iskoristenje', [AnnualLeaveUsagePagesController::class, 'index'])->name('hr.godisnji.iskoristenje');
        Route::post('/hr/godisnji-iskoristenje', [AnnualLeaveUsagePagesController::class, 'store'])->name('hr.godisnji.iskoristenje.store');
        Route::put('/hr/godisnji-iskoristenje/{usage}', [AnnualLeaveUsagePagesController::class, 'update'])->name('hr.godisnji.iskoristenje.update');
        Route::delete('/hr/godisnji-iskoristenje/{usage}', [AnnualLeaveUsagePagesController::class, 'destroy'])->name('hr.godisnji.iskoristenje.destroy');

        // Bolovanja
        Route::get('/hr/bolovanja', [SickLeavePagesController::class, 'index'])->name('hr.bolovanja');
        Route::post('/hr/bolovanja', [SickLeavePagesController::class, 'store'])->name('hr.bolovanja.store');
        Route::put('/hr/bolovanja/{sickLeave}', [SickLeavePagesController::class, 'update'])->name('hr.bolovanja.update');
        Route::delete('/hr/bolovanja/{sickLeave}', [SickLeavePagesController::class, 'destroy'])->name('hr.bolovanja.destroy');

        // API — godišnji odmori
        Route::get('/api/godisnji/balance', [AnnualLeaveApiController::class, 'balance'])->name('api.godisnji.balance');
        Route::get('/api/godisnji/working-days', [AnnualLeaveApiController::class, 'workingDays'])->name('api.godisnji.workingDays');
        Route::get('/api/godisnji/decisions', [AnnualLeaveApiController::class, 'decisions'])->name('api.godisnji.decisions');
        Route::get('/api/godisnji/balance-details', [AnnualLeaveApiController::class, 'balanceDetails'])->name('api.godisnji.balanceDetails');
        Route::get('/api/godisnji/balance-all', [AnnualLeaveApiController::class, 'balanceAll'])->name('api.godisnji.balanceAll');
        Route::get('/api/godisnji/balance-summary', [AnnualLeaveApiController::class, 'balanceSummary'])->name('api.godisnji.balanceSummary');
        Route::get('/api/godisnji/balance-summary-details', [AnnualLeaveApiController::class, 'balanceSummaryDetails'])->name('api.godisnji.balanceSummaryDetails');

        // Šihterica
        Route::get('/hr/sihterica', [SihtericaController::class, 'index'])->name('hr.sihterica');
        Route::get('/hr/sihterica/export', [SihtericaController::class, 'exportOsmice'])->name('hr.sihterica.export');
        Route::post('/hr/sihterica/template', [SihtericaController::class, 'storeOsmiceTemplate'])->name('hr.sihterica.template');
        Route::post('/hr/sihterica/manual', [SihtericaController::class, 'manualStore'])->name('hr.sihterica.manual');
        Route::put('/hr/sihterica/{record}', [SihtericaController::class, 'update'])->name('hr.sihterica.update');
        Route::delete('/hr/sihterica/{record}', [SihtericaController::class, 'destroy'])->name('hr.sihterica.destroy');

        Route::get('/hr/putni-nalozi', [TravelOrderPagesController::class, 'index'])->name('hr.putni-nalozi');
        Route::post('/hr/putni-nalozi', [TravelOrderPagesController::class, 'store'])->name('hr.putni-nalozi.store');
        Route::delete('/hr/putni-nalozi/{travelOrder}', [TravelOrderPagesController::class, 'destroy'])->name('hr.putni-nalozi.destroy');

        // Masovna dodjela statusa — admin i Šef HR za sve, ostali samo za nadležne uposlenike
        Route::get('/hr/masovna-dodjela-statusa', [BulkDayStatusPagesController::class, 'index'])->name('hr.statusi.masovno');
        Route::post('/hr/masovna-dodjela-statusa', [BulkDayStatusPagesController::class, 'store'])->name('hr.statusi.masovno.store');

        // Prekovremeni sati
        Route::get('/hr/prekovremeni-sati', [OvertimePagesController::class, 'index'])->name('hr.prekovremeni-sati');
        Route::get('/hr/stimulacija', [StimulationPagesController::class, 'index'])->name('hr.stimulacija');
        Route::get('/hr/prekovremeni-odobravanje', [OvertimeApprovalPagesController::class, 'index'])->name('hr.prekovremeni.odobravanje');
        Route::post('/hr/prekovremeni-odobravanje/{overtime}/odobri', [OvertimeApprovalPagesController::class, 'approve'])->name('hr.prekovremeni.odobri');
        Route::post('/hr/prekovremeni-odobravanje/{overtime}/odbij', [OvertimeApprovalPagesController::class, 'reject'])->name('hr.prekovremeni.odbij');
        Route::get('/hr/prekovremeni-iskoristenje', [OvertimeUsagePagesController::class, 'index'])->name('hr.prekovremeni.iskoristenje');
        Route::post('/hr/prekovremeni-iskoristenje', [OvertimeUsagePagesController::class, 'store'])->name('hr.prekovremeni.iskoristenje.store');

        Route::get('/api/prekovremeni/balance', function (Request $request, OvertimeService $service) {
            $validated = $request->validate([
                'employee_id' => ['required', 'integer', 'exists:employees,id'],
                'usage_date' => ['required', 'date'],
                'minutes_requested' => ['nullable', 'integer', 'min:1'],
            ]);
            return response()->json($service->getAvailableBalance(
                (int) $validated['employee_id'],
                (string) $validated['usage_date'],
                isset($validated['minutes_requested']) ? (int) $validated['minutes_requested'] : null,
            ));
        })->name('api.prekovremeni.balance');

        // Dodjela smjena — samo admin ili Šef HR
        Route::middleware('adminOrFunkcije:Šef HR')->group(function () {
            Route::get('/hr/dodjela-smjene', [DepartmentShiftPagesController::class, 'index'])->name('hr.smjene.dodjela');
            Route::post('/hr/dodjela-smjene', [DepartmentShiftPagesController::class, 'store'])->name('hr.smjene.dodjela.store');
            Route::post('/hr/dodjela-smjene/smjena', [DepartmentShiftPagesController::class, 'storeShift'])->name('hr.smjene.store');
            Route::delete('/hr/dodjela-smjene/smjena/{shift}', [DepartmentShiftPagesController::class, 'destroyShift'])->name('hr.smjene.destroy');
            Route::put('/hr/dodjela-smjene/{department}', [DepartmentShiftPagesController::class, 'update'])->name('hr.smjene.dodjela.update');
            Route::delete('/hr/dodjela-smjene/{department}', [DepartmentShiftPagesController::class, 'destroyDepartment'])->name('hr.smjene.dodjela.destroy');
        });

        // Uposlenici
        Route::get('/hr/uposlenici', [EmployeePagesController::class, 'index'])->name('hr.uposlenici.pregled');
        Route::put('/hr/uposlenici/{employee}/radno-mjesto', [EmployeePagesController::class, 'updateRadnoMjesto'])->name('hr.uposlenici.update-radno-mjesto');
        Route::get('/hr/uposlenici-forma/{employee?}', [EmployeePagesController::class, 'form'])
        ->middleware(['adminOrFunkcije:HR,Šef HR'])
        ->name('hr.uposlenici.forma');
        Route::post('/hr/uposlenici-forma', [EmployeePagesController::class, 'store'])->name('hr.uposlenici.store');
        Route::put('/hr/uposlenici-forma/{employee}', [EmployeePagesController::class, 'update'])->name('hr.uposlenici.update');

    }); // Kraj HR ruta
});

// ╔═══════════════════════════════════════════════════════════════════════╗
// ║  7. API ENDPOINTI — liste proizvoda, CE oznaka                     ║
// ╚═══════════════════════════════════════════════════════════════════════╝

Route::get('/productslist', [ProductController::class, 'numeredlist']);

Route::middleware('auth')->group(function () {
    Route::get('/getCeOznaka', [ProductController::class, 'getCeOznaka']);
    Route::get('/getOrderNumber', [ProductionOrderController::class, 'getOrderNumber']);
    Route::resource('products', ProductController::class);
    Route::get('/productslistBihnel', [ProductController::class, 'numeredlistBihnel']);
    Route::get('/productslistPSED', [ProductController::class, 'numeredlistPSED']);
    Route::get('/productslistMSED', [ProductController::class, 'numeredlistMSED']);
    Route::get('/productslistBK6', [ProductController::class, 'numeredlistBK6']);
    Route::get('/productslistBK8', [ProductController::class, 'numeredlistBK8']);
});

// ╔═══════════════════════════════════════════════════════════════════════╗
// ║  8. AUTH & SIGNED EMAIL LINKOVI                                    ║
// ╚═══════════════════════════════════════════════════════════════════════╝

require __DIR__ . '/auth.php';

Route::get('/approvals/email/direct', [ApprovalController::class, 'emailDirectApprove'])
    ->middleware('signed')
    ->name('approvals.email.direct');

Route::get('/approvals/email/open', [ApprovalController::class, 'emailOpenPending'])
    ->middleware('signed')
    ->name('approvals.email.open');

// Late-arrival pass approval — nadređeni bira tip izlaznice iz emaila (signed URL, bez login-a)
Route::get('/late-arrival-approval/{pass}', [\App\Http\Controllers\LateArrivalApprovalController::class, 'choose'])
    ->name('late.arrival.approval')
    ->middleware('signed');

Route::get('/pass-email-approval/{pass}', [\App\Http\Controllers\LateArrivalApprovalController::class, 'chooseFromEmail'])
    ->name('pass.email.approval')
    ->middleware('signed');

// Jednokratno: tabela attendance_stimulations i kolona employees.stimulacija.
// Ne briše podatke i ne mijenja ostale kolone.
Route::get('/ops/kreiraj-attendance-stimulations', function (Request $request) {
    $token = (string) $request->query('token', '');
    if (! hash_equals('stim-tabela-4c8e1a9b7d2f6e0c', $token)) {
        abort(404);
    }

    $steps = [
        [
            'migration' => '2026_10_23_000001_add_stimulacija_to_employees_table',
            'ready' => fn () => Schema::hasColumn('employees', 'stimulacija'),
            'done' => 'Dodana je kolona employees.stimulacija (podrazumijevano 0). Ostale kolone nisu mijenjane.',
            'exists' => 'Kolona employees.stimulacija već postoji.',
        ],
        [
            'migration' => '2026_10_23_000003_create_attendance_stimulations_table',
            'ready' => fn () => Schema::hasTable('attendance_stimulations'),
            'done' => 'Kreirana je samo tabela attendance_stimulations.',
            'exists' => 'Tabela attendance_stimulations već postoji. Nije kreirana ponovo.',
        ],
    ];

    $lines = [];

    try {
        foreach ($steps as $step) {
            $path = database_path('migrations/'.$step['migration'].'.php');
            if (! is_file($path)) {
                return response('Migracijski fajl nije na serveru: '.$step['migration'].'.php', 500)
                    ->header('Content-Type', 'text/plain; charset=UTF-8');
            }

            if (! ($step['ready'])()) {
                $exit = Artisan::call('migrate', [
                    '--path' => $path,
                    '--realpath' => true,
                    '--force' => true,
                ]);
                $output = trim(Artisan::output());
                if ($output !== '') {
                    $lines[] = $output;
                }
                if ($exit !== 0 || ! ($step['ready'])()) {
                    return response(implode("\n", $lines)."\nKorak nije završen: {$step['migration']}. Ništa drugo nije dirano.", 500)
                        ->header('Content-Type', 'text/plain; charset=UTF-8');
                }
                $lines[] = $step['done'];
            } else {
                $lines[] = $step['exists'];
            }

            $recorded = DB::table('migrations')->where('migration', $step['migration'])->exists();
            if (! $recorded) {
                $batch = ((int) DB::table('migrations')->max('batch')) + 1;
                DB::table('migrations')->insert([
                    'migration' => $step['migration'],
                    'batch' => $batch,
                ]);
            }
        }

        $lines[] = 'Postojeći podaci nisu brisani.';
    } catch (\Throwable $e) {
        return response("Greška: {$e->getMessage()}\nNišta drugo nije dirano.", 500)
            ->header('Content-Type', 'text/plain; charset=UTF-8');
    }

    return response(implode("\n", $lines), 200)
        ->header('Content-Type', 'text/plain; charset=UTF-8');
});

// Jednokratno: kolona gate_logs.offline.
// Ne briše podatke i ne mijenja ostale kolone.
Route::get('/ops/dodaj-gate-logs-offline', function (Request $request) {
    $token = (string) $request->query('token', '');
    if (! hash_equals('gate-offline-6f2c9a4e8b1d7c3a', $token)) {
        abort(404);
    }

    $migration = '2026_10_29_000001_add_offline_to_gate_logs_table';
    $path = database_path('migrations/'.$migration.'.php');

    if (! is_file($path)) {
        return response('Migracijski fajl nije na serveru: '.$migration.'.php', 500)
            ->header('Content-Type', 'text/plain; charset=UTF-8');
    }

    $lines = [];

    try {
        if (! Schema::hasColumn('gate_logs', 'offline')) {
            $exit = Artisan::call('migrate', [
                '--path' => $path,
                '--realpath' => true,
                '--force' => true,
            ]);
            $output = trim(Artisan::output());
            if ($output !== '') {
                $lines[] = $output;
            }
            if ($exit !== 0 || ! Schema::hasColumn('gate_logs', 'offline')) {
                return response(implode("\n", $lines)."\nKolona gate_logs.offline nije dodana. Ništa drugo nije dirano.", 500)
                    ->header('Content-Type', 'text/plain; charset=UTF-8');
            }
            $lines[] = 'Dodana je kolona gate_logs.offline (podrazumijevano 0). Ostale kolone nisu mijenjane.';
        } else {
            $lines[] = 'Kolona gate_logs.offline već postoji.';
        }

        $recorded = DB::table('migrations')->where('migration', $migration)->exists();
        if (! $recorded) {
            $batch = ((int) DB::table('migrations')->max('batch')) + 1;
            DB::table('migrations')->insert([
                'migration' => $migration,
                'batch' => $batch,
            ]);
        }

        $lines[] = 'Postojeći podaci nisu brisani.';
    } catch (\Throwable $e) {
        return response("Greška: {$e->getMessage()}\nNišta drugo nije dirano.", 500)
            ->header('Content-Type', 'text/plain; charset=UTF-8');
    }

    return response(implode("\n", $lines), 200)
        ->header('Content-Type', 'text/plain; charset=UTF-8');
});




