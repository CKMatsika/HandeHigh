<?php

namespace App\Http\Controllers;

use App\Models\School;
use App\Models\User;
use App\Services\AIReportBuilderService;
use App\Services\GeminiAIService;
use App\Services\PageGuideAIService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

class PageGuideController extends Controller
{
    public function guide(
        Request $request,
        PageGuideAIService $guideService,
        AIReportBuilderService $reportBuilder,
    ): JsonResponse {
        $user = Auth::user();
        if (! $user) {
            abort(401);
        }

        $validated = $request->validate([
            'page_path' => ['required', 'string', 'max:255'],
            'page_title' => ['nullable', 'string', 'max:150'],
            'visible_actions' => ['nullable', 'array', 'max:25'],
            'visible_actions.*' => ['nullable', 'string', 'max:60'],
            'question' => ['nullable', 'string', 'max:400'],
        ]);

        $roles = method_exists($user, 'getRoleNames') ? $user->getRoleNames()->implode(', ') : 'User';
        $roleLabel = $roles !== '' ? ucwords(str_replace(['-', '_'], ' ', $roles)) : 'Staff Member';
        $permissions = method_exists($user, 'getAllPermissions')
            ? $user->getAllPermissions()->pluck('name')->values()->all()
            : [];
        $authorizedPages = $this->buildAuthorizedPages($user);
        $question = $validated['question'] ?? null;

        // If the user is requesting a live read-only report, build it strictly from real DB records
        $liveReport = null;
        if (filled($question)) {
            $school = $this->resolveSchool($user);
            $liveReport = $reportBuilder->detectAndBuild($user, $school, (string) $question);
        }

        $response = $guideService->guide(
            $validated['page_path'],
            (string) ($validated['page_title'] ?? ''),
            $roleLabel,
            (array) ($validated['visible_actions'] ?? []),
            $question,
            $permissions,
            $authorizedPages,
        );

        if (is_array($liveReport)) {
            if (! ($liveReport['authorized'] ?? false)) {
                $response['answer'] = (string) ($liveReport['message'] ?? 'You do not have permission to generate that report.');
            } else {
                $response['live_report'] = $liveReport;
                $response['answer'] = "I generated your live read-only \"{$liveReport['title']}\" ({$liveReport['subtitle']}) directly from the school database — {$liveReport['total_rows']} record(s) found. You can preview it below, open the branded printable/shareable report, or download the CSV file.";
            }
        }

        return response()->json($response);
    }

    /**
     * Render a clean, branded, print-ready & shareable read-only AI report.
     */
    public function showReport(string $token)
    {
        $user = Auth::user();
        if (! $user) {
            abort(401);
        }

        $report = Cache::get("ai_guide_report:{$token}");
        if (! is_array($report) || (int) ($report['user_id'] ?? 0) !== (int) $user->id) {
            abort(404, 'This report link has expired or belongs to another user. Please ask the AI Guide to generate a fresh report.');
        }

        $school = School::find($report['school_id'] ?? null);

        return view('assistant.report', [
            'report' => $report,
            'school' => $school,
            'csvUrl' => route('assistant.report.csv', ['token' => $token]),
        ]);
    }

