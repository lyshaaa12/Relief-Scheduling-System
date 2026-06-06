<?php

function fuzzyTriangularMembership(float $value, float $a, float $b, float $c): float
{
    if ($value <= $a || $value >= $c) {
        return $value === $b ? 1.0 : 0.0;
    }
    if ($value === $b) {
        return 1.0;
    }

    return $value < $b
        ? ($value - $a) / ($b - $a)
        : ($c - $value) / ($c - $b);
}

function fuzzyTrapezoidalMembership(float $value, float $a, float $b, float $c, float $d): float
{
    if ($value < $a || $value > $d) {
        return 0.0;
    }
    if ($value >= $b && $value <= $c) {
        return 1.0;
    }
    if ($value < $b) {
        return $a === $b ? 1.0 : ($value - $a) / ($b - $a);
    }

    return $c === $d ? 1.0 : ($d - $value) / ($d - $c);
}

function fuzzyOutputMembership(string $label, float $value): float
{
    return match ($label) {
        'very_low' => fuzzyTrapezoidalMembership($value, 0, 0, 10, 25),
        'low' => fuzzyTriangularMembership($value, 15, 30, 45),
        'medium' => fuzzyTriangularMembership($value, 35, 50, 65),
        'high' => fuzzyTriangularMembership($value, 55, 70, 85),
        'very_high' => fuzzyTrapezoidalMembership($value, 75, 90, 100, 100),
        default => 0.0,
    };
}

function fuzzifyReliefInputs(
    float $availability,
    float $subjectMatch,
    float $locationDistance,
    float $workloadCount
): array {
    return [
        'availability' => [
            'unavailable' => fuzzyTrapezoidalMembership($availability, 0, 0, 20, 50),
            'available' => fuzzyTrapezoidalMembership($availability, 50, 80, 100, 100),
        ],
        'subject' => [
            'no_match' => fuzzyTrapezoidalMembership($subjectMatch, 0, 0, 20, 40),
            'related' => fuzzyTriangularMembership($subjectMatch, 25, 50, 75),
            'exact' => fuzzyTrapezoidalMembership($subjectMatch, 60, 80, 100, 100),
        ],
        'location' => [
            'near' => fuzzyTrapezoidalMembership($locationDistance, 0, 0, 1.5, 3.5),
            'moderate' => fuzzyTriangularMembership($locationDistance, 2, 5.5, 9),
            'far' => fuzzyTrapezoidalMembership($locationDistance, 7.5, 9, 10, 10),
        ],
        'workload' => [
            'low' => fuzzyTrapezoidalMembership($workloadCount, 0, 0, 1, 3),
            'medium' => fuzzyTriangularMembership($workloadCount, 2, 4.5, 7),
            'high' => fuzzyTrapezoidalMembership($workloadCount, 6, 8, 10, 10),
        ],
    ];
}

function reliefFuzzyRuleTable(): array
{
    return [
        'exact' => [
            'near' => ['low' => 'very_high', 'medium' => 'high', 'high' => 'medium'],
            'moderate' => ['low' => 'high', 'medium' => 'high', 'high' => 'medium'],
            'far' => ['low' => 'medium', 'medium' => 'medium', 'high' => 'low'],
        ],
        'related' => [
            'near' => ['low' => 'high', 'medium' => 'high', 'high' => 'medium'],
            'moderate' => ['low' => 'high', 'medium' => 'medium', 'high' => 'low'],
            'far' => ['low' => 'medium', 'medium' => 'medium', 'high' => 'low'],
        ],
        'no_match' => [
            'near' => ['low' => 'medium', 'medium' => 'medium', 'high' => 'low'],
            'moderate' => ['low' => 'medium', 'medium' => 'low', 'high' => 'very_low'],
            'far' => ['low' => 'low', 'medium' => 'low', 'high' => 'very_low'],
        ],
    ];
}

