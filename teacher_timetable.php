<?php
session_start();
include 'db_connect.php';
require_once 'auth_utils.php';
require_once 'ui_components.php';

requireRole(['Teacher']);

$teacher_id = $_SESSION['user_id'];

$user_stmt = $conn->prepare("SELECT full_name FROM users WHERE id = ?");
$user_stmt->bind_param("i", $teacher_id);
$user_stmt->execute();
$teacher_name = $user_stmt->get_result()->fetch_assoc()['full_name'] ?? "Teacher";

$timetable_stmt = $conn->prepare("SELECT day, period, class_name, subject, classroom_location FROM timetable_entries WHERE user_id = ? ORDER BY period ASC");
$timetable_stmt->bind_param("i", $teacher_id);
$timetable_stmt->execute();
$result = $timetable_stmt->get_result();

$schedule = ['Monday' => [], 'Tuesday' => [], 'Wednesday' => [], 'Thursday' => [], 'Friday' => []];
$max_period = 10;

if ($result && $result->num_rows > 0) {
    while ($row = $result->fetch_assoc()) {
        $schedule[$row['day']][$row['period']] = [
            'class'    => $row['class_name'],
            'subject'  => $row['subject'],
            'location' => !empty($row['classroom_location']) ? $row['classroom_location'] : 'TBA',
        ];
        if ((int)$row['period'] > $max_period) $max_period = (int)$row['period'];
    }
}

$days = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday'];
$period_times = [
    1 => "07:30 - 08:00", 2 => "08:00 - 08:30",  3 => "08:30 - 09:00",
    4 => "09:00 - 09:30", 5 => "09:30 - 10:00",  6 => "10:00 - 10:30",
    7 => "10:30 - 11:00", 8 => "11:00 - 11:30",  9 => "11:30 - 12:00",
    10 => "12:00 - 12:30", 11 => "12:30 - 13:00", 12 => "13:00 - 13:30",
];

function getClassColor($className) {
    $hash = abs(crc32($className));
    $hue  = $hash % 360;
    return [
        'bg'     => "hsl({$hue}, 85%, 95%)",
        'border' => "hsl({$hue}, 70%, 45%)",
        'text'   => "hsl({$hue}, 75%, 25%)",
        'chip'   => "hsl({$hue}, 80%, 98%)",
    ];
}

$class_legend = [];
foreach ($schedule as $day_slots) {
    foreach ($day_slots as $entry) {
        $class_legend[$entry['class']] = getClassColor($entry['class']);
    }
}
ksort($class_legend);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <?= pageHead('My Timetable') ?>
    <style>
        .timetable-scroll {
            overflow-x: auto;
        }

        .timetable-grid {
            table-layout: fixed;
            width: 100%;
            min-width: 980px;
        }

        .timetable-grid col.period-col {
            width: 128px;
        }

        .timetable-grid col.day-col {
            width: 170px;
        }

        .timetable-grid th {
            height: 56px;
        }

        .timetable-grid td {
            height: 116px;
            max-height: 116px;
            overflow: hidden;
        }

        .timetable-period {
            height: 116px;
        }

        .timetable-card {
            height: 92px;
            max-height: 92px;
            overflow: hidden;
        }

        .timetable-text {
            max-width: 100%;
            overflow: hidden;
            text-overflow: ellipsis;
            overflow-wrap: anywhere;
        }

        .timetable-line-1 {
            white-space: nowrap;
        }

        .timetable-line-2 {
            display: -webkit-box;
            -webkit-line-clamp: 2;
            -webkit-box-orient: vertical;
        }

        @media print {
            @page {
                size: landscape;
                margin: 10mm;
            }

            .timetable-scroll {
                overflow: visible;
            }

            .timetable-grid {
                min-width: 0;
                width: 100%;
            }

            .timetable-grid td,
            .timetable-period {
                height: 96px;
                max-height: 96px;
            }

            .timetable-card {
                height: 76px;
                max-height: 76px;
                box-shadow: none !important;
            }
        }
    </style>
</head>
<body class="bg-gray-50 font-sans antialiased">

<?php include 'sidebar.php'; ?>

