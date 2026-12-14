<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Admin\AccountApprovalController;
use App\Http\Controllers\Admin\AuditTrailController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\MasterSkuController;
use App\Http\Controllers\Admin\SupplierController;
use App\Http\Controllers\Admin\InsightReportController;
use App\Http\Controllers\Admin\ReportController;
use App\Http\Controllers\Admin\SettingsController;
use App\Http\Controllers\Admin\SkuAliasController;
use App\Http\Controllers\Admin\BlockedSkuController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Warehouse\PurchaseOrderController;
use App\Http\Controllers\Warehouse\CourierHandoverController;
use App\Http\Controllers\Warehouse\InboundController;
use App\Http\Controllers\Warehouse\OrderImportController;
use App\Http\Controllers\Warehouse\ResiShipmentController;
use App\Http\Controllers\Warehouse\OutboundController;
use App\Http\Controllers\Warehouse\PickingBatchController;
use App\Http\Controllers\Warehouse\PickingController;
use App\Http\Controllers\Warehouse\PackingBatchController;
use App\Http\Controllers\Warehouse\PackingController;
use App\Http\Controllers\Warehouse\TransferController;
use App\Http\Controllers\Warehouse\ReplenishmentController;
use App\Http\Controllers\Warehouse\StockApprovalController;
use App\Http\Controllers\Warehouse\StockOpnameController;
use App\Http\Controllers\Warehouse\WarehouseMappingController;
use App\Http\Controllers\Warehouse\BarcodeScannerController;
use App\Http\Controllers\Warehouse\PrinterController;
use App\Http\Controllers\Warehouse\LabelController;
use App\Http\Controllers\Warehouse\TaskController;
use App\Http\Controllers\SearchController;
use App\Http\Controllers\Warehouse\ScanCommandController;
use App\Http\Controllers\Warehouse\ShipmentClosingController;
use App\Http\Controllers\Warehouse\RestockController;
use App\Http\Controllers\Warehouse\ReturnController;
use App\Http\Controllers\Auth\GoogleLoginController;
use App\Http\Controllers\Auth\PasskeyController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\LoginVerificationController;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
*/

// ==================== AUTH ====================
Route::get('/', function () {
    return redirect()->route('login');
});

Route::get('/login', [LoginController::class, 'showLoginForm'])->name('login');
Route::post('/login', [LoginController::class, 'login'])->middleware('throttle:10,1');

Route::post('/logout', [LoginController::class, 'logout'])->name('logout');

// Masuk dengan Google (aktif bila GOOGLE_CLIENT_ID & GOOGLE_CLIENT_SECRET diisi di .env)
Route::middleware('throttle:10,1')->group(function () {
    Route::get('/auth/google', [GoogleLoginController::class, 'redirect'])->name('auth.google');
    Route::get('/auth/google/callback', [GoogleLoginController::class, 'callback'])->name('auth.google.callback');
});

// Masuk dengan sidik jari / passkey (tanpa mengetik email)
Route::middleware('throttle:20,1')->group(function () {
    Route::post('/passkey/masuk/opsi', [PasskeyController::class, 'loginOptions'])->name('passkey.login.options');
    Route::post('/passkey/masuk', [PasskeyController::class, 'login'])->name('passkey.login');
});

// Verifikasi login password: kode 6 digit dikirim ke email akun
Route::get('/masuk/verifikasi', [LoginVerificationController::class, 'show'])->name('login.verify');
Route::post('/masuk/verifikasi', [LoginVerificationController::class, 'verify'])->middleware('throttle:10,1');
Route::post('/masuk/verifikasi/kirim-ulang', [LoginVerificationController::class, 'resend'])->middleware('throttle:10,1')->name('login.verify.resend');
Route::post('/masuk/verifikasi/batal', [LoginVerificationController::class, 'cancel'])->name('login.verify.cancel');

// ==================== DASHBOARD ====================
Route::middleware(['auth'])->group(function () {
    // Dashboard owner memuat nilai stok (harga modal): hanya OWNER, sesuai matriks akses PRD
    Route::get('/dashboard/owner', [DashboardController::class, 'owner'])->middleware('role:OWNER')->name('dashboard.owner');
    Route::get('/dashboard/gudang', [DashboardController::class, 'gudang'])->name('dashboard.gudang');
});

