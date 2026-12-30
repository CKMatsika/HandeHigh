<?php

namespace App\Services\Finance;

use App\Models\BankTransaction;
use App\Models\Invoice;
use App\Models\Student;
use App\Services\GeminiAIService;
use App\Services\MistralAIService;
use Illuminate\Support\Collection;

class BankStudentPaymentAIMatcherService
{
    public function __construct(
        private MistralAIService $mistral,
        private GeminiAIService $gemini,
        private BankStudentPaymentAllocationService $allocationService
    ) {}

    public function isAvailable(): bool
    {
        return $this->mistral->isConfigured() || $this->gemini->isConfigured();
    }

    /**
     * Match a batch (recommended <= 20) of unmatched bank transactions against school students
     * using local fuzzy candidate shortlisting + Mistral AI structured JSON reasoning.
     *
     * @param  array<int, int>  $transactionIds
     * @return array{ok: bool, error: ?string, suggestions: array<int, array<string, mixed>>}
     */
    public function matchBatch(int $schoolId, int $accountId, array $transactionIds): array
    {
        $ids = array_values(array_unique(array_map('intval', $transactionIds)));
        if (empty($ids)) {
            return ['ok' => true, 'error' => null, 'suggestions' => []];
        }

        $transactions = $this->allocationService->pendingQuery($schoolId, $accountId)
            ->whereIn('id', $ids)
            ->select(['id', 'school_id', 'account_id', 'transaction_date', 'amount', 'description', 'reference_number'])
            ->get();

        if ($transactions->isEmpty()) {
            return ['ok' => true, 'error' => null, 'suggestions' => []];
        }

        $students = Student::query()
            ->where('school_id', $schoolId)
            ->select(['id', 'school_id', 'first_name', 'last_name', 'other_names', 'admission_number', 'registration_number'])
            ->orderBy('id')
            ->get();

        $studentsById = $students->keyBy('id');

        $openInvoicesByStudent = Invoice::query()
            ->select(['id', 'school_id', 'student_id', 'number', 'academic_year', 'term', 'total_amount', 'balance', 'status', 'issued_at'])
            ->where('school_id', $schoolId)
            ->where('academic_year', '2026')
            ->whereNotIn('status', ['cancelled', 'void', 'deleted'])
            ->where('balance', '>', 0)
            ->orderBy('issued_at')
            ->orderBy('id')
            ->get()
            ->groupBy('student_id');

        $batchPayload = [];
        $allowedCandidateIdsByTx = [];
        $txById = [];
        $sourceByTx = [];

        foreach ($transactions as $tx) {
            $txId = (int) $tx->id;
            $txById[$txId] = $tx;
            $source = $this->allocationService->parseSourceDescription((string) $tx->description);
            $sourceByTx[$txId] = $source;
            $bankName = trim((string) ($source['student_name'] ?? $tx->description));

            $candidates = $this->shortlistCandidates($bankName, $students, $openInvoicesByStudent, 6);
            $allowedCandidateIdsByTx[$txId] = array_column($candidates, 'student_id');

            if (! empty($candidates)) {
                $batchPayload[] = [
                    'transaction_id' => $txId,
                    'bank_student_name' => $bankName,
                    'bank_student_number' => $source['student_number'] ?? '',
                    'payment_date' => $tx->transaction_date->format('Y-m-d'),
                    'payment_amount' => round((float) $tx->amount, 2),
                    'candidates' => $candidates,
                ];
            }
        }

        $aiByTx = [];
        $fallbackNotice = null;
        if (! empty($batchPayload)) {
            $systemPrompt = <<<'PROMPT'
You are a precision Zimbabwean school finance reconciliation assistant.
Your job is to match each bank-register student payment line to the single correct student from its provided `candidates` list, or return `student_id: null` if there is no clear match.

Rules:
1. ONLY choose a `student_id` that exists inside that line's own `candidates` list. Never invent IDs.
2. Recognize common school-register variations: omitted or extra middle names, swapped first/last name order, minor 1-2 character typos, or common Shona/Ndebele spelling variations (e.g., Kudzai/Kudzayi, Takudzwa/Takudzwaishe, Tinotenda/Tinotendaishe).
3. Use open invoice balances as a supporting tie-breaker when names are very close, NOT as a reason to match two completely different people.
4. Be conservative: if two different students are equally plausible or the surname does not match closely, set `student_id` to null and `confidence` below 50.
5. Return ONLY valid JSON with this exact schema:
{
  "matches": [
    {
      "transaction_id": 123,
      "student_id": 456,
      "confidence": 92,
      "reason": "Short 1-sentence explanation"
    }
  ]
}
PROMPT;

            $userPrompt = "Match these imported bank payment lines:\n" . json_encode(['lines' => $batchPayload], JSON_UNESCAPED_UNICODE);

            $decoded = null;
            $providerUsed = null;
            $providerErrors = [];

            // 1. Primary: Gemini AI
            if ($this->gemini->isConfigured()) {
                $decoded = $this->gemini->json($userPrompt, $systemPrompt);
                if (is_array($decoded) && isset($decoded['matches']) && is_array($decoded['matches'])) {
                    $providerUsed = 'Gemini AI';
                } else {
                    $providerErrors[] = $this->gemini->lastError() ?: 'Gemini AI returned an invalid response.';
                    $decoded = null;
                }
            }

            // 2. Secondary: Mistral AI
            if ($decoded === null && $this->mistral->isConfigured()) {
                $decoded = $this->mistral->json($userPrompt, $systemPrompt);
                if (is_array($decoded) && isset($decoded['matches']) && is_array($decoded['matches'])) {
                    $providerUsed = 'Mistral AI';
                    if (! empty($providerErrors)) {
                        $fallbackNotice = implode(' | ', $providerErrors) . ' — Matched using Mistral AI fallback.';
                    }
                } else {
                    $providerErrors[] = $this->mistral->lastError() ?: 'Mistral AI returned an invalid response.';
                    $decoded = null;
                }
            }

            if ($decoded === null) {
                $errorSummary = ! empty($providerErrors)
                    ? implode(' | ', $providerErrors)
                    : 'No AI API key configured.';
                $fallbackNotice = $errorSummary . ' — Used local fuzzy matcher fallback so you can still review and post.';

                // Deterministic local fuzzy fallback using top candidate similarity scores
                foreach ($batchPayload as $line) {
                    $txId = (int) $line['transaction_id'];
                    $top = $line['candidates'][0] ?? null;
                    $second = $line['candidates'][1] ?? null;
                    $topScore = (float) ($top['similarity_score'] ?? 0);
                    $secondScore = (float) ($second['similarity_score'] ?? 0);
                    $gap = $topScore - $secondScore;

                    if ($top && $topScore >= 0.72) {
                        $conf = (int) round(min(92, $topScore * 100 - ($gap < 0.08 && $second ? 12 : 0)));
                        $aiByTx[$txId] = [
                            'student_id' => (int) $top['student_id'],
                            'confidence' => max(50, $conf),
                            'reason' => sprintf('Local fuzzy match (%.0f%% name similarity%s).', $topScore * 100, $gap < 0.08 && $second ? '; close runner-up—verify carefully' : ''),
                        ];
                    } else {
                        $aiByTx[$txId] = [
                            'student_id' => null,
                            'confidence' => 0,
                            'reason' => 'No strong fuzzy match found locally.',
                        ];
                    }
                }
            } else {
                foreach ($decoded['matches'] as $row) {
                    if (! is_array($row) || ! isset($row['transaction_id'])) {
                        continue;
                    }
                    $txId = (int) $row['transaction_id'];
                    $studentId = isset($row['student_id']) && is_numeric($row['student_id']) ? (int) $row['student_id'] : null;

                    // Enforce strict server-side candidate whitelist
                    if ($studentId !== null && ! in_array($studentId, $allowedCandidateIdsByTx[$txId] ?? [], true)) {
                        $studentId = null;
                    }

                    $reasonText = trim((string) ($row['reason'] ?? ''));
                    if ($providerUsed && $reasonText !== '' && ! str_contains($reasonText, $providerUsed)) {
                        $reasonText = "[{$providerUsed}] {$reasonText}";
                    }

                    $aiByTx[$txId] = [
                        'student_id' => $studentId,
                        'confidence' => max(0, min(100, (int) ($row['confidence'] ?? 0))),
                        'reason' => $reasonText,
                    ];
                }
            }
        }

        $suggestions = [];
        foreach ($transactions as $tx) {
            $txId = (int) $tx->id;
            $source = $sourceByTx[$txId] ?? null;
            $bankName = trim((string) ($source['student_name'] ?? $tx->description));
            $ai = $aiByTx[$txId] ?? ['student_id' => null, 'confidence' => 0, 'reason' => 'No close student candidate found in school register.'];

            $student = $ai['student_id'] ? $studentsById->get($ai['student_id']) : null;
            $allocText = '';
            $targetTerm = $this->allocationService->determineTermForDate($tx->transaction_date);
            $advanceAmount = 0.0;

            if ($student) {
                $plan = $this->allocationService->planInvoiceAllocations(
                    $schoolId,
                    (int) $student->id,
                    (float) $tx->amount,
                    $tx->transaction_date,
                    $openInvoicesByStudent->get($student->id, collect())
                );
                $targetTerm = $plan['target_term'];
                $advanceAmount = $plan['advance_amount'];
                $allocText = collect($plan['allocations'])->map(
                    fn ($a) => $a['number'] . ' (' . $a['term'] . ': $' . number_format($a['amount'], 2) . ')'
                )->implode(' + ');
                if ($plan['advance_amount'] > 0.005) {
                    $allocText = trim($allocText . ($allocText !== '' ? ' + ' : '') . 'Advance: $' . number_format($plan['advance_amount'], 2));
                }
            }

            $suggestions[] = [
                'transaction_id' => $txId,
                'date' => $tx->transaction_date->format('d M Y'),
                'amount' => round((float) $tx->amount, 2),
                'bank_name' => $bankName,
                'student_id' => $student ? (int) $student->id : null,
                'student_name' => $student ? trim($student->first_name . ' ' . $student->other_names . ' ' . $student->last_name) : null,
                'student_number' => $student ? ($student->admission_number ?: $student->registration_number ?: ('#' . $student->id)) : null,
                'confidence' => $student ? $ai['confidence'] : 0,
                'reason' => $ai['reason'] ?: ($student ? 'Matched by Mistral AI.' : 'No close match found.'),
                'target_term' => $targetTerm,
                'allocation_plan' => $student ? ($allocText ?: 'Advance Credit') : '—',
                'advance_amount' => $advanceAmount,
            ];
        }

        return [
            'ok' => true,
            'error' => null,
            'notice' => $fallbackNotice,
            'suggestions' => $suggestions,
        ];
    }

