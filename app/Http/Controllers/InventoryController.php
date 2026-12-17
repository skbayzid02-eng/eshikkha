<?php

namespace App\Http\Controllers;

use App\Models\AcademicYear;
use App\Models\AccountTransaction;
use App\Models\Institution;
use App\Models\InventoryItem;
use App\Models\InventoryMovement;
use App\Services\ActivityLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;

class InventoryController extends Controller
{
    protected function getActiveInstitution(): Institution
    {
        $user = Auth::user();

        if ($user && $user->role !== 'super_admin') {
            $institution = $user->institution_id ? Institution::find($user->institution_id) : null;
            if (! $institution) {
                abort(403, 'আপনার অ্যাকাউন্টের সাথে কোনো বৈধ শিক্ষা প্রতিষ্ঠান যুক্ত নেই।');
            }
            session(['active_institution_id' => $institution->id]);

            return $institution;
        }

        $sessionInstitutionId = session('active_institution_id');
        if ($sessionInstitutionId) {
            $institution = Institution::find($sessionInstitutionId);
            if ($institution) {
                return $institution;
            }
        }

        $default = Institution::where('status', 'active')->first() ?? Institution::firstOrFail();
        session(['active_institution_id' => $default->id]);

        return $default;
    }

    protected function getActiveAcademicYear(?Institution $institution = null): ?AcademicYear
    {
        $institution = $institution ?: $this->getActiveInstitution();

        $sessionYearId = session('active_academic_year_id');
        if ($sessionYearId) {
            $year = $institution->academicYears()->find($sessionYearId);
            if ($year) {
                return $year;
            }
        }

        $activeYear = $institution->academicYears()->where('is_active', true)->first()
            ?? $institution->academicYears()->latest('id')->first();

        if ($activeYear) {
            session(['active_academic_year_id' => $activeYear->id]);
        }

        return $activeYear;
    }

    protected function generateItemCode(Institution $institution): string
    {
        $seq = $institution->inventoryItems()->count() + 1;

        do {
            $candidate = 'INV-'.str_pad((string) $seq, 4, '0', STR_PAD_LEFT);
            $seq++;
        } while ($institution->inventoryItems()->where('item_code', $candidate)->exists());

        return $candidate;
    }

    /**
     * Institution Panel: Inventory & Store Management Dashboard.
     */
    public function index(Request $request): View
    {
        $institution = $this->getActiveInstitution();
        $activeYear = $this->getActiveAcademicYear($institution);
        $allInstitutions = Institution::orderBy('name')->get();
        $allAcademicYears = $institution->academicYears()->orderByDesc('is_active')->orderByDesc('id')->get();

        $activeTab = $request->query('tab', 'stock');
        if (! in_array($activeTab, ['stock', 'equipment', 'transactions', 'damaged_lost'], true)) {
            $activeTab = 'stock';
        }

        $filterCategory = $request->query('category');

        $allItems = $institution->inventoryItems()
            ->latest('id')
            ->get();

        $items = $allItems
            ->when($filterCategory, fn ($c) => $c->where('category', $filterCategory))
            ->values();

        $equipmentItems = $allItems
            ->whereIn('category', ['furniture', 'computer_equipment', 'lab_science'])
            ->values();

        $allMovements = $institution->inventoryMovements()
            ->with('item')
            ->orderByDesc('movement_date')
            ->orderByDesc('id')
            ->get();

        $tradeMovements = $allMovements
            ->whereIn('movement_type', [InventoryMovement::TYPE_PURCHASE, InventoryMovement::TYPE_SALE])
            ->values();

        $damagedLostMovements = $allMovements
            ->whereIn('movement_type', [InventoryMovement::TYPE_DAMAGED, InventoryMovement::TYPE_LOST])
            ->values();

        $stats = [
            'total_items' => $allItems->count(),
            'total_stock_qty' => (int) $allItems->sum('stock_quantity'),
            'low_stock_count' => $allItems->filter(fn (InventoryItem $i) => $i->isLowStock())->count(),
            'total_stock_value' => (float) $allItems->sum(fn (InventoryItem $i) => $i->stockValue()),
            'furniture_qty' => (int) $allItems->where('category', 'furniture')->sum('stock_quantity'),
            'computer_qty' => (int) $allItems->where('category', 'computer_equipment')->sum('stock_quantity'),
            'total_purchase_amount' => (float) $allMovements->where('movement_type', InventoryMovement::TYPE_PURCHASE)->sum('total_amount'),
            'total_sale_amount' => (float) $allMovements->where('movement_type', InventoryMovement::TYPE_SALE)->sum('total_amount'),
            'damaged_qty' => (int) $allItems->sum('damaged_quantity'),
            'lost_qty' => (int) $allItems->sum('lost_quantity'),
            'damaged_lost_value' => (float) $damagedLostMovements->sum('total_amount'),
        ];

        return view('institution.inventory', compact(
            'institution',
            'allInstitutions',
            'activeYear',
            'allAcademicYears',
            'activeTab',
            'allItems',
            'items',
            'equipmentItems',
            'tradeMovements',
            'damagedLostMovements',
            'stats',
            'filterCategory'
        ));
    }