// ==================== MASTER SKU (OWNER & SUPERVISOR) ====================
Route::middleware(['auth', 'role:OWNER,SUPERVISOR'])
    ->prefix('master-skus')
    ->name('master-skus.')
    ->group(function () {
        Route::get('/', [MasterSkuController::class, 'index'])->name('index');
        Route::get('/create', [MasterSkuController::class, 'create'])->name('create');
        Route::post('/', [MasterSkuController::class, 'store'])->name('store');
        // Edit semua size satu produk sekaligus. Didaftarkan sebelum /{id}/edit supaya "produk" tidak dibaca sebagai id.
        Route::get('/produk/edit', [MasterSkuController::class, 'editProduct'])->name('product.edit');
        Route::put('/produk', [MasterSkuController::class, 'updateProduct'])->name('product.update');
        Route::get('/{id}/edit', [MasterSkuController::class, 'edit'])->name('edit');
        Route::put('/{id}', [MasterSkuController::class, 'update'])->name('update');
        Route::delete('/{id}', [MasterSkuController::class, 'destroy'])->name('destroy');
        Route::get('/article/{productName}/{version}/skus', [MasterSkuController::class, 'getArticleSkus'])->name('master-skus.article-skus');
        Route::get('/export', [MasterSkuController::class, 'export'])->name('export');
        Route::post('/import', [MasterSkuController::class, 'import'])->name('import');
        Route::post('/import/simpan', [MasterSkuController::class, 'storeImport'])->name('import.store');
        Route::get('/import/{audit}/batalkan', [MasterSkuController::class, 'undoImportPreview'])->name('import.undo');
        Route::post('/import/{audit}/batalkan', [MasterSkuController::class, 'undoImport'])->name('import.undo.store');
        Route::post('/hapus', [MasterSkuController::class, 'bulkDestroy'])->name('bulk-destroy');
    });

// ==================== PEMETAAN SKU MARKETPLACE (OWNER & SUPERVISOR) ====================
Route::middleware(['auth', 'role:OWNER,SUPERVISOR'])
    ->prefix('pemetaan-sku')
    ->name('sku-aliases.')
    ->group(function () {
        Route::get('/', [SkuAliasController::class, 'index'])->name('index');
        Route::post('/', [SkuAliasController::class, 'store'])->name('store');
        Route::delete('/{skuAlias}', [SkuAliasController::class, 'destroy'])->name('destroy');
    });

// SKU terhambat (belum terdaftar / belum punya rak): Admin Gudang juga, sama seperti pemetaan dari pratinjau import
Route::middleware(['auth', 'role:OWNER,SUPERVISOR,ADMIN_GUDANG'])
    ->prefix('sku-terhambat')
    ->name('blocked-skus.')
    ->group(function () {
        Route::get('/', [BlockedSkuController::class, 'index'])->name('index');
        Route::post('/petakan', [BlockedSkuController::class, 'map'])->name('map');
        Route::post('/{unregisteredSku}/abaikan', [BlockedSkuController::class, 'ignore'])->name('ignore');
    });

// ==================== SUPPLIER (OWNER & SUPERVISOR) ====================
Route::middleware(['auth', 'role:OWNER,SUPERVISOR'])->prefix('suppliers')->group(function () {
    Route::get('/', [SupplierController::class, 'index'])->name('suppliers.index');
    Route::get('/create', [SupplierController::class, 'create'])->name('suppliers.create');
    Route::post('/', [SupplierController::class, 'store'])->name('suppliers.store');
    Route::get('/{id}/edit', [SupplierController::class, 'edit'])->name('suppliers.edit');
    Route::put('/{id}', [SupplierController::class, 'update'])->name('suppliers.update');
    Route::delete('/{id}', [SupplierController::class, 'destroy'])->name('suppliers.destroy');
    Route::patch('/{id}/toggle-status', [SupplierController::class, 'toggleStatus'])->name('suppliers.toggle-status');
});