    /**
     * Stream the cached read-only AI report as a UTF-8 CSV file for Excel / sharing.
     */
    public function downloadReportCsv(string $token)
    {
        $user = Auth::user();
        if (! $user) {
            abort(401);
        }

        $report = Cache::get("ai_guide_report:{$token}");
        if (! is_array($report) || (int) ($report['user_id'] ?? 0) !== (int) $user->id) {
            abort(404, 'This report link has expired or belongs to another user.');
        }

        $slug = preg_replace('/[^a-z0-9]+/i', '_', strtolower((string) ($report['title'] ?? 'report')));
        $filename = trim($slug, '_') . '_' . date('Ymd_Hi') . '.csv';

        return response()->streamDownload(function () use ($report) {
            $out = fopen('php://output', 'w');
            // UTF-8 BOM so Excel opens cleanly
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, (array) ($report['columns'] ?? []));
            foreach ((array) ($report['rows'] ?? []) as $row) {
                fputcsv($out, (array) $row);
            }
            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    /**
     * Read 1-3 uploaded photos of handwritten/printed school sheets using Gemini Vision,
     * extract a clean structured table, and cache it as a private downloadable CSV + printable preview.
     * Strictly read-only: NEVER writes to the database and NEVER persists uploaded photos to disk.
     */
    public function extractFromPhoto(Request $request, GeminiAIService $gemini): JsonResponse
    {
        $user = Auth::user();
        if (! $user) {
            abort(401);
        }

        // Restrict photo-to-CSV digitization to staff/admin roles (never parent-only accounts)
        $isParentOnly = method_exists($user, 'hasRole')
            && $user->hasRole('parent')
            && ! $user->hasAnyRole(['super-admin', 'admin', 'school-admin', 'headmaster', 'deputy-headmaster', 'registrar', 'bursar', 'accounts-clerk', 'teacher']);

        if ($isParentOnly) {
            return response()->json([
                'ok' => false,
                'answer' => 'Photo-to-CSV digitization is available for authorized school staff and administrators only.',
            ], 403);
        }

        $validated = $request->validate([
            'images' => ['required', 'array', 'min:1', 'max:3'],
            'images.*' => ['required', 'file', 'mimes:jpeg,jpg,png,webp', 'max:6144'],
            'instruction' => ['nullable', 'string', 'max:400'],
            'document_type' => ['nullable', 'in:auto,class_register,teacher_allocations,general_table'],
        ]);

        if (! $gemini->isConfigured()) {
            return response()->json([
                'ok' => false,
                'provider_label' => 'Hande High AI Guide',
                'answer' => 'Gemini Vision is not configured yet. Please ensure GEMINI_API_KEY is set in Laravel Cloud environment variables so I can read handwritten photos.',
            ], 422);
        }

        $inlineImages = [];
        foreach ($request->file('images', []) as $file) {
            $raw = file_get_contents($file->getRealPath());
            if ($raw === false || $raw === '') {
                continue;
            }
            $inlineImages[] = [
                'mime_type' => $file->getMimeType() ?: 'image/jpeg',
                'data' => base64_encode($raw),
            ];
        }

        if (empty($inlineImages)) {
            return response()->json([
                'ok' => false,
                'answer' => 'Could not read the uploaded photo(s). Please try again with a clear JPEG or PNG image.',
            ], 422);
        }

        $docType = (string) ($validated['document_type'] ?? 'auto');
        $instruction = trim((string) ($validated['instruction'] ?? ''));

        $schemaHint = match ($docType) {
            'class_register' => 'Use these exact column headers: ["first_name","other_names","last_name","gender","dob","grade","stream","guardian_name","relationship","guardian_phone","guardian_whatsapp","guardian_email"]. Format dob as YYYY-MM-DD, gender as male or female, and keep Zimbabwe phone numbers with leading 0 (e.g. 0771234567) or +263/+27.',
            'teacher_allocations' => 'Use these exact column headers: ["teacher_name","employee_code","grade","stream","class_name","subject","role_or_notes"].',
            default => 'If the sheet looks like a student class register with DOB/Gender/Guardians, use ["first_name","other_names","last_name","gender","dob","grade","stream","guardian_name","relationship","guardian_phone","guardian_whatsapp","guardian_email"]. If it looks like teacher class/subject allocations, use ["teacher_name","employee_code","grade","stream","class_name","subject","role_or_notes"]. Otherwise choose clean, concise snake_case column headers that faithfully capture every column on the sheet.',
        };

        $systemPrompt = implode("\n", [
            'You are a meticulous data-entry & handwriting OCR specialist for Hande High School ERP (Zimbabwe secondary school).',
            'Your job is to read the uploaded handwritten or printed school sheet(s) accurately and return ONLY valid JSON.',
            'RULES:',
            '1. Read EVERY visible data row across all uploaded image(s) carefully. Skip sample placeholder rows like "John Doe / Jane Doe".',
            '2. ' . $schemaHint,
            '3. Preserve Shona and Zimbabwean names carefully. If a handwritten name, date, or phone digit is genuinely unclear, make your best reading and list that row in "warnings" so the administrator knows to double-check it.',
            '4. Every row in "rows" MUST have the exact same number of string elements as "columns" (use empty string "" for blank cells).',
            '5. Never invent rows that are not visible in the image(s).',
            'Return ONLY valid JSON with these exact keys:',
            '- "title": string (short descriptive title, e.g. "Teacher Class & Subject Allocations (Draft CSV)" or "Form 3 East Class Register (Draft CSV)")',
            '- "detected_type": string (one of: "class_register", "teacher_allocations", "general_table")',
            '- "columns": array of column header strings',
            '- "rows": array of arrays of strings (matching columns order)',
            '- "warnings": array of 0 to 8 short notes flagging unclear handwriting or missing digits to verify',
            '- "guidance": string (2-3 warm sentences summarizing what was extracted and advising the user to verify any flagged items before importing into the ERP)',
        ]);

        $userPrompt = 'Please transcribe the attached ' . count($inlineImages) . ' photo(s) into a clean structured CSV dataset.'
            . ($instruction !== '' ? "\nUser note: {$instruction}" : '');

        $extracted = $gemini->jsonWithImages($userPrompt, $inlineImages, $systemPrompt);

        if (! is_array($extracted) || empty($extracted['columns']) || ! is_array($extracted['rows'] ?? null)) {
            return response()->json([
                'ok' => false,
                'provider_label' => 'Gemini Vision',
                'answer' => 'I had trouble reading a clear table from that photo (' . ($gemini->lastError() ?: 'no structured rows detected') . '). Try taking a brighter, flat, straight-on photo and uploading again.',
            ], 422);
        }

        $columns = array_values(array_map(fn ($c) => trim((string) $c), (array) $extracted['columns']));
        $colCount = count($columns);
        $cleanRows = [];
        foreach ((array) $extracted['rows'] as $r) {
            if (! is_array($r)) {
                continue;
            }
            $cells = array_values(array_map(fn ($v) => trim((string) $v), $r));
            if (count(array_filter($cells, fn ($v) => $v !== '')) === 0) {
                continue;
            }
            // Pad or trim to match exact column count
            while (count($cells) < $colCount) {
                $cells[] = '';
            }
            $cleanRows[] = array_slice($cells, 0, $colCount);
        }

        $school = $this->resolveSchool($user);
        $title = trim((string) ($extracted['title'] ?? 'Extracted Photo CSV'));
        $detectedType = (string) ($extracted['detected_type'] ?? 'general_table');
        $warnings = array_values(array_slice(array_filter(array_map('strval', (array) ($extracted['warnings'] ?? []))), 0, 8));
        $guidance = trim((string) ($extracted['guidance'] ?? ''));

        $token = Str::random(32);
        $reportPayload = [
            'token' => $token,
            'user_id' => (int) $user->id,
            'school_id' => (int) ($school?->id ?? 0),
            'school_name' => (string) ($school?->name ?? 'Hande High School'),
            'generated_by' => (string) $user->name,
            'generated_at' => now()->format('d M Y, H:i'),
            'report_type' => 'photo_csv_' . $detectedType,
            'title' => $title,
            'subtitle' => 'Read-Only AI Handwriting Extraction · Verify before importing (' . count($inlineImages) . ' photo(s))',
            'metrics' => [
                ['label' => 'Rows Extracted', 'value' => number_format(count($cleanRows))],
                ['label' => 'Columns', 'value' => number_format($colCount)],
                ['label' => 'Photos Read', 'value' => (string) count($inlineImages)],
                ['label' => 'Items to Verify', 'value' => number_format(count($warnings))],
            ],
            'columns' => $columns,
            'rows' => $cleanRows,
        ];

        Cache::put("ai_guide_report:{$token}", $reportPayload, now()->addHours(2));

        // Suggest the matching authorized ERP page based on what was scanned
        $authorizedPages = $this->buildAuthorizedPages($user);
        $authByKey = collect($authorizedPages)->keyBy('key');
        $suggestedLinks = [];
        if ($detectedType === 'class_register' && $authByKey->has('hardcopy_reconciliation')) {
            $suggestedLinks[] = $authByKey->get('hardcopy_reconciliation');
        } elseif ($detectedType === 'teacher_allocations' && $authByKey->has('teacher_allocations_import')) {
            $suggestedLinks[] = $authByKey->get('teacher_allocations_import');
        } elseif ($detectedType === 'teacher_allocations' && $authByKey->has('deputy_dashboard')) {
            $suggestedLinks[] = $authByKey->get('deputy_dashboard');
        }
        if ($authByKey->has('students') && $detectedType === 'class_register') {
            $suggestedLinks[] = $authByKey->get('students');
        }

        $answerText = ($guidance !== '' ? $guidance : "I read " . count($cleanRows) . " row(s) from your photo(s) and prepared a clean CSV file ready for review.")
            . (! empty($warnings) ? "\n\nPlease double-check:\n• " . implode("\n• ", $warnings) : '');

        return response()->json([
            'ok' => true,
            'provider' => 'gemini',
            'provider_label' => 'Gemini Vision (Read-Only OCR)',
            'page_title' => $title,
            'summary' => 'Photo digitization completed safely (read-only). Your photo was processed in memory and not stored on the server.',
            'steps' => [
                'Click Open / Print / Share ↗ or Download CSV below to inspect all ' . count($cleanRows) . ' extracted row(s).',
                'Double-check any uncertain handwritten spellings or phone digits in Excel/LibreOffice and save.',
                $detectedType === 'class_register'
                    ? 'Open Hardcopy Register Reconciliation and use "Upload Class Register CSV" to update your reconciled students safely.'
                    : ($detectedType === 'teacher_allocations'
                        ? 'Open Teacher Allocations CSV Importer below to bulk-assign classes, subjects, and Class Teacher roles safely with 1-by-1 verification.'
                        : 'Once verified, tell me if you want a guided step-by-step walkthrough to apply this CSV into the system safely.'),
            ],
            'tip' => 'Tip: Bright natural light and holding your phone flat above the page gives the cleanest handwriting accuracy.',
            'answer' => $answerText,
            'suggested_questions' => [
                'How do I safely upload this CSV into the system?',
                'Can you check what fields are required before importing?',
                'Show me a student listing report to cross-check',
            ],
            'suggested_links' => $suggestedLinks,
            'live_report' => [
                'authorized' => true,
                'token' => $token,
                'title' => $title,
                'subtitle' => $reportPayload['subtitle'],
                'total_rows' => count($cleanRows),
                'metrics' => $reportPayload['metrics'],
                'columns' => $columns,
                'preview_rows' => array_slice($cleanRows, 0, 5),
                'view_url' => route('assistant.report.show', ['token' => $token]),
                'csv_url' => route('assistant.report.csv', ['token' => $token]),
            ],
        ]);
    }

    private function resolveSchool(User $user): ?School
    {
        if ($user->school) {
            return $user->school;
        }
        if (method_exists($user, 'hasRole') && $user->hasRole('super-admin')) {
            return School::first();
        }

        return null;
    }

    /**
     * Build a server-verified catalog of pages that ONLY the logged-in user is permitted to access.
     *
     * @return array<int, array{key: string, label: string, url: string, description: string}>
     */
    private function buildAuthorizedPages(User $user): array
    {
        $isSuper = method_exists($user, 'hasRole') && $user->hasRole('super-admin');

        $catalog = [
            [
                'key' => 'students',
                'label' => 'Student Management',
                'route' => 'admin.students.index',
                'params' => [],
                'permissions' => ['students.view'],
                'roles' => ['admin', 'school-admin', 'headmaster', 'deputy-headmaster', 'registrar', 'accounts-clerk', 'bursar'],
                'description' => 'Search, filter by Form & Stream/Major, edit student profiles, add guardians, and check residency.',
            ],
            [
                'key' => 'hardcopy_reconciliation',
                'label' => 'Hardcopy Register Reconciliation',
                'route' => 'admin.student-reconciliation.hardcopy',
                'params' => [],
                'permissions' => ['student-reconciliation.view'],
                'roles' => ['admin', 'school-admin', 'headmaster', 'deputy-headmaster', 'registrar'],
                'description' => 'Tick students from paper class registers, use Shona phonetic search, upload DOB/Gender/Guardian CSVs, and manage Holding Area.',
            ],
            [
                'key' => 'holding_area',
                'label' => 'Unreconciled Holding Area',
                'route' => 'admin.student-reconciliation.hardcopy',
                'params' => ['view' => 'holding'],
                'permissions' => ['student-reconciliation.view'],
                'roles' => ['admin', 'school-admin', 'headmaster', 'deputy-headmaster', 'registrar'],
                'description' => 'Review, reallocate, deactivate, archive, or delete unreconciled students parked in Holding.',
            ],
            [
                'key' => 'guardians',
                'label' => 'Parents & Guardians Directory',
                'route' => 'admin.guardians.index',
                'params' => [],
                'permissions' => ['students.view'],
                'roles' => ['admin', 'school-admin', 'headmaster', 'deputy-headmaster', 'registrar', 'accounts-clerk', 'bursar'],
                'description' => 'Search parents directly by name or mobile number, update contact details, and reset Parent App access.',
            ],
            [
                'key' => 'invoices',
                'label' => 'Invoices & Payments',
                'route' => 'admin.invoices.index',
                'params' => [],
                'permissions' => ['invoices.view'],
                'roles' => ['admin', 'school-admin', 'bursar', 'accounts-clerk', 'headmaster'],
                'description' => 'Create, edit, auto-generate term invoices, record fee payments, print statements, and send reminders.',
            ],
            [
                'key' => 'finance_health',
                'label' => 'Finance Health Check',
                'route' => 'admin.finance.health-check',
                'params' => [],
                'permissions' => ['invoices.view', 'finance.view'],
                'roles' => ['admin', 'school-admin', 'bursar', 'accounts-clerk', 'headmaster'],
                'description' => 'Spot unallocated advance credits, balance mismatches, unmatched bank credits, and missing term invoices.',
            ],
            [
                'key' => 'bank_allocation',
                'label' => 'Bank Statement Student Allocation',
                'route' => 'admin.bank-reconciliations.student-payment-allocation',
                'params' => [],
                'permissions' => ['finance.view', 'invoices.view'],
                'roles' => ['admin', 'school-admin', 'bursar', 'accounts-clerk'],
                'description' => 'Match bank statement deposits to students and allocate payments to invoices.',
            ],
            [
                'key' => 'year_end',
                'label' => 'Year-End Promotions & Rollover',
                'route' => 'admin.year-end.index',
                'params' => [],
                'permissions' => ['students.edit'],
                'roles' => ['admin', 'school-admin', 'headmaster', 'deputy-headmaster'],
                'description' => 'Promote students to the next academic year, manage Form 4/Upper 6 clearance, and generate Term 1 invoices.',
            ],
            [
                'key' => 'app_access',
                'label' => 'Parent & Teacher App QR Codes',
                'route' => 'admin.app-access.index',
                'params' => [],
                'permissions' => ['students.view'],
                'roles' => ['admin', 'school-admin', 'headmaster', 'deputy-headmaster'],
                'description' => 'Download and print Parent & Teacher Mobile App install links and QR codes.',
            ],
            [
                'key' => 'headmaster_dashboard',
                'label' => 'Headmaster Dashboard',
                'route' => 'admin.dashboard.headmaster',
                'params' => [],
                'permissions' => ['dashboard.headmaster'],
                'roles' => ['headmaster', 'admin'],
                'description' => 'Executive school overview, enrollment by class/stream/gender, staff counts, and bank balances.',
            ],
            [
                'key' => 'teacher_allocations_import',
                'label' => 'Teacher Allocations CSV Importer',
                'route' => 'admin.teachers.allocations-import',
                'params' => [],
                'permissions' => ['teachers.edit'],
                'roles' => ['admin', 'school-admin', 'headmaster', 'deputy-headmaster'],
                'description' => 'Upload a CSV (or AI-extracted photo CSV) to bulk-assign teachers to classes, subjects, and Class Teacher roles with 1-by-1 verification.',
            ],
            [
                'key' => 'deputy_dashboard',
                'label' => 'Deputy Headmaster Dashboard',
                'route' => 'admin.dashboard.deputy-headmaster',
                'params' => [],
                'permissions' => ['dashboard.deputy-headmaster'],
                'roles' => ['deputy-headmaster', 'headmaster', 'admin'],
                'description' => 'Academic overview, enrollment distribution, streams aggregate, and teacher directory.',
            ],
            [
                'key' => 'accounts_clerk_dashboard',
                'label' => 'Accounts Clerk Dashboard',
                'route' => 'admin.dashboard.accounts-clerk',
                'params' => [],
                'permissions' => ['dashboard.accounts-clerk'],
                'roles' => ['accounts-clerk', 'bursar', 'admin'],
                'description' => 'Daily fee collections, receipts, outstanding balances, and billing shortcuts.',
            ],
            [
                'key' => 'parent_portal',
                'label' => 'Parent Portal Dashboard',
                'route' => 'parent.dashboard',
                'params' => [],
                'permissions' => [],
                'roles' => ['parent'],
                'description' => 'View your children, fee balances, downloadable fee statements, and published results.',
            ],
            [
                'key' => 'teacher_portal',
                'label' => 'Teacher Portal Dashboard',
                'route' => 'teacher.dashboard',
                'params' => [],
                'permissions' => [],
                'roles' => ['teacher'],
                'description' => 'View assigned classes, weekly timetable, schemes of work, and enter end-of-term marks.',
            ],
        ];

        $allowed = [];
        foreach ($catalog as $item) {
            if (! Route::has($item['route'])) {
                continue;
            }

            $permitted = false;
            if ($isSuper && ! in_array($item['key'], ['parent_portal', 'teacher_portal'], true)) {
                $permitted = true;
            } else {
                foreach ($item['permissions'] as $perm) {
                    if (method_exists($user, 'can') && $user->can($perm)) {
                        $permitted = true;
                        break;
                    }
                }
                if (! $permitted && ! empty($item['roles']) && method_exists($user, 'hasAnyRole') && $user->hasAnyRole($item['roles'])) {
                    $permitted = true;
                }
            }

            if ($permitted) {
                $allowed[] = [
                    'key' => $item['key'],
                    'label' => $item['label'],
                    'url' => route($item['route'], $item['params']),
                    'description' => $item['description'],
                ];
            }
        }

        return $allowed;
    }
}
