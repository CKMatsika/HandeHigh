<?php

namespace App\Services;

use App\Models\ProcurementRequisition;
use Illuminate\Http\UploadedFile;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Throwable;

class ProcurementQuoteAIService
{
    public function __construct(
        private GeminiAIService $gemini,
    ) {}

    /**
     * Read an uploaded supplier quotation file (Image, PDF, Excel, or CSV),
     * cross-check every line against the approved requisition's exact requested items,
     * verify arithmetic, flag discrepancies/extra items, and return a normalized supplier quote array.
     *
     * @return array<string, mixed>
     */
    public function extractQuoteFromFile(UploadedFile $file, ProcurementRequisition $requisition): array
    {
        $requisition->loadMissing('items.item');

        $requestedItems = [];
        foreach ($requisition->items as $reqItem) {
            $requestedItems[] = [
                'requisition_item_id' => (int) $reqItem->id,
                'inventory_item_id' => (int) $reqItem->inventory_item_id,
                'name' => (string) ($reqItem->item?->name ?? 'Item #' . $reqItem->inventory_item_id),
                'code' => (string) ($reqItem->item?->code ?? ''),
                'item_type' => (string) ($reqItem->item?->item_type ?? 'consumable'),
                'unit_of_measure' => (string) ($reqItem->item?->unit_of_measure ?? 'Units'),
                'requested_qty' => (float) $reqItem->quantity,
                'notes' => (string) ($reqItem->notes ?? ''),
            ];
        }

        $ext = strtolower($file->getClientOriginalExtension());
        $origName = $file->getClientOriginalName();
        $mime = $file->getMimeType() ?: 'application/octet-stream';

        $systemPrompt = implode("\n", [
            'You are a strict procurement auditor & quotation extraction specialist for Hande High School ERP (Zimbabwe).',
            'You are given an APPROVED REQUISITION with its exact requested items and quantities, plus ONE supplier quotation file (photo, PDF, or spreadsheet).',
            'Your job is to extract the supplier quotation accurately AND cross-check every item against the approved requisition to safeguard the school.',
            'RULES:',
            '1. Match each quoted item to the corresponding "requisition_item_id" from the Approved Requisition list whenever it represents the same item or service.',
            '2. If a requested item is NOT quoted by this supplier, still include it in "lines" with quoted_qty = 0, unit_price = 0, line_total = 0, match_status = "missing_from_quote", and add a clear warning in "warnings".',
            '3. If the supplier quoted a DIFFERENT quantity than requested_qty, set match_status = "qty_mismatch" and add a warning explaining the difference.',
            '4. If the supplier quoted a different brand/spec/unit than requested, set match_status = "spec_difference" and explain in "remarks" and "warnings".',
            '5. If the supplier quote contains EXTRA items that were NOT on the approved requisition, list them in "extra_items" and add a safeguard warning.',
            '6. Never invent prices. Parse all numbers cleanly as floats (strip currency symbols like $, USD, ZiG, ZWG).',
            'Return ONLY valid JSON with these exact keys:',
            '- "supplier_name": string (company/vendor name on the quote; fallback to filename if missing)',
            '- "quote_number": string (quotation/proforma reference number, or "" if none)',
            '- "quote_date": string (YYYY-MM-DD or "")',
            '- "currency": string (e.g. "USD", "ZWG", or "USD" if unspecified)',
            '- "lead_time_days": integer (delivery lead time in days, default 7 if unspecified)',
            '- "payment_terms": string (e.g. "Cash on Delivery", "30 Days", "50% Deposit", or "Standard")',
            '- "stated_total": number (the grand total printed on the supplier quote, 0 if not printed)',
            '- "lines": array of objects, ONE per requested requisition item, each with: { "requisition_item_id": int, "quoted_name": string, "quoted_qty": number, "unit_price": number, "line_total": number, "match_status": "matched"|"qty_mismatch"|"spec_difference"|"missing_from_quote", "remarks": string }',
            '- "extra_items": array of strings describing any items on the quote NOT on the approved requisition',
            '- "warnings": array of clear, concise safeguard advisory strings for the procurement committee',
        ]);

        $reqJson = json_encode($requestedItems, JSON_UNESCAPED_UNICODE);
        $basePrompt = "Approved Requisition: {$requisition->requisition_number}\n"
            . "Purpose: {$requisition->purpose}\n"
            . "Approved Requested Items (JSON):\n{$reqJson}\n\n"
            . "Uploaded Supplier Quotation Filename: {$origName}\n"
            . 'Extract the supplier quotation details, map every requested item, and report all quantity/spec/missing/extra-item safeguards.';

        $extracted = null;

        if (in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'pdf'], true)) {
            $raw = file_get_contents($file->getRealPath());
            if ($raw === false || $raw === '') {
                return ['ok' => false, 'file' => $origName, 'error' => 'Could not read uploaded file bytes.'];
            }
            $inlineMime = $ext === 'pdf' ? 'application/pdf' : ($mime ?: 'image/jpeg');
            $extracted = $this->gemini->jsonWithImages($basePrompt, [[
                'mime_type' => $inlineMime,
                'data' => base64_encode($raw),
            ]], $systemPrompt);
        } elseif (in_array($ext, ['xlsx', 'xls', 'csv', 'txt'], true)) {
            $textTable = $this->spreadsheetToText($file, $ext);
            if ($textTable === '') {
                return ['ok' => false, 'file' => $origName, 'error' => 'Spreadsheet appears empty or unreadable.'];
            }
            $fullPrompt = $basePrompt . "\n\nExtracted Spreadsheet Content:\n" . mb_substr($textTable, 0, 18000);
            $extracted = $this->gemini->json($fullPrompt, $systemPrompt);
        } else {
            return ['ok' => false, 'file' => $origName, 'error' => "Unsupported file format (.{$ext}). Please upload JPG, PNG, PDF, XLSX, XLS, or CSV."];
        }

        if (! is_array($extracted) || empty($extracted['supplier_name'])) {
            return [
                'ok' => false,
                'file' => $origName,
                'error' => $this->gemini->lastError() ?: 'AI could not extract a structured quotation from this file.',
            ];
        }

        return $this->normalizeAndAuditQuote($extracted, $requestedItems, $origName);
    }

    /**
     * Normalize AI output, enforce deterministic arithmetic verification, and guarantee every requested item is represented.
     *
     * @param  array<string, mixed>  $extracted
     * @param  array<int, array<string, mixed>>  $requestedItems
     * @return array<string, mixed>
     */
    private function normalizeAndAuditQuote(array $extracted, array $requestedItems, string $origName): array
    {
        $byReqItemId = [];
        foreach ((array) ($extracted['lines'] ?? []) as $ln) {
            if (! is_array($ln)) {
                continue;
            }
            $rid = (int) ($ln['requisition_item_id'] ?? 0);
            if ($rid > 0) {
                $byReqItemId[$rid] = $ln;
            }
        }

        $warnings = array_values(array_unique(array_filter(array_map('strval', (array) ($extracted['warnings'] ?? [])))));
        $extraItems = array_values(array_unique(array_filter(array_map('strval', (array) ($extracted['extra_items'] ?? [])))));
        $lines = [];
        $computedTotal = 0.0;
        $missingCount = 0;

        foreach ($requestedItems as $req) {
            $rid = $req['requisition_item_id'];
            $reqQty = (float) $req['requested_qty'];
            $found = $byReqItemId[$rid] ?? null;

            if (! $found) {
                $missingCount++;
                $lines[$rid] = [
                    'requisition_item_id' => $rid,
                    'inventory_item_id' => $req['inventory_item_id'],
                    'quoted_name' => '',
                    'requested_qty' => $reqQty,
                    'quoted_qty' => 0.0,
                    'unit_price' => 0.0,
                    'line_total' => 0.0,
                    'match_status' => 'missing_from_quote',
                    'remarks' => 'Not quoted by supplier',
                ];
                $warnings[] = "Missing item: \"{$req['name']}\" (requested {$reqQty} {$req['unit_of_measure']}) was not found on this quote.";
                continue;
            }

            $qQty = max(0.0, (float) ($found['quoted_qty'] ?? 0));
            $unitPrice = max(0.0, (float) ($found['unit_price'] ?? 0));
            $lineTotal = round($qQty * $unitPrice, 2);
            $status = (string) ($found['match_status'] ?? 'matched');
            if (! in_array($status, ['matched', 'qty_mismatch', 'spec_difference', 'missing_from_quote'], true)) {
                $status = 'matched';
            }

            if ($qQty <= 0 && $unitPrice <= 0) {
                $status = 'missing_from_quote';
                $missingCount++;
            } elseif (abs($qQty - $reqQty) > 0.0001 && $status === 'matched') {
                $status = 'qty_mismatch';
                $warnings[] = "Quantity mismatch on \"{$req['name']}\": requested {$reqQty}, supplier quoted {$qQty}.";
            }

            $computedTotal += $lineTotal;
            $lines[$rid] = [
                'requisition_item_id' => $rid,
                'inventory_item_id' => $req['inventory_item_id'],
                'quoted_name' => trim((string) ($found['quoted_name'] ?? $req['name'])),
                'requested_qty' => $reqQty,
                'quoted_qty' => $qQty,
                'unit_price' => $unitPrice,
                'line_total' => $lineTotal,
                'match_status' => $status,
                'remarks' => trim((string) ($found['remarks'] ?? '')),
            ];
        }

        $computedTotal = round($computedTotal, 2);
        $statedTotal = round((float) ($extracted['stated_total'] ?? 0), 2);
        if ($statedTotal > 0 && abs($statedTotal - $computedTotal) > 1.00) {
            $warnings[] = 'Arithmetic check: Line items sum to ' . number_format($computedTotal, 2)
                . ', whereas the supplier document states ' . number_format($statedTotal, 2)
                . ' (possible VAT/tax, discount, or extra items — please verify).';
        }

        if (! empty($extraItems)) {
            $warnings[] = 'Extra unrequested item(s) on quote: ' . implode(', ', array_slice($extraItems, 0, 4));
        }

        return [
            'ok' => true,
            'id' => 'sq_' . substr(md5($origName . '|' . microtime(true)), 0, 10),
            'source_file' => $origName,
            'supplier_name' => trim((string) ($extracted['supplier_name'] ?? pathinfo($origName, PATHINFO_FILENAME))),
            'quote_number' => trim((string) ($extracted['quote_number'] ?? '')) ?: ('QT-' . strtoupper(substr(md5($origName), 0, 6))),
            'quote_date' => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($extracted['quote_date'] ?? '')) ? (string) $extracted['quote_date'] : now()->toDateString(),
            'currency' => strtoupper(trim((string) ($extracted['currency'] ?? 'USD'))) ?: 'USD',
            'lead_time_days' => max(0, (int) ($extracted['lead_time_days'] ?? 7)),
            'payment_terms' => trim((string) ($extracted['payment_terms'] ?? 'Standard')) ?: 'Standard',
            'stated_total' => $statedTotal,
            'total_value' => $computedTotal,
            'missing_count' => $missingCount,
            'lines' => $lines,
            'extra_items' => $extraItems,
            'warnings' => array_values(array_unique($warnings)),
        ];
    }

    private function spreadsheetToText(UploadedFile $file, string $ext): string
    {
        if (in_array($ext, ['csv', 'txt'], true)) {
            return (string) file_get_contents($file->getRealPath());
        }

        try {
            $spreadsheet = IOFactory::load($file->getRealPath());
            $sheet = $spreadsheet->getActiveSheet();
            $rows = $sheet->toArray(null, true, true, false);
            $lines = [];
            foreach ($rows as $row) {
                $clean = array_map(fn ($v) => trim((string) $v), (array) $row);
                if (count(array_filter($clean, fn ($v) => $v !== '')) === 0) {
                    continue;
                }
                $lines[] = implode(' | ', $clean);
            }

            return implode("\n", array_slice($lines, 0, 250));
        } catch (Throwable $e) {
            return '';
        }
    }
}