// ==================== PURCHASE ORDER ====================
// Buat/edit/approve: OWNER & SUPERVISOR (dicek di controller). ADMIN_GUDANG: lihat & update tahap produksi.
Route::middleware(['auth', 'role:OWNER,SUPERVISOR,ADMIN_GUDANG'])
    ->prefix('purchase-orders')
    ->name('po.')
    ->group(function () {
        Route::get('/', [PurchaseOrderController::class, 'index'])->name('index');
        Route::get('/create', [PurchaseOrderController::class, 'create'])->name('create');
        Route::post('/', [PurchaseOrderController::class, 'store'])->name('store');
        Route::get('/{id}', [PurchaseOrderController::class, 'show'])->name('show');
        Route::get('/{id}/edit', [PurchaseOrderController::class, 'edit'])->name('edit');
        Route::put('/{id}', [PurchaseOrderController::class, 'update'])->name('update');
        Route::delete('/{id}', [PurchaseOrderController::class, 'destroy'])->name('destroy');
        Route::patch('/{id}/status', [PurchaseOrderController::class, 'updateStatus'])->name('update-status');
        Route::patch('/{id}/koreksi-status', [PurchaseOrderController::class, 'correctStatus'])->name('correct-status');
        Route::get('/{id}/koreksi-sku', [PurchaseOrderController::class, 'skuCorrectionForm'])->name('correct-sku.form');
        Route::put('/{id}/koreksi-sku', [PurchaseOrderController::class, 'correctSku'])->name('correct-sku');
        Route::get('/{id}/buka-kembali', [PurchaseOrderController::class, 'reopenForm'])->name('reopen.form');
        Route::put('/{id}/buka-kembali', [PurchaseOrderController::class, 'reopen'])->name('reopen');
        Route::get('/{id}/cetak', [PurchaseOrderController::class, 'print'])->name('print');
    });

// ==================== INBOUND (GUDANG) ====================
Route::middleware(['auth', 'role:OWNER,SUPERVISOR,ADMIN_GUDANG,STAFF_GUDANG'])->prefix('gudang/inbound')->group(function () {
    Route::get('/', [InboundController::class, 'index'])->name('gudang.inbound');
    Route::get('/create', [InboundController::class, 'create'])->name('gudang.inbound.create');
    Route::post('/', [InboundController::class, 'store'])->name('gudang.inbound.store');
    Route::get('/{id}', [InboundController::class, 'show'])->name('gudang.inbound.show');
    Route::get('/{id}/edit', [InboundController::class, 'edit'])->name('gudang.inbound.edit');
    Route::get('/{id}/koreksi-sku', [InboundController::class, 'skuCorrectionForm'])->name('gudang.inbound.correct-sku.form');
    Route::put('/{id}/koreksi-sku', [InboundController::class, 'correctSku'])->name('gudang.inbound.correct-sku');
    Route::put('/{id}', [InboundController::class, 'update'])->name('gudang.inbound.update');
    Route::delete('/{id}', [InboundController::class, 'destroy'])->name('gudang.inbound.destroy');
});

// ==================== OUTBOUND (GUDANG) ====================
Route::middleware(['auth', 'role:OWNER,SUPERVISOR,ADMIN_GUDANG,STAFF_GUDANG'])->prefix('gudang/outbound')->name('gudang.')->group(function () {
    Route::get('/', [OutboundController::class, 'index'])->name('outbound');
    Route::get('/create', [OutboundController::class, 'create'])->name('outbound.create');
    Route::get('/import', [OrderImportController::class, 'create'])->name('outbound.import');
    Route::post('/import/preview', [OrderImportController::class, 'preview'])->name('outbound.import.preview');
    Route::post('/import/resi', [OrderImportController::class, 'resiOnly'])->name('outbound.import.resi');
    Route::post('/import/map', [OrderImportController::class, 'map'])->name('outbound.import.map');
    Route::get('/import/pratinjau/{token}', [OrderImportController::class, 'show'])->name('outbound.import.show');
    Route::post('/import', [OrderImportController::class, 'store'])->name('outbound.import.store');
    // Resi yang sudah dikirim lewat BigSeller: stok dipotong tanpa picking (Owner, Supervisor, Admin Gudang)
    Route::get('/input-resi', [ResiShipmentController::class, 'create'])->name('outbound.resi');
    Route::post('/input-resi/cek', [ResiShipmentController::class, 'preview'])->name('outbound.resi.preview');
    Route::post('/input-resi', [ResiShipmentController::class, 'store'])->name('outbound.resi.store');
    Route::post('/', [OutboundController::class, 'store'])->name('outbound.store');
    Route::post('/massal', [OutboundController::class, 'bulkStatus'])->name('outbound.bulk-status');
    Route::post('/massal/picking-gabungan', [OutboundController::class, 'bulkPick'])->name('outbound.bulk-pick');
    Route::patch('/{id}/status', [OutboundController::class, 'updateStatus'])->name('outbound.update-status');
    Route::post('/{id}/batalkan', [OutboundController::class, 'cancel'])->name('outbound.cancel');
    Route::post('/{id}/aktifkan', [OutboundController::class, 'reactivate'])->name('outbound.reactivate');
    Route::post('/{id}/proses-ulang', [OutboundController::class, 'reprocess'])->name('outbound.reprocess');
    Route::get('/{id}/edit', [OutboundController::class, 'edit'])->name('outbound.edit');
    Route::put('/{id}', [OutboundController::class, 'update'])->name('outbound.update');
    Route::get('/{id}', [OutboundController::class, 'show'])->name('outbound.show');
});