function calculateFuzzySuitability(
    float $availability,
    float $subjectMatch,
    float $locationDistance,
    float $workloadCount
): array {
    $availability = max(0, min(100, $availability));
    $subjectMatch = max(0, min(100, $subjectMatch));
    $locationDistance = max(0, min(10, $locationDistance));
    $workloadCount = max(0, min(10, $workloadCount));
    $memberships = fuzzifyReliefInputs($availability, $subjectMatch, $locationDistance, $workloadCount);

    $rules = [[
        'strength' => $memberships['availability']['unavailable'],
        'output' => 'very_low',
        'description' => 'Availability is Unavailable',
    ]];

    foreach (reliefFuzzyRuleTable() as $subjectLabel => $locationRules) {
        foreach ($locationRules as $locationLabel => $workloadRules) {
            foreach ($workloadRules as $workloadLabel => $outputLabel) {
                $strength = min(
                    $memberships['availability']['available'],
                    $memberships['subject'][$subjectLabel],
                    $memberships['location'][$locationLabel],
                    $memberships['workload'][$workloadLabel]
                );
                $rules[] = [
                    'strength' => $strength,
                    'output' => $outputLabel,
                    'description' => "Available AND {$subjectLabel} AND {$locationLabel} AND {$workloadLabel}",
                ];
            }
        }
    }

    $numerator = 0.0;
    $denominator = 0.0;
    for ($outputValue = 0.0; $outputValue <= 100.0; $outputValue += 0.5) {
        $aggregatedMembership = 0.0;
        foreach ($rules as $rule) {
            if ($rule['strength'] <= 0.0) {
                continue;
            }
            $impliedMembership = min(
                $rule['strength'],
                fuzzyOutputMembership($rule['output'], $outputValue)
            );
            $aggregatedMembership = max($aggregatedMembership, $impliedMembership);
        }
        $numerator += $outputValue * $aggregatedMembership;
        $denominator += $aggregatedMembership;
    }

    $score = $denominator > 0.0 ? $numerator / $denominator : 0.0;
    $outputLabels = ['very_low', 'low', 'medium', 'high', 'very_high'];
    $dominantLabel = 'very_low';
    $dominantMembership = -1.0;
    foreach ($outputLabels as $label) {
        $membership = fuzzyOutputMembership($label, $score);
        if ($membership > $dominantMembership) {
            $dominantMembership = $membership;
            $dominantLabel = $label;
        }
    }

    return [
        'score' => round($score, 2),
        'memberships' => $memberships,
        'rules' => array_values(array_filter($rules, fn(array $rule): bool => $rule['strength'] > 0.0)),
        'dominant_result' => ucwords(str_replace('_', ' ', $dominantLabel)),
    ];
}

function normalizeReliefText(string $value): string
{
    $value = trim(preg_replace('/\s+/', ' ', $value));
    return function_exists('mb_strtolower') ? mb_strtolower($value, 'UTF-8') : strtolower($value);
}

function parseReliefLocation(string $location): array
{
    $normalized = normalizeReliefText($location);
    $parsed = [
        'raw' => $location,
        'room' => '',
        'building' => 'UNKNOWN',
        'wing' => '',
        'floor' => null,
    ];

    if ($normalized === '') {
        return $parsed;
    }

    $parts = array_map('trim', explode(',', $location));
    if (count($parts) > 1 && stripos($parts[0], 'blok ') === false) {
        $parsed['room'] = $parts[0];
    }

    if (preg_match('/blok\s+akademik\s+b\s*([123])?/i', $location, $match)) {
        $parsed['building'] = 'B';
        $parsed['wing'] = !empty($match[1]) ? 'B' . $match[1] : 'B';
    } elseif (preg_match('/blok\s+akademik\s+c/i', $location)) {
        $parsed['building'] = 'C';
        $parsed['wing'] = 'C';
    } elseif (preg_match('/blok\s+akademik\s+d/i', $location)) {
        $parsed['building'] = 'D';
        $parsed['wing'] = 'D';
    } elseif (str_contains($normalized, 'pentadbiran')) {
        $parsed['building'] = 'PENTADBIRAN';
    } elseif (str_contains($normalized, 'blok baru') || $normalized === 'baru') {
        $parsed['building'] = 'BARU';
    } elseif (str_contains($normalized, 'dewan')) {
        $parsed['building'] = 'DEWAN';
    }

    if (preg_match('/aras\s*(\d+)/i', $location, $floorMatch)) {
        $parsed['floor'] = (int)$floorMatch[1];
    }

    return $parsed;
}

