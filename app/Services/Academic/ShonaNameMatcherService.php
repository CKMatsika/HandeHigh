<?php

namespace App\Services\Academic;

use Illuminate\Support\Collection;

/**
 * Shona & Zimbabwean English phonetic/fuzzy student name matcher.
 * Handles sound-alike spellings such as Farai/Farayi, Kudzai/Kudzayi,
 * Rumbidzai/Rumbidzayi, dh/d, bh/b, vh/v, l/r, y/i, c/k, z/s, and double letters.
 */
class ShonaNameMatcherService
{
    public function phoneticKey(string $text): string
    {
        $s = mb_strtolower(trim($text), 'UTF-8');
        $s = preg_replace('/[^a-z\s]/', ' ', $s);
        $s = preg_replace('/\s+/', ' ', trim((string) $s));
        if ($s === '') {
            return '';
        }

        // Common Shona / Zimbabwean English sound-alike normalizations
        $replacements = [
            'ayi' => 'ai',
            'eyi' => 'ei',
            'oyi' => 'oi',
            'uyi' => 'ui',
            'yi' => 'i',
            'dh' => 'd',
            'bh' => 'b',
            'vh' => 'v',
            'sv' => 's',
            'zv' => 'z',
            'mh' => 'm',
            'nh' => 'n',
            'ph' => 'f',
            'th' => 't',
            'kh' => 'k',
            'sh' => 's',
            'ch' => 'c',
            'y' => 'i',
            'l' => 'r',
            'c' => 'k',
            'z' => 's',
            'w' => 'u',
        ];

        $s = strtr($s, $replacements);
        // Collapse repeated letters ("tinashee" -> "tinase", "vallerie" -> "vareri")
        $s = preg_replace('/([a-z])\1+/', '$1', $s);

        return trim((string) $s);
    }

    public function tokenize(string $text): array
    {
        $cleaned = preg_replace('/[^a-z0-9\s]/', ' ', mb_strtolower(trim($text), 'UTF-8'));
        $tokens = preg_split('/\s+/', trim((string) $cleaned), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return array_values(array_unique($tokens));
    }

    /**
     * Score how well a query matches a student record (0 to 100).
     */
    public function scoreStudent(string $query, object $student): int
    {
        $q = trim($query);
        if ($q === '') {
            return 0;
        }

        $qLower = mb_strtolower($q, 'UTF-8');
        $first = trim((string) ($student->first_name ?? ''));
        $other = trim((string) ($student->other_names ?? ''));
        $last = trim((string) ($student->last_name ?? ''));
        $adm = trim((string) ($student->admission_number ?? ''));
        $reg = trim((string) ($student->registration_number ?? ''));

        $fullName = trim(preg_replace('/\s+/', ' ', "{$first} {$other} {$last}"));
        $fullLower = mb_strtolower($fullName, 'UTF-8');
        $revLower = mb_strtolower(trim("{$last} {$first}"), 'UTF-8');

        // 1. Exact ID / admission / registration match
        if (($adm !== '' && mb_strtolower($adm) === $qLower) || ($reg !== '' && mb_strtolower($reg) === $qLower) || (ctype_digit($q) && (int) $q === (int) $student->id)) {
            return 100;
        }

        // 2. Exact full name match (either order)
        if ($fullLower === $qLower || $revLower === $qLower) {
            return 100;
        }

        // 3. Direct substring match
        if (str_contains($fullLower, $qLower) || str_contains($revLower, $qLower)) {
            return 94;
        }

        // 4. Token-by-token Shona phonetic + fuzzy match (order-independent!)
        $qTokens = $this->tokenize($q);
        $sTokens = $this->tokenize($fullName);
        if (empty($qTokens) || empty($sTokens)) {
            return 0;
        }

        $sPhoneticTokens = array_map(fn ($t) => $this->phoneticKey($t), $sTokens);
        $sMetaphones = array_map(fn ($t) => metaphone($t), $sTokens);

        $tokenScores = [];
        foreach ($qTokens as $qt) {
            $qPhon = $this->phoneticKey($qt);
            $qMeta = metaphone($qt);
            $bestForToken = 0;

            foreach ($sTokens as $idx => $st) {
                if ($qt === $st) {
                    $bestForToken = max($bestForToken, 100);
                    continue;
                }
                if (str_starts_with($st, $qt) || str_starts_with($qt, $st)) {
                    $bestForToken = max($bestForToken, 92);
                }
                // Shona phonetic exact match (e.g. Farai == Farayi -> "farai")
                if ($qPhon !== '' && $qPhon === $sPhoneticTokens[$idx]) {
                    $bestForToken = max($bestForToken, 95);
                }
                // Shona phonetic prefix/substring match
                if ($qPhon !== '' && strlen($qPhon) >= 3 && (str_starts_with($sPhoneticTokens[$idx], $qPhon) || str_starts_with($qPhon, $sPhoneticTokens[$idx]))) {
                    $bestForToken = max($bestForToken, 86);
                }
                // Metaphone match
                if ($qMeta !== '' && strlen($qMeta) >= 3 && $qMeta === $sMetaphones[$idx]) {
                    $bestForToken = max($bestForToken, 84);
                }
                // Levenshtein distance on phonetic keys
                if ($qPhon !== '' && $sPhoneticTokens[$idx] !== '') {
                    $maxLen = max(strlen($qPhon), strlen($sPhoneticTokens[$idx]));
                    if ($maxLen > 0) {
                        $dist = levenshtein($qPhon, $sPhoneticTokens[$idx]);
                        $sim = (int) round((1 - ($dist / $maxLen)) * 100);
                        if ($sim >= 65) {
                            $bestForToken = max($bestForToken, (int) round($sim * 0.92));
                        }
                    }
                }
            }

            $tokenScores[] = $bestForToken;
        }

        $avgScore = (int) round(array_sum($tokenScores) / count($tokenScores));

        // Bonus if every query word matched well
        if (count($tokenScores) > 1 && min($tokenScores) >= 75) {
            $avgScore = min(98, $avgScore + 4);
        }

        return $avgScore;
    }

    /**
     * Rank a collection of student objects against a query and return top matches.
     */
    public function rankStudents(string $query, Collection $students, int $limit = 15, int $minScore = 62): array
    {
        $scored = [];
        foreach ($students as $student) {
            $score = $this->scoreStudent($query, $student);
            if ($score >= $minScore) {
                $scored[] = [
                    'student' => $student,
                    'score' => $score,
                ];
            }
        }

        usort($scored, fn ($a, $b) => $b['score'] <=> $a['score']);

        return array_slice($scored, 0, $limit);
    }
}