// ==================== RETUR (GUDANG) ====================
Route::middleware(['auth', 'role:OWNER,SUPERVISOR,ADMIN_GUDANG,STAFF_GUDANG'])->prefix('gudang/retur')->name('gudang.')->group(function () {
    Route::get('/', [ReturnController::class, 'index'])->name('retur');
    Route::get('/create', [ReturnController::class, 'create'])->name('retur.create');
    Route::post('/', [ReturnController::class, 'store'])->name('retur.store');
    Route::get('/{id}', [ReturnController::class, 'show'])->name('retur.show');
    Route::put('/{id}', [ReturnController::class, 'update'])->name('retur.update');
    Route::delete('/{id}', [ReturnController::class, 'destroy'])->name('retur.destroy');
});

// ==================== PICKING (GUDANG) ====================
Route::middleware(['auth', 'role:OWNER,SUPERVISOR,ADMIN_GUDANG,STAFF_GUDANG'])
    ->prefix('gudang/picking')
    ->name('gudang.')
    ->group(function () {
        Route::get('/', [PickingController::class, 'index'])->name('picking');
        Route::get('/create', [PickingController::class, 'create'])->name('picking.create');
        Route::post('/', [PickingController::class, 'store'])->name('picking.store');
        Route::get('/{id}', [PickingController::class, 'show'])->name('picking.show');
        Route::post('/{id}/start', [PickingController::class, 'start'])->name('picking.start');
        Route::post('/{sessionId}/items/{itemId}/pick', [PickingController::class, 'pickItem'])->name('picking.pick');
        Route::post('/{id}/scan', [PickingController::class, 'scan'])->middleware('scan.once')->name('picking.scan');
        Route::post('/{sessionId}/items/{itemId}/ketuk', [PickingController::class, 'tap'])->name('picking.tap');
        Route::post('/{sessionId}/items/{itemId}/tidak-ada', [PickingController::class, 'missing'])->name('picking.missing');
        Route::delete('/{id}', [PickingController::class, 'destroy'])->name('picking.destroy');
    });

// ==================== PICKING GABUNGAN (GUDANG) ====================
Route::middleware(['auth', 'role:OWNER,SUPERVISOR,ADMIN_GUDANG,STAFF_GUDANG'])
    ->prefix('gudang/picking-gabungan')
    ->name('gudang.picking-batch.')
    ->group(function () {
        Route::get('/create', [PickingBatchController::class, 'create'])->name('create');
        Route::post('/', [PickingBatchController::class, 'store'])->name('store');
        Route::post('/otomatis', [PickingBatchController::class, 'auto'])->name('auto');
        Route::get('/{batch}', [PickingBatchController::class, 'show'])->name('show');
        Route::post('/{batch}/scan', [PickingBatchController::class, 'scan'])->middleware('scan.once')->name('scan');
        Route::post('/{batch}/kurangi', [PickingBatchController::class, 'undo'])->name('undo');
        Route::post('/{batch}/tidak-ada', [PickingBatchController::class, 'missing'])->name('missing');
        Route::delete('/{batch}', [PickingBatchController::class, 'destroy'])->name('destroy');
    });

// ==================== KEMBALIKAN KE RAK (ORDER BATAL / ITEM DIGANTI) ====================
Route::middleware(['auth', 'role:OWNER,SUPERVISOR,ADMIN_GUDANG,STAFF_GUDANG'])
    ->prefix('gudang/kembalikan-ke-rak')
    ->name('gudang.restock')
    ->group(function () {
        Route::get('/', [RestockController::class, 'index']);
        Route::post('/scan', [RestockController::class, 'scan'])->middleware('scan.once')->name('.scan');
        Route::post('/{item}/ketuk', [RestockController::class, 'tap'])->name('.tap');
        Route::post('/ganti/{restockItem}/ketuk', [RestockController::class, 'tapChange'])->name('.tap-change');
    });

