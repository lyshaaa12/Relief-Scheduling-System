<?php
// Consistent status badge with Lucide icon
function statusBadge($status) {
    $map = [
        'Pending'             => ['bg-amber-50 text-amber-700 border-amber-200',   'clock'],
        'Approved'            => ['bg-emerald-50 text-emerald-700 border-emerald-200', 'check-circle'],
        'Rejected'            => ['bg-red-50 text-red-700 border-red-200',          'x-circle'],
        'Assigned'            => ['bg-indigo-50 text-indigo-700 border-indigo-200', 'calendar-check'],
        'Active'              => ['bg-emerald-50 text-emerald-700 border-emerald-200', 'check-circle-2'],
        'Pending Activation'  => ['bg-amber-50 text-amber-700 border-amber-200',   'clock'],
        'Morning'             => ['bg-amber-50 text-amber-700 border-amber-200',   'sun'],
        'Evening'             => ['bg-indigo-50 text-indigo-700 border-indigo-200', 'moon'],
    ];
    [$cls, $icon] = $map[$status] ?? ['bg-gray-100 text-gray-600 border-gray-200', 'circle'];
    return "<span class=\"inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-xs font-semibold border {$cls}\"><i data-lucide=\"{$icon}\" class=\"w-3 h-3\"></i>{$status}</span>";
}

// Format date: "21 May 2026"
function fmtDate($d, $fmt = 'd M Y') {
    if (empty($d) || $d === '0000-00-00') return '-';
    return date($fmt, strtotime($d));
}

// Consistent page head (call echo pageHead("Title") inside <head>)
function pageHead($title) {
    return '
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>' . htmlspecialchars($title) . ' - SMK Kota Masai 2</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <script src="https://cdn.tailwindcss.com"></script>
    <script>tailwind.config={theme:{extend:{fontFamily:{sans:[\'Inter\',\'sans-serif\']}}}}</script>
    <script src="https://unpkg.com/lucide@latest"></script>
    <script>
    (function() {
        function disableSystemAutocomplete(root) {
            root = root || document;

            root.querySelectorAll("form").forEach(function(form) {
                if (!form.querySelector(\'input[type="password"]\')) {
                    form.setAttribute("autocomplete", "off");
                }
            });

            root.querySelectorAll(\'input:not([type]), input[type="text"], input[type="email"], input[type="search"], input[type="tel"], input[type="url"], input[type="number"], textarea\').forEach(function(field) {
                if (field.dataset.allowAutocomplete === "true") {
                    return;
                }

                field.setAttribute("autocomplete", "nope");
                field.setAttribute("autocorrect", "off");
                field.setAttribute("autocapitalize", "off");
                field.setAttribute("spellcheck", "false");
            });
        }

        document.addEventListener("DOMContentLoaded", function() {
            disableSystemAutocomplete(document);

            new MutationObserver(function(mutations) {
                mutations.forEach(function(mutation) {
                    mutation.addedNodes.forEach(function(node) {
                        if (node.nodeType === 1) {
                            disableSystemAutocomplete(node);
                        }
                    });
                });
            }).observe(document.body, { childList: true, subtree: true });
        });
    })();
    </script>';
}

function paginationControls($current_page, $total_pages, $base_params = []) {
    $current_page = max(1, (int)$current_page);
    $total_pages = max(0, (int)$total_pages);
    $base_params = array_filter($base_params, fn($v) => $v !== '' && $v !== null);

    $link = function ($page) use ($base_params) {
        return '?' . http_build_query(array_merge($base_params, ['page' => $page]));
    };

    $disabled = 'pointer-events-none opacity-50 cursor-not-allowed bg-gray-50 text-gray-300';
    $normal = 'border border-gray-200 hover:bg-white text-gray-500';

    ob_start();
    ?>
    <div class="flex items-center gap-1">
        <a href="<?= $current_page > 1 ? htmlspecialchars($link($current_page - 1)) : '#' ?>"
           class="h-8 px-3 flex items-center justify-center rounded-lg text-xs font-semibold transition-colors <?= $current_page > 1 ? $normal : $disabled ?>"
           aria-disabled="<?= $current_page <= 1 ? 'true' : 'false' ?>">Previous</a>
        <?php for ($i = 1; $i <= $total_pages; $i++): ?>
            <a href="<?= htmlspecialchars($link($i)) ?>"
               class="w-8 h-8 flex items-center justify-center rounded-lg text-xs font-semibold transition-colors <?= $i === $current_page ? 'bg-indigo-600 text-white' : 'border border-gray-200 hover:bg-white text-gray-600' ?>">
                <?= $i ?>
            </a>
        <?php endfor; ?>
        <a href="<?= ($total_pages > 0 && $current_page < $total_pages) ? htmlspecialchars($link($current_page + 1)) : '#' ?>"
           class="h-8 px-3 flex items-center justify-center rounded-lg text-xs font-semibold transition-colors <?= ($total_pages > 0 && $current_page < $total_pages) ? $normal : $disabled ?>"
           aria-disabled="<?= ($total_pages === 0 || $current_page >= $total_pages) ? 'true' : 'false' ?>">Next</a>
    </div>
    <?php
    return ob_get_clean();
}