function departmentDefaultReliefLocation(string $department): array
{
    return match (normalizeReliefText($department)) {
        'jabatan bahasa',
        'jabatan sains & matematik' => parseReliefLocation('Blok Pentadbiran, Aras 2'),
        'jabatan teknik & vokasional' => parseReliefLocation('Blok Akademik B2, Aras 1'),
        'jabatan sains kemasyarakatan' => parseReliefLocation('Blok Akademik B2, Aras 2'),
        default => parseReliefLocation(''),
    };
}

function calculateReliefLocationDistance(array $from, array $to): float
{
    if ($from['building'] === 'UNKNOWN' || $to['building'] === 'UNKNOWN') {
        return 5.0;
    }

    if ($from['building'] === 'B' && $to['building'] === 'B') {
        $baseDistance = $from['wing'] === $to['wing'] ? 0.0 : 4.0;
    } elseif ($from['building'] === $to['building']) {
        $baseDistance = 0.0;
    } else {
        $matrix = [
            'PENTADBIRAN' => ['B' => 5.0, 'C' => 7.0, 'D' => 8.0, 'BARU' => 4.0, 'DEWAN' => 4.0],
            'B' => ['PENTADBIRAN' => 5.0, 'C' => 6.0, 'D' => 7.0, 'BARU' => 6.0, 'DEWAN' => 6.0],
            'C' => ['PENTADBIRAN' => 7.0, 'B' => 6.0, 'D' => 4.0, 'BARU' => 9.0, 'DEWAN' => 9.0],
            'D' => ['PENTADBIRAN' => 8.0, 'B' => 7.0, 'C' => 4.0, 'BARU' => 10.0, 'DEWAN' => 10.0],
            'BARU' => ['PENTADBIRAN' => 4.0, 'B' => 6.0, 'C' => 9.0, 'D' => 10.0, 'DEWAN' => 2.0],
            'DEWAN' => ['PENTADBIRAN' => 4.0, 'B' => 6.0, 'C' => 9.0, 'D' => 10.0, 'BARU' => 2.0],
        ];
        $baseDistance = $matrix[$from['building']][$to['building']] ?? 5.0;
    }

    if ($from['floor'] === null || $to['floor'] === null) {
        $floorAdjustment = 0.5;
    } else {
        $floorDifference = abs($from['floor'] - $to['floor']);
        $floorAdjustment = $floorDifference === 0 ? 0.0 : ($floorDifference === 1 ? 0.5 : 1.0);
    }

    return min(10.0, $baseDistance + $floorAdjustment);
}

function reliefLocationCategory(float $distance): string
{
    if ($distance <= 3.0) {
        return 'Near';
    }
    if ($distance < 8.0) {
        return 'Moderate';
    }
    return 'Far';
}

function reliefSubjectMatch(string $subject, string $specializations): array
{
    $normalizedSubject = normalizeReliefText($subject);
    $specialtyList = array_values(array_filter(array_map(
        fn(string $specialty): string => normalizeReliefText($specialty),
        explode(',', $specializations)
    )));

    if (in_array($normalizedSubject, $specialtyList, true)) {
        return ['value' => 100.0, 'category' => 'Match'];
    }

    $groups = [
        ['sains', 'kimia', 'fizik', 'biologi'],
        ['matematik', 'matematik tambahan'],
        ['pendidikan islam', 'pendidikan quran dan sunnah', 'pendidikan syariah islamiah'],
    ];
    foreach ($groups as $group) {
        if (!in_array($normalizedSubject, $group, true)) {
            continue;
        }
        foreach ($specialtyList as $specialty) {
            if (in_array($specialty, $group, true)) {
                return ['value' => 50.0, 'category' => 'Related'];
            }
        }
    }

    return ['value' => 0.0, 'category' => 'No Match'];
}