// ==================== SERAH TERIMA KURIR (GUDANG) ====================
Route::middleware(['auth', 'role:OWNER,SUPERVISOR,ADMIN_GUDANG,STAFF_GUDANG'])
    ->prefix('gudang/serah-terima')
    ->name('gudang.handover')
    ->group(function () {
        Route::get('/', [CourierHandoverController::class, 'index']);
        Route::post('/', [CourierHandoverController::class, 'store'])->name('.store');
        Route::post('/scan', [CourierHandoverController::class, 'scanAny'])->middleware('scan.once')->name('.scan-any');
        Route::get('/ekspedisi', [CourierHandoverController::class, 'couriers'])->name('.couriers');
        Route::post('/ekspedisi', [CourierHandoverController::class, 'saveCouriers'])->name('.couriers.save');
        Route::get('/{handover}', [CourierHandoverController::class, 'show'])->name('.show');
        Route::post('/{handover}/scan', [CourierHandoverController::class, 'scan'])->middleware('scan.once')->name('.scan');
        Route::post('/{handover}/tandai', [CourierHandoverController::class, 'markMany'])->name('.mark');
        Route::delete('/{handover}/paket/{order}', [CourierHandoverController::class, 'removeItem'])->name('.remove');
        Route::post('/{handover}/paket/{order}/kembalikan', [CourierHandoverController::class, 'restoreItem'])->name('.restore');
        Route::post('/{handover}/serahkan', [CourierHandoverController::class, 'finish'])->name('.finish');
        Route::get('/{handover}/manifest', [CourierHandoverController::class, 'print'])->name('.print');
        Route::get('/{handover}/bukti/{type}', [CourierHandoverController::class, 'proof'])->whereIn('type', ['tanda-tangan', 'foto'])->name('.proof');
        Route::delete('/{handover}', [CourierHandoverController::class, 'destroy'])->name('.destroy');
    });

// ==================== PACKING (GUDANG) ====================
Route::middleware(['auth', 'role:OWNER,SUPERVISOR,ADMIN_GUDANG,STAFF_GUDANG'])
    ->prefix('gudang/packing')
    ->name('gudang.')
    ->group(function () {
        Route::get('/', [PackingController::class, 'index'])->name('packing');
        Route::get('/create', [PackingController::class, 'create'])->name('packing.create');
        Route::post('/', [PackingController::class, 'store'])->name('packing.store');
        Route::get('/{id}', [PackingController::class, 'show'])->name('packing.show');
        Route::post('/{id}/start', [PackingController::class, 'start'])->name('packing.start');
        Route::post('/{sessionId}/items/{itemId}/pack', [PackingController::class, 'packItem'])->name('packing.pack');
        Route::post('/{id}/scan', [PackingController::class, 'scan'])->middleware('scan.once')->name('packing.scan');
        Route::post('/{sessionId}/items/{itemId}/ketuk', [PackingController::class, 'tap'])->name('packing.tap');
        Route::post('/{sessionId}/items/{itemId}/masalah', [PackingController::class, 'problem'])->name('packing.problem');
        Route::post('/{id}/resi', [PackingController::class, 'resi'])->name('packing.resi');
        Route::delete('/{id}', [PackingController::class, 'destroy'])->name('packing.destroy');
    });

// ==================== PACKING GABUNGAN (GUDANG) ====================
Route::middleware(['auth', 'role:OWNER,SUPERVISOR,ADMIN_GUDANG,STAFF_GUDANG'])
    ->prefix('gudang/packing-gabungan')
    ->name('gudang.packing-batch.')
    ->group(function () {
        Route::post('/', [PackingBatchController::class, 'store'])->name('store');
        Route::post('/otomatis', [PackingBatchController::class, 'auto'])->name('auto');
        Route::post('/dari-picking/{pickingBatch}', [PackingBatchController::class, 'fromPicking'])->name('from-picking');
        Route::get('/{batch}', [PackingBatchController::class, 'show'])->name('show');
        Route::post('/{batch}/scan', [PackingBatchController::class, 'scan'])->middleware('scan.once')->name('scan');
    });

// ==================== TRANSFER STOK (GUDANG) ====================
Route::middleware(['auth', 'role:OWNER,SUPERVISOR,ADMIN_GUDANG,STAFF_GUDANG'])->prefix('gudang/transfer')->group(function () {
    Route::get('/', [TransferController::class, 'index'])->name('gudang.transfer');
    Route::post('/', [TransferController::class, 'store'])->name('gudang.transfer.store');
    Route::get('/isi', [TransferController::class, 'lookup'])->name('gudang.transfer.lookup');
});