    /**
     * Store a new Inventory / Store Item.
     */
    public function storeItem(Request $request): RedirectResponse
    {
        $institution = $this->getActiveInstitution();

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'category' => 'required|in:furniture,computer_equipment,lab_science,stationery,sports,other',
            'unit' => 'required|string|max:30',
            'location' => 'nullable|string|max:120',
            'brand_model' => 'nullable|string|max:120',
            'unit_price' => 'required|numeric|min:0|max:10000000',
            'stock_quantity' => 'required|integer|min:0|max:1000000',
            'min_stock_level' => 'nullable|integer|min:0|max:100000',
            'notes' => 'nullable|string|max:500',
        ]);

        $item = InventoryItem::create([
            'institution_id' => $institution->id,
            'item_code' => $this->generateItemCode($institution),
            'name' => trim($validated['name']),
            'category' => $validated['category'],
            'unit' => trim($validated['unit']),
            'location' => $validated['location'] ?? null,
            'brand_model' => $validated['brand_model'] ?? null,
            'unit_price' => (float) $validated['unit_price'],
            'stock_quantity' => (int) $validated['stock_quantity'],
            'min_stock_level' => (int) ($validated['min_stock_level'] ?? 5),
            'condition_status' => 'good',
            'notes' => $validated['notes'] ?? null,
        ]);

        ActivityLogger::record(
            'inventory',
            'inventory.item.created',
            "স্টোরে নতুন মালামাল '{$item->name}' ({$item->stock_quantity} {$item->unit}) যুক্ত করা হয়েছে।",
            $item,
            $institution->id,
            ['item_code' => $item->item_code, 'category' => $item->category, 'stock' => $item->stock_quantity],
            'success'
        );

        return redirect()
            ->route('institution.inventory', ['tab' => 'stock'])
            ->with('success', "মালামাল '{$item->name}' ({$item->item_code}) সফলভাবে স্টোরে যুক্ত হয়েছে।");
    }

    /**
     * Delete an Inventory Item.
     */
    public function destroyItem(InventoryItem $inventoryItem): RedirectResponse
    {
        $institution = $this->getActiveInstitution();
        if ($inventoryItem->institution_id !== $institution->id) {
            abort(404);
        }

        $name = $inventoryItem->name;
        $inventoryItem->delete();

        return redirect()
            ->route('institution.inventory', ['tab' => 'stock'])
            ->with('success', "মালামাল '{$name}' স্টোর তালিকা থেকে মুছে ফেলা হয়েছে।");
    }

    /**
     * Record Purchase, Sale, Damaged, or Lost Stock Movement.
     */
    public function storeMovement(Request $request): RedirectResponse
    {
        $institution = $this->getActiveInstitution();
        $activeYear = $this->getActiveAcademicYear($institution);

        $validated = $request->validate([
            'inventory_item_id' => 'required|integer|exists:inventory_items,id',
            'movement_type' => 'required|in:purchase,sale,damaged,lost',
            'quantity' => 'required|integer|min:1|max:1000000',
            'unit_price' => 'nullable|numeric|min:0|max:10000000',
            'party_name' => 'nullable|string|max:255',
            'payment_method' => 'nullable|in:Cash,Bank,bKash,Nagad,Rocket',
            'movement_date' => 'required|date',
            'post_to_ledger' => 'nullable|boolean',
            'remarks' => 'nullable|string|max:500',
        ]);

        $item = $institution->inventoryItems()->findOrFail($validated['inventory_item_id']);
        $type = $validated['movement_type'];
        $qty = (int) $validated['quantity'];

        if (in_array($type, [InventoryMovement::TYPE_SALE, InventoryMovement::TYPE_DAMAGED, InventoryMovement::TYPE_LOST], true) && $item->stock_quantity < $qty) {
            return back()->with('error', "'{$item->name}' এর পর্যাপ্ত স্টক নেই (বর্তমান স্টক: {$item->stock_quantity} {$item->unit})।");
        }

        $unitPrice = isset($validated['unit_price']) && $validated['unit_price'] !== '' && $validated['unit_price'] !== null
            ? (float) $validated['unit_price']
            : (float) $item->unit_price;
        $totalAmount = round($qty * $unitPrice, 2);

        $prefix = match ($type) {
            InventoryMovement::TYPE_PURCHASE => 'PUR',
            InventoryMovement::TYPE_SALE => 'SAL',
            InventoryMovement::TYPE_DAMAGED => 'DMG',
            InventoryMovement::TYPE_LOST => 'LST',
            default => 'MOV',
        };
        $refNo = "{$prefix}-".date('Ymd').'-'.strtoupper(Str::random(4));
        $actorName = Auth::user()?->name ?? 'স্টোর কিপার';
        $postToLedger = $request->boolean('post_to_ledger', true);

        $movement = DB::transaction(function () use (
            $institution,
            $activeYear,
            $item,
            $type,
            $qty,
            $unitPrice,
            $totalAmount,
            $refNo,
            $actorName,
            $postToLedger,
            $validated
        ): InventoryMovement {
            $accountTxId = null;

            if ($type === InventoryMovement::TYPE_PURCHASE) {
                $item->increment('stock_quantity', $qty);
                if ($unitPrice > 0) {
                    $item->update(['unit_price' => $unitPrice]);
                }

                if ($postToLedger && $totalAmount > 0) {
                    $tx = AccountTransaction::create([
                        'institution_id' => $institution->id,
                        'academic_year_id' => $activeYear?->id,
                        'voucher_no' => 'VCH-INV-'.date('Ymd').'-'.strtoupper(Str::random(5)),
                        'type' => 'expense',
                        'category_name' => 'মালামাল ও সরঞ্জাম ক্রয়',
                        'title' => "স্টোর ক্রয় — {$item->name} ({$qty} {$item->unit})",
                        'amount' => $totalAmount,
                        'payment_method' => $validated['payment_method'] ?? 'Cash',
                        'transaction_ref' => $refNo,
                        'party_name' => $validated['party_name'] ?? 'সরবরাহকারী',
                        'transaction_date' => $validated['movement_date'],
                        'notes' => $validated['remarks'] ?? "রেফারেন্স: {$refNo}",
                        'recorded_by' => $actorName,
                    ]);
                    $accountTxId = $tx->id;
                }
            } elseif ($type === InventoryMovement::TYPE_SALE) {
                $item->decrement('stock_quantity', $qty);

                if ($postToLedger && $totalAmount > 0) {
                    $tx = AccountTransaction::create([
                        'institution_id' => $institution->id,
                        'academic_year_id' => $activeYear?->id,
                        'voucher_no' => 'VCH-INV-'.date('Ymd').'-'.strtoupper(Str::random(5)),
                        'type' => 'income',
                        'category_name' => 'স্টোর মালামাল বিক্রয়',
                        'title' => "স্টোর বিক্রয় — {$item->name} ({$qty} {$item->unit})",
                        'amount' => $totalAmount,
                        'payment_method' => $validated['payment_method'] ?? 'Cash',
                        'transaction_ref' => $refNo,
                        'party_name' => $validated['party_name'] ?? 'ক্রেতা',
                        'transaction_date' => $validated['movement_date'],
                        'notes' => $validated['remarks'] ?? "রেফারেন্স: {$refNo}",
                        'recorded_by' => $actorName,
                    ]);
                    $accountTxId = $tx->id;
                }
            } elseif ($type === InventoryMovement::TYPE_DAMAGED) {
                $item->decrement('stock_quantity', $qty);
                $item->increment('damaged_quantity', $qty);
            } elseif ($type === InventoryMovement::TYPE_LOST) {
                $item->decrement('stock_quantity', $qty);
                $item->increment('lost_quantity', $qty);
            }

            return InventoryMovement::create([
                'institution_id' => $institution->id,
                'inventory_item_id' => $item->id,
                'reference_no' => $refNo,
                'movement_type' => $type,
                'quantity' => $qty,
                'unit_price' => $unitPrice,
                'total_amount' => $totalAmount,
                'party_name' => $validated['party_name'] ?? null,
                'payment_method' => $validated['payment_method'] ?? null,
                'movement_date' => $validated['movement_date'],
                'account_transaction_id' => $accountTxId,
                'recorded_by' => $actorName,
                'remarks' => $validated['remarks'] ?? null,
            ]);
        });

        $redirectTab = in_array($type, [InventoryMovement::TYPE_DAMAGED, InventoryMovement::TYPE_LOST], true)
            ? 'damaged_lost'
            : 'transactions';

        ActivityLogger::record(
            'inventory',
            "inventory.movement.{$type}",
            "'{$item->name}' ({$qty} {$item->unit}) — {$movement->movementTypeLabel()} নথিভুক্ত হয়েছে।",
            $movement,
            $institution->id,
            ['reference_no' => $refNo, 'quantity' => $qty, 'total_amount' => $totalAmount],
            in_array($type, [InventoryMovement::TYPE_DAMAGED, InventoryMovement::TYPE_LOST], true) ? 'warning' : 'success'
        );

        return redirect()
            ->route('institution.inventory', ['tab' => $redirectTab])
            ->with('success', "'{$item->name}' ({$qty} {$item->unit}) এর {$movement->movementTypeLabel()} সফলভাবে সংরক্ষিত হয়েছে (রেফ: {$refNo})।");
    }

    /**
     * Printable Inventory & Store Reports: Stock Register, Purchase/Sale Ledger, Damaged & Lost Report.
     */
    public function print(Request $request): View
    {
        $institution = $this->getActiveInstitution();
        $mode = $request->query('mode', 'stock');

        $items = $institution->inventoryItems()->orderBy('category')->orderBy('name')->get();
        $movements = $institution->inventoryMovements()
            ->with('item')
            ->when($mode === 'damaged_lost', fn ($q) => $q->whereIn('movement_type', ['damaged', 'lost']))
            ->when($mode === 'transactions', fn ($q) => $q->whereIn('movement_type', ['purchase', 'sale']))
            ->orderByDesc('movement_date')
            ->orderByDesc('id')
            ->get();

        return view('institution.inventory_print', compact(
            'institution',
            'mode',
            'items',
            'movements'
        ));
    }
}
