<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\ProcurementQuotation;
use App\Models\ProcurementQuotationItem;
use App\Models\ProcurementRequisition;
use App\Models\ProcurementRfq;
use App\Models\School;
use App\Models\Vendor;
use App\Services\ProcurementQuoteAIService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ProcurementAiQuoteController extends Controller
{
    private function resolveSchool(): School
    {
        $user = Auth::user();
        $school = $user?->school ?? ($user?->hasRole('super-admin') ? School::first() : null);
        abort_unless($school, 403);

        return $school;
    }

    private function cacheKey(int $schoolId, int $requisitionId): string
    {
        return "procurement_provisional_quotes:{$schoolId}:{$requisitionId}";
    }

    private function assertApprovedRequisition(ProcurementRequisition $requisition, School $school): void
    {
        abort_unless((int) $requisition->school_id === (int) $school->id, 404);
        abort_unless($requisition->status === 'approved', 409, 'AI Supplier Quote Comparison is only available for Approved requisitions.');
    }

    public function index(ProcurementRequisition $requisition)
    {
        $school = $this->resolveSchool();
        $this->assertApprovedRequisition($requisition, $school);

        $requisition->load(['requester', 'department', 'items.item', 'meetingMinutes', 'purchaseOrder']);
        $linkedRfq = ProcurementRfq::where('school_id', $school->id)
            ->where('procurement_requisition_id', $requisition->id)
            ->latest()
            ->first();

        $quotes = Cache::get($this->cacheKey($school->id, $requisition->id), []);
        $quotes = $this->sortQuotesByTotal($quotes);

        return view('admin.procurement.ai-quote-comparison', [
            'school' => $school,
            'requisition' => $requisition,
            'quotes' => $quotes,
            'linkedRfq' => $linkedRfq,
        ]);
    }

    /**
     * Upload 1-10 supplier quotations (Pictures, PDFs, Excel, or CSV),
     * read and cross-check them against the approved requisition via Gemini AI,
     * and merge them into the requisition's editable Provisional Comparison Schedule.
     */
    public function upload(Request $request, ProcurementRequisition $requisition, ProcurementQuoteAIService $aiService)
    {
        $school = $this->resolveSchool();
        $this->assertApprovedRequisition($requisition, $school);

        $request->validate([
            'quote_files' => ['required', 'array', 'min:1', 'max:10'],
            'quote_files.*' => ['required', 'file', 'mimes:jpg,jpeg,png,webp,pdf,xlsx,xls,csv,txt', 'max:10240'],
        ]);

        $key = $this->cacheKey($school->id, $requisition->id);
        $existingQuotes = Cache::get($key, []);
        $addedCount = 0;
        $errors = [];

        foreach ($request->file('quote_files', []) as $file) {
            $result = $aiService->extractQuoteFromFile($file, $requisition);
            if (! ($result['ok'] ?? false)) {
                $errors[] = ($result['file'] ?? 'File') . ': ' . ($result['error'] ?? 'Could not extract quote.');
                continue;
            }
            $existingQuotes[] = $result;
            $addedCount++;
        }

        $existingQuotes = $this->sortQuotesByTotal($existingQuotes);
        Cache::put($key, $existingQuotes, now()->addDays(7));

        $msg = "AI processed {$addedCount} supplier quotation(s) and updated the Provisional Comparison Schedule (sorted Lowest → Highest Total Value).";
        $redirect = redirect()->route('admin.procurement.requisitions.ai-quotes', $requisition)->with('success', $msg);

        if (! empty($errors)) {
            $redirect->with('quote_upload_errors', $errors);
        }

        return $redirect;
    }

    /**
     * Save committee edits (prices, quantities, supplier details, remarks, or removed quotes)
     * to the Provisional Comparison Schedule and recalculate totals & ranking.
     */
    public function saveDraft(Request $request, ProcurementRequisition $requisition)
    {
        $school = $this->resolveSchool();
        $this->assertApprovedRequisition($requisition, $school);

        $requisition->load('items.item');
        $key = $this->cacheKey($school->id, $requisition->id);

        if ($request->input('action') === 'clear_all') {
            Cache::forget($key);

            return redirect()->route('admin.procurement.requisitions.ai-quotes', $requisition)
                ->with('success', 'Provisional comparison schedule cleared.');
        }

        if ($removeId = $request->input('remove_quote_id')) {
            $quotes = array_values(array_filter(Cache::get($key, []), fn ($q) => ($q['id'] ?? '') !== $removeId));
            Cache::put($key, $this->sortQuotesByTotal($quotes), now()->addDays(7));

            return redirect()->route('admin.procurement.requisitions.ai-quotes', $requisition)
                ->with('success', 'Supplier quote removed from provisional schedule.');
        }

        $submittedQuotes = (array) $request->input('quotes', []);
        $existingById = collect(Cache::get($key, []))->keyBy('id');
        $updatedQuotes = [];

        foreach ($submittedQuotes as $qid => $qInput) {
            if (! is_array($qInput)) {
                continue;
            }
            $orig = $existingById->get($qid, []);
            $lines = [];
            $totalValue = 0.0;
            $missingCount = 0;

            foreach ($requisition->items as $reqItem) {
                $rid = (int) $reqItem->id;
                $lnIn = (array) ($qInput['lines'][$rid] ?? []);
                $origLn = (array) ($orig['lines'][$rid] ?? []);
                $qty = max(0.0, (float) ($lnIn['quoted_qty'] ?? 0));
                $price = max(0.0, (float) ($lnIn['unit_price'] ?? 0));
                $lineTotal = round($qty * $price, 2);
                $totalValue += $lineTotal;

                $status = 'matched';
                if ($qty <= 0 && $price <= 0) {
                    $status = 'missing_from_quote';
                    $missingCount++;
                } elseif (abs($qty - (float) $reqItem->quantity) > 0.0001) {
                    $status = 'qty_mismatch';
                } elseif (($origLn['match_status'] ?? '') === 'spec_difference') {
                    $status = 'spec_difference';
                }

                $lines[$rid] = [
                    'requisition_item_id' => $rid,
                    'inventory_item_id' => (int) $reqItem->inventory_item_id,
                    'quoted_name' => (string) ($origLn['quoted_name'] ?? ($reqItem->item?->name ?? '')),
                    'requested_qty' => (float) $reqItem->quantity,
                    'quoted_qty' => $qty,
                    'unit_price' => $price,
                    'line_total' => $lineTotal,
                    'match_status' => $status,
                    'remarks' => trim((string) ($lnIn['remarks'] ?? '')),
                ];
            }

            $updatedQuotes[] = [
                'ok' => true,
                'id' => (string) $qid,
                'source_file' => (string) ($orig['source_file'] ?? ''),
                'supplier_name' => trim((string) ($qInput['supplier_name'] ?? ($orig['supplier_name'] ?? 'Supplier'))),
                'quote_number' => trim((string) ($qInput['quote_number'] ?? ($orig['quote_number'] ?? ''))),
                'quote_date' => trim((string) ($qInput['quote_date'] ?? ($orig['quote_date'] ?? now()->toDateString()))),
                'currency' => strtoupper(trim((string) ($qInput['currency'] ?? ($orig['currency'] ?? 'USD')))) ?: 'USD',
                'lead_time_days' => max(0, (int) ($qInput['lead_time_days'] ?? 7)),
                'payment_terms' => trim((string) ($qInput['payment_terms'] ?? 'Standard')) ?: 'Standard',
                'stated_total' => (float) ($orig['stated_total'] ?? 0),
                'total_value' => round($totalValue, 2),
                'missing_count' => $missingCount,
                'lines' => $lines,
                'extra_items' => (array) ($orig['extra_items'] ?? []),
                'warnings' => (array) ($orig['warnings'] ?? []),
            ];
        }

        $updatedQuotes = $this->sortQuotesByTotal($updatedQuotes);
        Cache::put($key, $updatedQuotes, now()->addDays(7));

        return redirect()->route('admin.procurement.requisitions.ai-quotes', $requisition)
            ->with('success', 'Provisional comparison schedule saved and re-ranked by Total Value.');
    }

    /**
     * Commit the reviewed Provisional Comparison Schedule directly into the official ERP
     * RFQ, Vendors, Quotations, and Bid Comparison Evaluation Report linked to this requisition.
     */
    public function syncToRfq(Request $request, ProcurementRequisition $requisition)
    {
        $school = $this->resolveSchool();
        $this->assertApprovedRequisition($requisition, $school);

        $requisition->load('items.item');
        $key = $this->cacheKey($school->id, $requisition->id);
        $quotes = $this->sortQuotesByTotal(Cache::get($key, []));

        if (empty($quotes)) {
            return back()->withErrors(['quotes' => 'Please upload at least one supplier quotation before syncing to an official RFQ comparison.']);
        }

        $rfq = DB::transaction(function () use ($school, $requisition, $quotes) {
            // Reuse existing linked RFQ if not yet awarded, otherwise create a fresh RFQ linked to this approved requisition
            $rfq = ProcurementRfq::where('school_id', $school->id)
                ->where('procurement_requisition_id', $requisition->id)
                ->whereNotIn('status', ['awarded', 'cancelled'])
                ->latest()
                ->first();

            if (! $rfq) {
                $rfq = ProcurementRfq::create([
                    'school_id' => $school->id,
                    'procurement_requisition_id' => $requisition->id,
                    'rfq_number' => 'RFQ-' . Str::upper(Str::random(8)),
                    'title' => 'RFQ for ' . $requisition->requisition_number . ' — ' . Str::limit($requisition->purpose, 90),
                    'submission_deadline' => $requisition->needed_by?->toDateString() ?? now()->addDays(7)->toDateString(),
                    'terms_and_conditions' => 'Generated from AI Provisional Comparison Schedule for ' . $requisition->requisition_number,
                    'status' => 'published',
                    'published_at' => now(),
                    'created_by' => Auth::id(),
                ]);

                foreach ($requisition->items as $reqItem) {
                    $rfq->items()->create([
                        'inventory_item_id' => $reqItem->inventory_item_id,
                        'quantity' => $reqItem->quantity,
                        'specifications' => $reqItem->notes,
                    ]);
                }
            } elseif ($rfq->status === 'draft') {
                $rfq->update(['status' => 'published', 'published_at' => now()]);
            }

            $rfq->load('items');
            $rfqItemsByInventoryId = $rfq->items->keyBy('inventory_item_id');
            $vendorIds = [];

            foreach ($quotes as $q) {
                $supplierName = trim((string) ($q['supplier_name'] ?? 'Supplier'));
                if ($supplierName === '') {
                    continue;
                }

                // Match existing vendor (case-insensitive) or create cleanly
                $vendor = Vendor::where('school_id', $school->id)
                    ->whereRaw('LOWER(name) = ?', [mb_strtolower($supplierName)])
                    ->first();

                if (! $vendor) {
                    $vendor = Vendor::create([
                        'school_id' => $school->id,
                        'name' => $supplierName,
                        'is_active' => true,
                    ]);
                }

                $vendorIds[] = $vendor->id;

                $quotation = ProcurementQuotation::updateOrCreate(
                    [
                        'school_id' => $school->id,
                        'procurement_rfq_id' => $rfq->id,
                        'vendor_id' => $vendor->id,
                    ],
                    [
                        'quotation_number' => trim((string) ($q['quote_number'] ?? '')) ?: ('QT-' . Str::upper(Str::random(6))),
                        'quotation_date' => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($q['quote_date'] ?? '')) ? $q['quote_date'] : now()->toDateString(),
                        'lead_time_days' => max(0, (int) ($q['lead_time_days'] ?? 7)),
                        'payment_terms' => trim((string) ($q['payment_terms'] ?? 'Standard')),
                        'total_amount' => round((float) ($q['total_value'] ?? 0), 2),
                        'status' => 'submitted',
                        'notes' => ! empty($q['warnings']) ? 'AI Safeguards: ' . implode(' | ', array_slice($q['warnings'], 0, 4)) : null,
                        'recorded_by' => Auth::id(),
                    ]
                );

                $quotation->items()->delete();
                $recalcTotal = 0.0;
                foreach ((array) ($q['lines'] ?? []) as $ln) {
                    $invId = (int) ($ln['inventory_item_id'] ?? 0);
                    $rfqItem = $rfqItemsByInventoryId->get($invId);
                    if (! $rfqItem) {
                        continue;
                    }
                    $qty = max(0.0, (float) ($ln['quoted_qty'] ?? 0));
                    $unitPrice = max(0.0, (float) ($ln['unit_price'] ?? 0));
                    $lineTotal = round($qty * $unitPrice, 2);
                    $recalcTotal += $lineTotal;

                    ProcurementQuotationItem::create([
                        'procurement_quotation_id' => $quotation->id,
                        'procurement_rfq_item_id' => $rfqItem->id,
                        'inventory_item_id' => $invId,
                        'quantity' => $qty,
                        'unit_price' => $unitPrice,
                        'total_price' => $lineTotal,
                        'remarks' => trim((string) ($ln['remarks'] ?? '')) ?: null,
                    ]);
                }

                $quotation->update(['total_amount' => round($recalcTotal, 2)]);
            }

            if (! empty($vendorIds)) {
                $rfq->vendors()->syncWithoutDetaching(array_values(array_unique($vendorIds)));
            }

            AuditLog::create([
                'school_id' => $school->id,
                'user_id' => Auth::id(),
                'action' => 'procurement_ai_quotes_synced_to_rfq',
                'module' => 'procurement',
                'model_type' => ProcurementRfq::class,
                'model_id' => $rfq->id,
                'description' => "Synced " . count($quotes) . " AI-extracted supplier quotation(s) for {$requisition->requisition_number} into official RFQ {$rfq->rfq_number}.",
                'ip_address' => request()->ip(),
                'user_agent' => request()->userAgent(),
            ]);

            return $rfq;
        });

        return redirect()->route('admin.procurement.rfq.comparison', $rfq)
            ->with('success', "Synced " . count($quotes) . " supplier quote(s) into official RFQ {$rfq->rfq_number}. You can now select the winning supplier and generate the Purchase Order!");
    }

    /**
     * Sort supplier quotes from Lowest Total Value -> Highest Total Value (placing incomplete quotes after complete ones if equal).
     *
     * @param  array<int, array<string, mixed>>  $quotes
     * @return array<int, array<string, mixed>>
     */
    private function sortQuotesByTotal(array $quotes): array
    {
        usort($quotes, function ($a, $b) {
            $aVal = (float) ($a['total_value'] ?? 0);
            $bVal = (float) ($b['total_value'] ?? 0);
            if ($aVal <= 0 && $bVal > 0) {
                return 1;
            }
            if ($bVal <= 0 && $aVal > 0) {
                return -1;
            }

            return $aVal <=> $bVal;
        });

        return array_values($quotes);
    }
}