// ==================== STOCK OPNAME (GUDANG) ====================
Route::middleware(['auth', 'role:OWNER,SUPERVISOR,ADMIN_GUDANG,STAFF_GUDANG'])->prefix('gudang/opname')->group(function () {
    Route::get('/', [StockOpnameController::class, 'index'])->name('gudang.opname');
    Route::get('/create', [StockOpnameController::class, 'create'])->name('gudang.opname.create');
    Route::post('/', [StockOpnameController::class, 'store'])->name('gudang.opname.store');
    Route::get('/{id}', [StockOpnameController::class, 'show'])->name('gudang.opname.show');
    Route::post('/{id}/start', [StockOpnameController::class, 'start'])->name('gudang.opname.start');
    Route::post('/{id}/update', [StockOpnameController::class, 'updatePhysicalQty'])->name('gudang.opname.update');
    Route::post('/{id}/item', [StockOpnameController::class, 'addItem'])->name('gudang.opname.add-item');
    Route::delete('/{id}/item/{item}', [StockOpnameController::class, 'removeItem'])->name('gudang.opname.remove-item');
    Route::post('/{id}/produk', [StockOpnameController::class, 'addSku'])->name('gudang.opname.add-sku');
    Route::post('/{id}/produk/ganti', [StockOpnameController::class, 'replaceSku'])->name('gudang.opname.replace-sku');
    Route::post('/{id}/produk/hapus', [StockOpnameController::class, 'removeSku'])->name('gudang.opname.remove-sku');
    Route::post('/{id}/complete', [StockOpnameController::class, 'complete'])->name('gudang.opname.complete');
    Route::post('/{id}/setujui', [StockOpnameController::class, 'approve'])->name('gudang.opname.approve');
    Route::post('/{id}/tolak', [StockOpnameController::class, 'reject'])->name('gudang.opname.reject');
    Route::delete('/{id}', [StockOpnameController::class, 'destroy'])->name('gudang.opname.destroy');
});

// ==================== WAREHOUSE MAPPING (GUDANG) ====================
// Persetujuan Stok: opname dari staf dan laporan barang tidak ada di rak
Route::middleware(['auth', 'role:OWNER,SUPERVISOR'])
    ->prefix('gudang/persetujuan-stok')
    ->name('gudang.stock-approvals')
    ->group(function () {
        Route::get('/', [StockApprovalController::class, 'index']);
        Route::post('/barang-tidak-ada/{report}/setujui', [StockApprovalController::class, 'approveMissing'])->name('.missing.approve');
        Route::post('/barang-tidak-ada/{report}/tolak', [StockApprovalController::class, 'rejectMissing'])->name('.missing.reject');
    });

Route::middleware(['auth', 'role:OWNER,SUPERVISOR,ADMIN_GUDANG,STAFF_GUDANG'])
    ->prefix('gudang/mapping')
    ->group(function () {
        Route::get('/', [WarehouseMappingController::class, 'index'])->name('gudang.mapping');
        Route::get('/{rackCode}', [WarehouseMappingController::class, 'show'])->name('gudang.mapping.show');
        Route::post('/{rackCode}/assign', [WarehouseMappingController::class, 'assign'])->name('gudang.mapping.assign');
        Route::post('/{rackCode}/ubah', [WarehouseMappingController::class, 'bulkUpdate'])->name('gudang.mapping.bulk-update');
        Route::post('/{rackCode}/hapus', [WarehouseMappingController::class, 'bulkDelete'])->name('gudang.mapping.bulk-delete');
        Route::post('/{rackCode}/aturan-baris', [WarehouseMappingController::class, 'saveRowRules'])->name('gudang.mapping.row-rules');
        Route::delete('/{rackCode}/{sku}', [WarehouseMappingController::class, 'unassign'])->name('gudang.mapping.unassign');
    });

// Pencarian cepat di atas setiap halaman
Route::middleware('auth')->get('/cari', [SearchController::class, 'index'])->name('search');

// Cek barang & lokasi (hanya baca, tidak mengubah stok)
Route::middleware(['auth', 'role:OWNER,SUPERVISOR,ADMIN_GUDANG,STAFF_GUDANG'])
    ->prefix('gudang/scanner')
    ->name('gudang.')
    ->group(function () {
        Route::get('/', [BarcodeScannerController::class, 'index'])->name('scanner');
        Route::get('/lookup', [BarcodeScannerController::class, 'lookup'])->name('scanner.lookup');
    });