    /**
     * Rank all school students locally using fast token + Levenshtein + phonetic scoring
     * and return the top N candidates for Mistral AI to evaluate.
     *
     * @return array<int, array<string, mixed>>
     */
    private function shortlistCandidates(
        string $bankName,
        Collection $students,
        Collection $openInvoicesByStudent,
        int $limit = 6
    ): array {
        $bankLower = mb_strtolower(trim(preg_replace('/\s+/', ' ', $bankName) ?? ''));
        if ($bankLower === '') {
            return [];
        }

        $bankTokens = array_values(array_filter(preg_split('/[\s\-]+/', $bankLower) ?: [], fn ($t) => mb_strlen($t) >= 2));
        if (empty($bankTokens)) {
            return [];
        }

        $scored = [];
        foreach ($students as $student) {
            $fullName = trim(implode(' ', array_filter([$student->first_name, $student->other_names, $student->last_name])));
            $fullLower = mb_strtolower($fullName);
            $studentTokens = array_values(array_filter(preg_split('/[\s\-]+/', $fullLower) ?: [], fn ($t) => mb_strlen($t) >= 2));

            if (empty($studentTokens)) {
                continue;
            }

            $tokenScoreSum = 0.0;
            foreach ($bankTokens as $bt) {
                $best = 0.0;
                foreach ($studentTokens as $st) {
                    if ($bt === $st) {
                        $best = 1.0;
                        break;
                    }
                    if (str_starts_with($st, $bt) || str_starts_with($bt, $st)) {
                        $best = max($best, 0.85);
                        continue;
                    }
                    $maxLen = max(strlen($bt), strlen($st));
                    if ($maxLen > 0) {
                        $dist = levenshtein(substr($bt, 0, 255), substr($st, 0, 255));
                        $sim = 1.0 - ($dist / $maxLen);
                        if ($sim >= 0.6) {
                            $best = max($best, $sim);
                        }
                    }
                    if (soundex($bt) === soundex($st)) {
                        $best = max($best, 0.72);
                    }
                }
                $tokenScoreSum += $best;
            }

            $avgScore = $tokenScoreSum / count($bankTokens);
            if ($avgScore < 0.45) {
                continue;
            }

            $scored[] = [
                'score' => $avgScore,
                'student' => $student,
                'full_name' => $fullName,
            ];
        }

        usort($scored, fn ($a, $b) => $b['score'] <=> $a['score']);
        $top = array_slice($scored, 0, $limit);

        return array_map(function ($entry) use ($openInvoicesByStudent) {
            /** @var Student $s */
            $s = $entry['student'];
            $invs = $openInvoicesByStudent->get($s->id, collect())->map(fn (Invoice $inv) => [
                'number' => $inv->number,
                'term' => $inv->term,
                'balance' => round((float) $inv->balance, 2),
            ])->values()->all();

            return [
                'student_id' => (int) $s->id,
                'full_name' => $entry['full_name'],
                'student_number' => $s->admission_number ?: $s->registration_number ?: null,
                'similarity_score' => round((float) $entry['score'], 3),
                'open_2026_invoices' => $invs,
            ];
        }, $top);
    }
}