<div class="md:ml-64 p-4 md:p-8 min-h-screen">

    <header class="flex items-center justify-between mb-6">
        <div>
            <h1 class="text-2xl font-bold text-gray-900">My Timetable</h1>
            <p class="text-sm text-gray-500 mt-0.5">Welcome back, <span class="font-semibold text-gray-700"><?= htmlspecialchars($teacher_name) ?></span></p>
        </div>
        <button onclick="window.print()"
                class="inline-flex items-center gap-2 bg-white border border-gray-300 hover:bg-gray-50 text-gray-600 px-4 py-2 rounded-lg text-sm font-medium transition-colors shadow-sm">
            <i data-lucide="printer" class="w-4 h-4"></i>Print Schedule
        </button>
    </header>

    <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
        <div class="timetable-scroll">
            <table class="timetable-grid text-center border-collapse">
                <colgroup>
                    <col class="period-col">
                    <?php foreach ($days as $day): ?>
                    <col class="day-col">
                    <?php endforeach; ?>
                </colgroup>
                <thead class="bg-gray-50/80 border-b border-gray-200">
                    <tr>
                        <th class="py-4 px-3 w-28 text-xs font-semibold text-gray-500 uppercase tracking-wide border-r border-gray-200 text-center">Period</th>
                        <?php foreach ($days as $day): ?>
                        <th class="py-4 px-4 text-xs font-semibold text-gray-500 uppercase tracking-wide border-r border-gray-200 last:border-r-0">
                            <?= $day ?>
                        </th>
                        <?php endforeach; ?>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    <?php for ($p = 1; $p <= $max_period; $p++): ?>
                    <tr class="hover:bg-gray-50/50 transition-colors">
                        <td class="p-0 bg-gray-50/30 border-r border-gray-200">
                            <div class="timetable-period flex flex-col items-center justify-center px-2">
                                <span class="text-sm font-bold text-gray-700">P<?= $p ?></span>
                                <span class="text-[10px] font-medium text-gray-400 mt-0.5 whitespace-nowrap">
                                    <?= $period_times[$p] ?? '-' ?>
                                </span>
                            </div>
                        </td>
                        <?php foreach ($days as $day): ?>
                        <td class="p-2 border-r border-gray-100 last:border-r-0 align-middle group">
                            <?php if (isset($schedule[$day][$p])): ?>
                            <?php $colors = getClassColor($schedule[$day][$p]['class']); ?>
                            <div class="timetable-card border rounded-xl p-2.5 w-full flex flex-col justify-center items-center shadow-sm hover:shadow-md transition-all cursor-default hover:brightness-95"
                                 style="background-color:<?= $colors['bg'] ?>; border-color:<?= $colors['border'] ?>; border-left-width:4px;">
                                <span class="timetable-text timetable-line-1 text-sm font-extrabold block mb-1" style="color:<?= $colors['text'] ?>">
                                    <?= htmlspecialchars($schedule[$day][$p]['class']) ?>
                                </span>
                                <span class="timetable-text timetable-line-1 text-xs font-semibold border px-2.5 py-0.5 rounded-lg mb-1.5 shadow-sm max-w-full"
                                      style="color:<?= $colors['text'] ?>; background-color:<?= $colors['chip'] ?>; border-color:<?= $colors['border'] ?>33;">
                                    <?= htmlspecialchars($schedule[$day][$p]['subject']) ?>
                                </span>
                                <div class="flex items-start justify-center gap-1 text-[11px] font-medium opacity-80 max-w-full" style="color:<?= $colors['text'] ?>">
                                    <i data-lucide="map-pin" class="w-3 h-3 mt-0.5 flex-shrink-0"></i>
                                    <span class="timetable-text timetable-line-2 text-center"><?= htmlspecialchars($schedule[$day][$p]['location']) ?></span>
                                </div>
                            </div>
                            <?php else: ?>
                            <div class="timetable-card w-full flex items-center justify-center">
                                <span class="text-gray-300 group-hover:text-gray-400 transition-colors text-sm">-</span>
                            </div>
                            <?php endif; ?>
                        </td>
                        <?php endforeach; ?>
                    </tr>
                    <?php endfor; ?>
                </tbody>
            </table>
        </div>
    </div>

    <div class="mt-5 flex flex-wrap gap-3 px-1">
        <?php foreach ($class_legend as $class_name => $colors): ?>
        <div class="flex items-center gap-2 bg-white border border-gray-200 rounded-lg px-3 py-2 shadow-sm">
            <div class="w-4 h-4 rounded-md border" style="background-color:<?= $colors['bg'] ?>; border-color:<?= $colors['border'] ?>"></div>
            <span class="text-sm font-medium" style="color:<?= $colors['text'] ?>"><?= htmlspecialchars($class_name) ?></span>
        </div>
        <?php endforeach; ?>
        <div class="flex items-center gap-2">
            <div class="w-4 h-4 rounded-lg bg-white border border-gray-200 flex items-center justify-center">
                <span class="text-gray-300 text-xs">-</span>
            </div>
            <span class="text-sm text-gray-600">Free Period</span>
        </div>
    </div>

</div>

<script>lucide.createIcons();</script>
</body>
</html>
