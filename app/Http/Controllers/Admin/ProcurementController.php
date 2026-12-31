<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Department;
use App\Models\GoodsReceivedVoucher;
use App\Models\InventoryCategory;
use App\Models\InventoryItem;
use App\Models\InventoryWarehouse;
use App\Models\ProcurementRequisition;
use App\Models\ProcurementRequisitionReview;
use App\Models\PurchaseOrder;
use App\Models\School;
use App\Models\User;
use App\Models\Vendor;
use App\Notifications\ProcurementRequisitionReviewedNotification;
use App\Notifications\ProcurementRequisitionSubmittedNotification;
use App\Services\InventoryReceivingService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class ProcurementController extends Controller
{
    public function dashboard(Request $request)
    {
        $school = $this->school();
        $user = auth()->user();
        $canViewAll = $user->can('procurement.approve')
            || $user->can('procurement.view')
            || $user->can('procurement.grv.view')
            || $user->can('procurement.supplier-invoices.view');

        $statusFilter = trim((string) $request->query('status', ''));
        if (! in_array($statusFilter, ['draft', 'submitted', 'approved', 'on_hold', 'returned', 'declined', 'rejected'], true)) {
            $statusFilter = '';
        }
        $mineOnly = $request->boolean('mine');

        $requisitions = ProcurementRequisition::where('school_id', $school->id)
            ->when(! $canViewAll || $mineOnly, fn ($query) => $query->where('requested_by', $user->id))
            ->when($statusFilter !== '', function ($query) use ($statusFilter) {
                if ($statusFilter === 'declined') {
                    $query->whereIn('status', ['declined', 'rejected']);
                } else {
                    $query->where('status', $statusFilter);
                }
            })
            ->with(['requester', 'department', 'items.item', 'purchaseOrder'])
            ->latest()
            ->paginate(15, ['*'], 'requisitions_page')
            ->withQueryString();

        $purchaseOrders = PurchaseOrder::where('school_id', $school->id)
            ->when(! $canViewAll, fn ($query) => $query->whereHas('requisition', fn ($q) => $q->where('requested_by', $user->id)))
            ->with(['vendor', 'requisition'])
            ->latest()
            ->limit(10)
            ->get();

        $requisitionStats = ProcurementRequisition::where('school_id', $school->id)
            ->when(! $canViewAll, fn ($query) => $query->where('requested_by', $user->id));
        $purchaseOrderStats = PurchaseOrder::where('school_id', $school->id)
            ->when(! $canViewAll, fn ($query) => $query->whereHas('requisition', fn ($q) => $q->where('requested_by', $user->id)));
        $stats = [
            'awaiting_review' => (clone $requisitionStats)->whereIn('status', ['submitted', 'on_hold'])->count(),
            'approved' => (clone $requisitionStats)->where('status', 'approved')->count(),
            'my_requisitions' => ProcurementRequisition::where('school_id', $school->id)->where('requested_by', $user->id)->count(),
            'open_rfqs' => \App\Models\ProcurementRfq::where('school_id', $school->id)->whereIn('status', ['published', 'draft'])->count(),
            'pending_comparisons' => \App\Models\ProcurementComparison::where('school_id', $school->id)->where('status', 'submitted')->count(),
            'draft_orders' => (clone $purchaseOrderStats)->where('status', 'draft')->count(),
            'issued_orders' => (clone $purchaseOrderStats)->where('status', 'issued')->count(),
        ];

        return view('admin.procurement.dashboard', compact('school', 'requisitions', 'purchaseOrders', 'stats', 'statusFilter', 'mineOnly'));
    }

    public function createRequisition()
    {
        $school = $this->school();

        return view('admin.procurement.requisition-form', [
            'requisition' => null,
            'items' => InventoryItem::where('school_id', $school->id)->where('is_active', true)->orderBy('name')->get(),
            'categories' => InventoryCategory::where('school_id', $school->id)->where('is_active', true)->orderBy('name')->get(),
            'departments' => Department::where('school_id', $school->id)->where('is_active', true)->orderBy('name')->get(),
            'warehouses' => InventoryWarehouse::where('school_id', $school->id)->where('is_active', true)->orderBy('name')->get(),
        ]);
    }

    /**
     * Quick-create a missing Physical Stock or Service item directly from the Requisition form (AJAX).
     */
    public function quickStoreItem(Request $request)
    {
        $school = $this->school();

        $validated = $request->validate([
            'item_type' => ['required', Rule::in(['consumable', 'service', 'asset'])],
            'name' => ['required', 'string', 'max:180'],
            'unit_of_measure' => ['required', 'string', 'max:30'],
            'inventory_category_id' => [
                'nullable',
                'integer',
                Rule::exists('inventory_categories', 'id')->where('school_id', $school->id),
            ],
            'code' => ['nullable', 'string', 'max:50'],
            'description' => ['nullable', 'string', 'max:500'],
        ]);

        $itemType = $validated['item_type'];
        $name = trim($validated['name']);
        $uom = trim($validated['unit_of_measure']);

        // Prevent duplicate name collision in same school
        $existing = InventoryItem::where('school_id', $school->id)
            ->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])
            ->first();
        if ($existing) {
            if (! $existing->is_active) {
                $existing->update(['is_active' => true]);
            }
            $typeTag = $existing->item_type === 'service' ? 'Service' : ($existing->item_type === 'asset' ? 'Asset' : 'Stock');

            return response()->json([
                'ok' => true,
                'existed' => true,
                'item' => [
                    'id' => $existing->id,
                    'name' => $existing->name,
                    'code' => $existing->code,
                    'unit_of_measure' => $existing->unit_of_measure,
                    'item_type' => $existing->item_type,
                    'label' => "[{$typeTag}] {$existing->name} · {$existing->code} ({$existing->unit_of_measure})",
                ],
            ]);
        }

        // Resolve or auto-create category
        $categoryId = $validated['inventory_category_id'] ?? null;
        if (! $categoryId) {
            $defaultCode = $itemType === 'service' ? 'SRV' : ($itemType === 'asset' ? 'AST' : 'GEN');
            $defaultName = $itemType === 'service' ? 'Services' : ($itemType === 'asset' ? 'Fixed Assets & Equipment' : 'General Stock');
            $category = InventoryCategory::firstOrCreate(
                ['school_id' => $school->id, 'code' => $defaultCode],
                ['name' => $defaultName, 'is_active' => true]
            );
            $categoryId = $category->id;
        }

        // Resolve or auto-generate unique item code
        $code = strtoupper(trim((string) ($validated['code'] ?? '')));
        if ($code === '') {
            $prefix = $itemType === 'service' ? 'SRV' : ($itemType === 'asset' ? 'AST' : 'STK');
            do {
                $code = $prefix . '-' . strtoupper(Str::random(5));
            } while (InventoryItem::where('school_id', $school->id)->where('code', $code)->exists());
        } elseif (InventoryItem::where('school_id', $school->id)->where('code', $code)->exists()) {
            return response()->json([
                'ok' => false,
                'message' => "Item code \"{$code}\" already exists. Leave code blank to auto-generate a unique code.",
            ], 422);
        }

        $item = InventoryItem::create([
            'school_id' => $school->id,
            'inventory_category_id' => $categoryId,
            'code' => $code,
            'name' => $name,
            'item_type' => $itemType,
            'unit_of_measure' => $uom,
            'description' => $validated['description'] ?? null,
            'is_active' => true,
        ]);

        AuditLog::create([
            'school_id' => $school->id,
            'user_id' => auth()->id(),
            'action' => 'procurement_item_quick_created',
            'module' => 'procurement',
            'model_type' => InventoryItem::class,
            'model_id' => $item->id,
            'description' => "Quick-added {$itemType} catalogue item \"{$item->name}\" ({$item->code}) from requisition form.",
            'ip_address' => request()->ip(),
            'user_agent' => request()->userAgent(),
        ]);

        $typeTag = $itemType === 'service' ? 'Service' : ($itemType === 'asset' ? 'Asset' : 'Stock');

        return response()->json([
            'ok' => true,
            'existed' => false,
            'item' => [
                'id' => $item->id,
                'name' => $item->name,
                'code' => $item->code,
                'unit_of_measure' => $item->unit_of_measure,
                'item_type' => $item->item_type,
                'label' => "[{$typeTag}] {$item->name} · {$item->code} ({$item->unit_of_measure})",
            ],
        ]);
    }

    public function storeRequisition(Request $request)
    {
        $school = $this->school();
        $request->merge([
            'items' => collect($request->input('items', []))
                ->filter(fn ($line) => is_array($line) && (filled($line['inventory_item_id'] ?? null) || filled($line['quantity'] ?? null)))
                ->values()
                ->all(),
        ]);
        $validated = $this->validateRequisition($request, $school);

        $requisition = DB::transaction(function () use ($validated, $school) {
            $requisition = ProcurementRequisition::create([
                'school_id' => $school->id,
                'requisition_number' => 'REQ-'.Str::upper((string) Str::ulid()),
                'requested_by' => auth()->id(),
                'department_id' => $validated['department_id'] ?? null,
                'delivery_warehouse_id' => $validated['delivery_warehouse_id'] ?? null,
                'needed_by' => $validated['needed_by'] ?? null,
                'purpose' => $validated['purpose'],
            ]);

            foreach ($validated['items'] as $line) {
                $requisition->items()->create($line);
            }

            return $requisition;
        });

        return redirect()->route('admin.procurement.requisitions.show', $requisition)
            ->with('success', 'Requisition saved as draft.');
    }

    public function editRequisition(ProcurementRequisition $requisition)
    {
        $this->authorizeRequisition($requisition);
        abort_unless((int) $requisition->requested_by === (int) auth()->id(), 403);
        abort_unless(in_array($requisition->status, ['draft', 'returned', 'rejected'], true), 409, 'Only draft or returned requisitions can be edited.');

        $school = $this->school();
        $requisition->load('items');

        return view('admin.procurement.requisition-form', [
            'requisition' => $requisition,
            'items' => InventoryItem::where('school_id', $school->id)->where('is_active', true)->orderBy('name')->get(),
            'categories' => InventoryCategory::where('school_id', $school->id)->where('is_active', true)->orderBy('name')->get(),
            'departments' => Department::where('school_id', $school->id)->where('is_active', true)->orderBy('name')->get(),
            'warehouses' => InventoryWarehouse::where('school_id', $school->id)->where('is_active', true)->orderBy('name')->get(),
        ]);
    }

    public function updateRequisition(Request $request, ProcurementRequisition $requisition)
    {
        $this->authorizeRequisition($requisition);
        abort_unless((int) $requisition->requested_by === (int) auth()->id(), 403);
        abort_unless(in_array($requisition->status, ['draft', 'returned', 'rejected'], true), 409, 'Only draft or returned requisitions can be edited.');

        $school = $this->school();
        $request->merge([
            'items' => collect($request->input('items', []))
                ->filter(fn ($line) => is_array($line) && (filled($line['inventory_item_id'] ?? null) || filled($line['quantity'] ?? null)))
                ->values()
                ->all(),
        ]);
        $validated = $this->validateRequisition($request, $school);

        DB::transaction(function () use ($requisition, $validated) {
            $requisition->update([
                'department_id' => $validated['department_id'] ?? null,
                'delivery_warehouse_id' => $validated['delivery_warehouse_id'] ?? null,
                'needed_by' => $validated['needed_by'] ?? null,
                'purpose' => $validated['purpose'],
            ]);

            $requisition->items()->delete();
            foreach ($validated['items'] as $line) {
                $requisition->items()->create($line);
            }
        });

        if ($request->boolean('resubmit')) {
            return $this->submitRequisition($requisition);
        }

        return redirect()->route('admin.procurement.requisitions.show', $requisition)
            ->with('success', 'Requisition updated. Click "Submit for approval" when ready.');
    }

    public function showRequisition(ProcurementRequisition $requisition)
    {
        $this->authorizeRequisition($requisition);
        $requisition->load([
            'requester',
            'department',
            'deliveryWarehouse',
            'items.item.category',
            'reviews.reviewer',
            'meetingMinutes.recorder',
            'purchaseOrder.vendor',
            'purchaseOrder.items.item',
        ]);

        return view('admin.procurement.requisition-show', compact('requisition'));
    }

    public function submitRequisition(ProcurementRequisition $requisition)
    {
        $this->authorizeRequisition($requisition);
        abort_unless((int) $requisition->requested_by === (int) auth()->id(), 403);

        DB::transaction(function () use ($requisition) {
            $lockedRequisition = ProcurementRequisition::whereKey($requisition->id)->lockForUpdate()->firstOrFail();
            abort_unless((int) $lockedRequisition->requested_by === (int) auth()->id(), 403);
            abort_unless(in_array($lockedRequisition->status, ['draft', 'returned', 'rejected'], true), 409);
            abort_if($lockedRequisition->items()->count() === 0, 422, 'A requisition must have at least one item.');

            $lockedRequisition->update([
                'status' => 'submitted',
                'submitted_at' => now(),
            ]);

            AuditLog::create([
                'school_id' => $lockedRequisition->school_id,
                'user_id' => auth()->id(),
                'action' => 'procurement_requisition_submitted',
                'module' => 'procurement',
                'model_type' => ProcurementRequisition::class,
                'model_id' => $lockedRequisition->id,
                'description' => "Submitted procurement requisition {$lockedRequisition->requisition_number} for superior authorization.",
                'ip_address' => request()->ip(),
                'user_agent' => request()->userAgent(),
            ]);
        });

        // Notify authorized superiors (Super-Admin, Headmaster, Deputy Head, Bursar, School Admin) excluding requester
        try {
            $requisition->refresh()->loadMissing(['requester', 'department']);
            $approvers = User::where('id', '!=', $requisition->requested_by)
                ->where(function ($q) use ($requisition) {
                    $q->where('school_id', $requisition->school_id)
                        ->orWhereHas('roles', fn ($rq) => $rq->where('name', 'super-admin'));
                })
                ->get()
                ->filter(fn (User $u) => ($u->is_active ?? true) && $u->can('procurement.approve'));

            if ($approvers->isNotEmpty()) {
                Notification::send($approvers, new ProcurementRequisitionSubmittedNotification($requisition));
            }
            Cache::increment('procurement_pending_ver:' . $requisition->school_id);
        } catch (\Throwable $e) {
            // Never block requisition submission if notification dispatch fails
        }

        return back()->with('success', 'Requisition submitted for approval. Authorized superiors have been notified.');
    }

    public function reviewRequisition(Request $request, ProcurementRequisition $requisition)
    {
        abort_unless($request->user()->can('procurement.approve'), 403);
        $this->assertSchoolRecord($requisition);
        abort_unless(in_array($requisition->status, ['submitted', 'on_hold'], true), 409);
        abort_if((int) $requisition->requested_by === (int) auth()->id(), 403, 'Requesters cannot approve their own requisitions.');

        $validated = $request->validate([
            'decision' => ['required', Rule::in(['approved', 'declined', 'on_hold', 'returned'])],
            'comments' => ['nullable', 'string', 'max:2000'],
        ]);

        // Require comments when declining, placing on hold, or sending back for review so creator gets clear guidance
        if (in_array($validated['decision'], ['declined', 'on_hold', 'returned'], true) && blank($validated['comments'] ?? '')) {
            return back()->withErrors(['comments' => 'Please enter a brief note/reason so the requester knows what action to take.'])->withInput();
        }

        DB::transaction(function () use ($requisition, $validated) {
            $lockedRequisition = ProcurementRequisition::whereKey($requisition->id)->lockForUpdate()->firstOrFail();
            abort_unless(in_array($lockedRequisition->status, ['submitted', 'on_hold'], true), 409);
            abort_if((int) $lockedRequisition->requested_by === (int) auth()->id(), 403);
            $lockedRequisition->update(['status' => $validated['decision']]);
            ProcurementRequisitionReview::create([
                'procurement_requisition_id' => $lockedRequisition->id,
                'reviewed_by' => auth()->id(),
                'decision' => $validated['decision'],
                'comments' => $validated['comments'] ?? null,
                'reviewed_at' => now(),
            ]);

            AuditLog::create([
                'school_id' => $lockedRequisition->school_id,
                'user_id' => auth()->id(),
                'action' => 'procurement_requisition_' . $validated['decision'],
                'module' => 'procurement',
                'model_type' => ProcurementRequisition::class,
                'model_id' => $lockedRequisition->id,
                'description' => str_replace('_', ' ', ucfirst($validated['decision'])) . " procurement requisition {$lockedRequisition->requisition_number}." . (! empty($validated['comments']) ? " Note: {$validated['comments']}" : ''),
                'ip_address' => request()->ip(),
                'user_agent' => request()->userAgent(),
            ]);
        });

        try {
            $requisition->refresh()->loadMissing('requester');
            $reviewerName = (string) (auth()->user()?->name ?? 'Approver');

            // 1. Always notify the creator with live status feedback
            if ($requisition->requester) {
                $requisition->requester->notify(new ProcurementRequisitionReviewedNotification(
                    $requisition,
                    $validated['decision'],
                    $reviewerName,
                    $validated['comments'] ?? null,
                    false,
                ));
            }

            // 2. When Approved, route & notify the Procurement Chair (Deputy Headmaster)
            if ($validated['decision'] === 'approved') {
                $chairs = User::where('school_id', $requisition->school_id)
                    ->whereHas('roles', fn ($q) => $q->where('name', 'deputy-headmaster'))
                    ->get()
                    ->filter(fn (User $u) => ($u->is_active ?? true) && (int) $u->id !== (int) auth()->id());

                if ($chairs->isNotEmpty()) {
                    Notification::send($chairs, new ProcurementRequisitionReviewedNotification(
                        $requisition,
                        'approved',
                        $reviewerName,
                        $validated['comments'] ?? null,
                        true,
                    ));
                }
            }

            Cache::increment('procurement_pending_ver:' . $requisition->school_id);
        } catch (\Throwable $e) {
            // Never block approval response if notification dispatch fails
        }

        $msg = match ($validated['decision']) {
            'approved' => 'Requisition approved and forwarded to the Procurement Chair (Deputy Headmaster).',
            'on_hold' => 'Requisition placed On Hold. The requester has been notified.',
            'returned' => 'Requisition sent back for review. The requester has been notified to revise and resubmit.',
            default => 'Requisition declined. The requester has been notified.',
        };

        return back()->with('success', $msg);
    }

    public function createPurchaseOrder(ProcurementRequisition $requisition)
    {
        $this->authorizePurchaseOrderCreation($requisition);
        abort_unless($requisition->status === 'approved', 409);
        abort_if($requisition->purchaseOrder()->exists(), 409);
        $requisition->load('items.item');

        $school = $this->school();
        $vendors = Vendor::where('school_id', $school->id)->where('is_active', true)->orderBy('name')->get();

        return view('admin.procurement.purchase-order-form', compact('requisition', 'vendors'));
    }

    public function storePurchaseOrder(Request $request, ProcurementRequisition $requisition)
    {
        $this->authorizePurchaseOrderCreation($requisition);
        abort_unless($requisition->status === 'approved', 409);
        abort_if($requisition->purchaseOrder()->exists(), 409);
        $school = $this->school();
        $requisition->load('items');
        $expectedIds = $requisition->items->modelKeys();

        $validated = $request->validate([
            'vendor_id' => ['required', Rule::exists('vendors', 'id')->where('school_id', $school->id)->where('is_active', true)],
            'order_date' => ['required', 'date'],
            'expected_delivery_date' => ['nullable', 'date', 'after_or_equal:order_date'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'unit_costs' => ['required', 'array'],
            'unit_costs.*' => ['required', 'numeric', 'min:0'],
        ]);

        $costs = $validated['unit_costs'];
        $submittedIds = array_map('intval', array_keys($costs));
        sort($expectedIds);
        sort($submittedIds);
        if ($expectedIds !== $submittedIds) {
            return back()->withErrors(['unit_costs' => 'Enter a unit cost for every requested item and no others.'])->withInput();
        }

        DB::transaction(function () use ($requisition, $school, $validated, $costs) {
            $lockedRequisition = ProcurementRequisition::whereKey($requisition->id)->lockForUpdate()->firstOrFail();
            abort_unless($lockedRequisition->status === 'approved', 409);
            abort_if($lockedRequisition->purchaseOrder()->exists(), 409);

            $purchaseOrder = PurchaseOrder::create([
                'school_id' => $school->id,
                'procurement_requisition_id' => $lockedRequisition->id,
                'vendor_id' => $validated['vendor_id'],
                'purchase_order_number' => 'PO-'.Str::upper((string) Str::ulid()),
                'status' => 'draft',
                'order_date' => $validated['order_date'],
                'expected_delivery_date' => $validated['expected_delivery_date'] ?? null,
                'notes' => $validated['notes'] ?? null,
                'created_by' => auth()->id(),
            ]);

            foreach ($lockedRequisition->items as $line) {
                $unitCost = (float) $costs[$line->id];
                $purchaseOrder->items()->create([
                    'procurement_requisition_item_id' => $line->id,
                    'inventory_item_id' => $line->inventory_item_id,
                    'quantity_ordered' => $line->quantity,
                    'unit_cost' => $unitCost,
                    'line_total' => round((float) $line->quantity * $unitCost, 2),
                ]);
            }

            $lockedRequisition->update(['status' => 'purchase_order_draft']);
        });

        return redirect()->route('admin.procurement.index')->with('success', 'Purchase order draft created.');
    }

    public function issuePurchaseOrder(PurchaseOrder $purchaseOrder)
    {
        abort_unless(auth()->user()->can('procurement.purchase-orders.issue'), 403);
        $this->assertSchoolRecord($purchaseOrder);
        abort_unless($purchaseOrder->status === 'draft', 409);

        DB::transaction(function () use ($purchaseOrder) {
            $order = PurchaseOrder::whereKey($purchaseOrder->id)->lockForUpdate()->firstOrFail();
            abort_unless($order->status === 'draft', 409);

            $order->update([
                'status' => 'issued',
                'issued_by' => auth()->id(),
                'issued_at' => now(),
            ]);
            $order->requisition()->update(['status' => 'ordered']);
        });

        return back()->with('success', 'Purchase order marked as issued to supplier.');
    }

    public function showPurchaseOrder(PurchaseOrder $purchaseOrder)
    {
        $this->authorizePurchaseOrderView($purchaseOrder);
        $purchaseOrder->load(['vendor', 'creator', 'issuer', 'requisition.requester', 'items.item']);

        return view('admin.procurement.purchase-order-show', compact('purchaseOrder'));
    }

    public function printPurchaseOrder(PurchaseOrder $purchaseOrder)
    {
        $this->authorizePurchaseOrderView($purchaseOrder);
        $purchaseOrder->load([
            'vendor',
            'creator',
            'issuer',
            'requisition.requester',
            'requisition.department',
            'requisition.deliveryWarehouse',
            'items.item',
        ]);
        $school = $this->school();
        $branding = app(\App\Services\Branding\SchoolDocumentBrandingService::class)->getBrandingPayload($school);

        return view('admin.procurement.purchase-order-print', compact('purchaseOrder', 'school', 'branding'));
    }

    public function createGoodsReceivedVoucher(PurchaseOrder $purchaseOrder)
    {
        abort_unless(auth()->user()->can('procurement.grv.create'), 403);
        $this->assertSchoolRecord($purchaseOrder);
        abort_unless(in_array($purchaseOrder->status, ['issued', 'partially_received'], true), 409);

        $purchaseOrder->load(['items.item', 'items.goodsReceivedItems', 'requisition.deliveryWarehouse']);
        $school = $this->school();
        $warehouses = InventoryWarehouse::where('school_id', $school->id)
            ->where('is_active', true)
            ->orderBy('name')
            ->get();
        $defaultWarehouseId = $purchaseOrder->requisition->delivery_warehouse_id
            ?? $warehouses->first()?->id;

        return view('admin.procurement.goods-received-voucher-form', compact(
            'purchaseOrder',
            'warehouses',
            'defaultWarehouseId'
        ));
    }

    public function storeGoodsReceivedVoucher(Request $request, PurchaseOrder $purchaseOrder)
    {
        abort_unless($request->user()->can('procurement.grv.create'), 403);
        $this->assertSchoolRecord($purchaseOrder);
        $school = $this->school();

        $validated = $request->validate([
            'inventory_warehouse_id' => [
                'required',
                Rule::exists('inventory_warehouses', 'id')
                    ->where('school_id', $school->id)
                    ->where('is_active', true),
            ],
            'delivery_note_number' => ['nullable', 'string', 'max:100'],
            'delivery_note_date' => ['nullable', 'date'],
            'carrier_name' => ['nullable', 'string', 'max:150'],
            'received_date' => ['required', 'date'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'received_quantities' => ['required', 'array', 'min:1'],
            'received_quantities.*' => ['required', 'numeric', 'min:0'],
        ]);
        $warehouse = InventoryWarehouse::where('school_id', $school->id)
            ->findOrFail($validated['inventory_warehouse_id']);
        $voucher = app(InventoryReceivingService::class)->receive(
            $purchaseOrder,
            $warehouse,
            $school,
            $request->user(),
            $validated['received_quantities'],
            $validated['received_date'],
            $validated['notes'] ?? null,
            $validated['delivery_note_number'] ?? null,
            $validated['delivery_note_date'] ?? null,
            $validated['carrier_name'] ?? null
        );

        return redirect()->route('admin.procurement.goods-received-vouchers.show', $voucher)
            ->with('success', 'Goods received voucher posted to inventory.');
    }

    public function showGoodsReceivedVoucher(GoodsReceivedVoucher $voucher)
    {
        abort_unless(
            auth()->user()->can('procurement.grv.view')
                || auth()->user()->can('procurement.grv.create')
                || auth()->user()->can('procurement.view')
                || auth()->user()->can('procurement.supplier-invoices.create')
                || auth()->user()->can('procurement.supplier-invoices.view'),
            403
        );
        $this->assertSchoolRecord($voucher);
        $voucher->load([
            'warehouse',
            'receiver',
            'purchaseOrder.vendor',
            'items.item',
            'items.supplierInvoiceItems.supplierInvoice',
        ]);
        $hasPendingInvoice = $voucher->supplierInvoices()->where('status', 'pending_review')->exists();
        $unbilledQuantity = $voucher->items->sum(function ($line) {
            $invoiced = $line->supplierInvoiceItems
                ->filter(fn ($invoiceLine) => $invoiceLine->supplierInvoice?->status === 'posted')
                ->sum('quantity_invoiced');

            return max(0, (float) $line->quantity_received - (float) $invoiced);
        });

        return view('admin.procurement.goods-received-voucher-show', compact(
            'voucher',
            'hasPendingInvoice',
            'unbilledQuantity'
        ));
    }

    public function printGoodsReceivedVoucher(GoodsReceivedVoucher $voucher)
    {
        abort_unless(
            auth()->user()->can('procurement.grv.view')
                || auth()->user()->can('procurement.grv.create')
                || auth()->user()->can('procurement.view'),
            403
        );
        $this->assertSchoolRecord($voucher);
        $voucher->load([
            'warehouse',
            'receiver',
            'purchaseOrder.vendor',
            'purchaseOrder.requisition',
            'items.item',
            'items.purchaseOrderItem',
        ]);
        $school = $this->school();
        $branding = app(\App\Services\Branding\SchoolDocumentBrandingService::class)->getBrandingPayload($school);

        return view('admin.procurement.goods-received-voucher-print', compact('voucher', 'school', 'branding'));
    }

    private function validateRequisition(Request $request, School $school): array
    {
        return $request->validate([
            'department_id' => ['nullable', Rule::exists('departments', 'id')->where('school_id', $school->id)],
            'delivery_warehouse_id' => ['nullable', Rule::exists('inventory_warehouses', 'id')->where('school_id', $school->id)],
            'needed_by' => ['nullable', 'date', 'after_or_equal:today'],
            'purpose' => ['required', 'string', 'max:2000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.inventory_item_id' => [
                'required',
                'distinct',
                Rule::exists('inventory_items', 'id')->where('school_id', $school->id),
            ],
            'items.*.quantity' => ['required', 'numeric', 'gt:0'],
            'items.*.notes' => ['nullable', 'string', 'max:1000'],
        ]);
    }

    private function authorizeRequisition(ProcurementRequisition $requisition): void
    {
        $this->assertSchoolRecord($requisition);
        $user = auth()->user();
        abort_unless(
            (int) $requisition->requested_by === (int) $user->id
                || $user->can('procurement.view')
                || $user->can('procurement.approve'),
            403
        );
    }

    private function authorizePurchaseOrderCreation(ProcurementRequisition $requisition): void
    {
        abort_unless(auth()->user()->can('procurement.purchase-orders.create'), 403);
        $this->assertSchoolRecord($requisition);
    }

    private function authorizePurchaseOrderView(PurchaseOrder $purchaseOrder): void
    {
        $this->assertSchoolRecord($purchaseOrder);
        $user = auth()->user();
        abort_unless(
            $user->can('procurement.view')
                || $user->can('procurement.approve')
                || $user->can('procurement.supplier-invoices.view')
                || $user->can('procurement.grv.view')
                || (int) $purchaseOrder->requisition()->value('requested_by') === (int) $user->id,
            403
        );
    }

    private function assertSchoolRecord($record): void
    {
        abort_unless((int) $record->school_id === (int) $this->school()->id, 404);
    }

    private function school(): School
    {
        $user = auth()->user();
        $school = $user?->school ?? ($user?->hasRole('super-admin') ? School::first() : null);
        abort_unless($school, 403);

        return $school;
    }
}