// Thermal Printer
Route::middleware(['auth', 'role:OWNER,SUPERVISOR,ADMIN_GUDANG,STAFF_GUDANG'])
    ->prefix('gudang/printer')
    ->name('gudang.')
    ->group(function () {
        Route::get('/', [PrinterController::class, 'index'])->name('printer');
        Route::post('/preview-label', [PrinterController::class, 'previewLabel'])->name('printer.preview-label');
        Route::post('/download-pdf', [PrinterController::class, 'downloadPdf'])->name('printer.download-pdf');
        Route::post('/print-sku', [PrinterController::class, 'printSkuLabel'])->name('printer.print-sku');
        Route::post('/preview-zpl', [PrinterController::class, 'previewZpl'])->name('printer.preview');
        Route::post('/print-shipping', [PrinterController::class, 'printShippingLabel'])->name('printer.print-shipping');
        Route::post('/save-template', [PrinterController::class, 'saveTemplate'])->middleware('role:OWNER,SUPERVISOR,ADMIN_GUDANG')->name('printer.save-template');
        Route::put('/template/{id}', [PrinterController::class, 'updateTemplate'])->middleware('role:OWNER,SUPERVISOR,ADMIN_GUDANG')->name('printer.update-template');
        Route::delete('/template/{id}', [PrinterController::class, 'deleteTemplate'])->middleware('role:OWNER,SUPERVISOR,ADMIN_GUDANG')->name('printer.delete-template');
        Route::post('/test-connection', [PrinterController::class, 'testConnection'])->name('printer.test');
    });

// Lonceng "Tugas Hari Ini" diperbarui otomatis (resources/js/work-poll.js)
Route::get('/tugas/ringkas', \App\Http\Controllers\WorkQueuePollController::class)->middleware('auth')->name('work-queue.poll');

// Tugas staf (tampilan HP), cetak label dari browser, QR perintah, dan tutup kiriman harian
Route::middleware(['auth', 'role:OWNER,SUPERVISOR,ADMIN_GUDANG,STAFF_GUDANG'])
    ->prefix('gudang')
    ->name('gudang.')
    ->group(function () {
        Route::get('/tugas', [TaskController::class, 'index'])->name('tugas');
        Route::get('/isi-ulang-rak', [ReplenishmentController::class, 'index'])->name('replenishment');
        Route::get('/label/sku', [LabelController::class, 'sku'])->name('label.sku');
        Route::get('/label/rak', [LabelController::class, 'bins'])->name('label.bins');
        Route::get('/label/perintah', [LabelController::class, 'commands'])->name('label.commands');
        Route::post('/perintah', [ScanCommandController::class, 'run'])->name('command');
        Route::get('/tutup-kiriman', [ShipmentClosingController::class, 'index'])->name('closing');
        Route::post('/tutup-kiriman', [ShipmentClosingController::class, 'store'])->name('closing.store');
        Route::get('/label/kirim-massal', [LabelController::class, 'shippingBulk'])->name('label.shipping-bulk');
        Route::get('/label/kirim/{order}', [LabelController::class, 'shipping'])->name('label.shipping');
    });

// ==================== REPORTS (OWNER & SUPERVISOR) ====================
Route::middleware(['auth', 'role:OWNER,SUPERVISOR'])->prefix('reports')->group(function () {
    Route::get('/', [ReportController::class, 'index'])->name('reports.index');
    Route::get('/stock', [ReportController::class, 'stock'])->name('reports.stock');
    Route::get('/movement', [ReportController::class, 'movement'])->name('reports.movement');
    Route::get('/opname', [ReportController::class, 'opname'])->name('reports.opname');
    Route::get('/kinerja', [InsightReportController::class, 'performance'])->name('reports.performance');
    Route::get('/barang-lambat', [InsightReportController::class, 'slowMoving'])->name('reports.slow-moving');
    Route::get('/akurasi-opname', [InsightReportController::class, 'opnameAccuracy'])->name('reports.opname-accuracy');
    Route::get('/nilai-stok', [InsightReportController::class, 'stockValue'])->name('reports.stock-value');
    Route::get('/ketepatan-kirim', [InsightReportController::class, 'shipping'])->name('reports.shipping');
    Route::get('/import-sku', function () {
        return view('reports.import-sku');
    })->name('reports.import-sku-form');
    // Import ulang memakai alur pratinjau yang sama dengan halaman Master SKU
    Route::post('/import-sku', [MasterSkuController::class, 'import'])->name('reports.import-sku');
    Route::get('/download-template', [ReportController::class, 'downloadTemplate'])->name('reports.download-template');
});

// ==================== PROFIL (SEMUA USER: ubah profil sendiri) ====================
Route::middleware(['auth'])->prefix('settings')->name('settings.')->group(function () {
    Route::get('/profile', [SettingsController::class, 'profile'])->name('update-profile');
    Route::put('/profile', [SettingsController::class, 'updateProfile'])->name('profile.update');
    Route::get('/foto-profil/{user}', [SettingsController::class, 'photo'])->name('photo');

    // Passkey milik sendiri: daftarkan perangkat ini, hapus perangkat lama
    Route::post('/passkey/opsi', [PasskeyController::class, 'registerOptions'])->middleware('throttle:20,1')->name('passkey.register.options');
    Route::post('/passkey', [PasskeyController::class, 'register'])->middleware('throttle:20,1')->name('passkey.register');
    Route::delete('/passkey/{id}', [PasskeyController::class, 'destroy'])->name('passkey.destroy');
    // Cabut "Tetap masuk" di semua perangkat lain
    Route::post('/keluar-perangkat-lain', [LoginController::class, 'logoutOtherDevices'])->name('logout-other-devices');
});

// ==================== SETTINGS (OWNER ONLY) ====================
Route::middleware(['auth', 'role:OWNER'])->prefix('settings')->name('settings.')->group(function () {
    Route::get('/', [SettingsController::class, 'index'])->name('index');
    Route::put('/', [SettingsController::class, 'update'])->name('update');
    Route::put('/whatsapp', [SettingsController::class, 'updateWhatsApp'])->name('whatsapp');
    Route::post('/whatsapp/tes', [SettingsController::class, 'testWhatsApp'])->name('whatsapp.test');
    Route::post('/whatsapp/token', [SettingsController::class, 'whatsAppToken'])->name('whatsapp.token');
    Route::get('/whatsapp/koneksi', [SettingsController::class, 'whatsAppAgentStatus'])->name('whatsapp.agent');
    Route::post('/whatsapp/koneksi', [SettingsController::class, 'whatsAppAgentCommand'])->name('whatsapp.agent.command');
    Route::put('/laporan-harian', [SettingsController::class, 'updateDailyReport'])->name('daily-report');
    Route::post('/laporan-harian/tes', [SettingsController::class, 'testDailyReport'])->name('daily-report.test');
    Route::post('/clear-cache', function () {
        \Illuminate\Support\Facades\Artisan::call('cache:clear');
        \Illuminate\Support\Facades\Artisan::call('view:clear');
        \Illuminate\Support\Facades\Artisan::call('config:clear');
        \App\Models\AuditTrail::record('CLEAR_CACHE', 'SETTINGS');
        return back()->with('success', 'Cache dibersihkan.');
    })->name('clear-cache');
});

// ==================== USERS (OWNER) ====================
Route::middleware(['auth', 'role:OWNER'])->prefix('users')->group(function () {
    Route::get('/', [UserController::class, 'index'])->name('users.index');
    Route::get('/create', [UserController::class, 'create'])->name('users.create');
    Route::post('/', [UserController::class, 'store'])->name('users.store');
    Route::get('/{id}/edit', [UserController::class, 'edit'])->name('users.edit');
    Route::put('/{id}', [UserController::class, 'update'])->name('users.update');
    Route::delete('/{id}', [UserController::class, 'destroy'])->name('users.destroy');
    Route::patch('/{id}/toggle-status', [UserController::class, 'toggleStatus'])->name('users.toggle-status');
});

// ==================== PERSETUJUAN AKUN GOOGLE (OWNER & SUPERVISOR) ====================
Route::middleware(['auth', 'role:OWNER,SUPERVISOR'])->prefix('persetujuan-akun')->name('account-approvals.')->group(function () {
    Route::get('/', [AccountApprovalController::class, 'index'])->name('index');
    Route::patch('/{id}/setujui', [AccountApprovalController::class, 'approve'])->name('approve');
    Route::patch('/{id}/tolak', [AccountApprovalController::class, 'reject'])->name('reject');
});

// ==================== AUDIT TRAIL (OWNER & SUPERVISOR) ====================
Route::middleware(['auth', 'role:OWNER,SUPERVISOR'])->get('/audit-trails', [AuditTrailController::class, 'index'])->name('audit-trails.index');
