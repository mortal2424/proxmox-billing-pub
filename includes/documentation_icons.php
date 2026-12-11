<?php
/** Trusted, local SVGs keep documentation cards readable without an icon font. */
function documentationCategoryIcon(string $slug): string
{
    $paths = match ($slug) {
        'virtual-machines', 'user-guide-servers' => '<rect x="4" y="3" width="16" height="7" rx="2"/><rect x="4" y="14" width="16" height="7" rx="2"/><path d="M8 6.5h.01M8 17.5h.01M12 6.5h4M12 17.5h4"/>',
        'user-guide-billing' => '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3 9h18M7 15h4"/>',
        'security', 'user-guide-help' => '<path d="M12 3 4 6v6c0 5 8 9 8 9s8-4 8-9V6z"/><path d="m8 12 3 3 5-6"/>',
        'networking' => '<rect x="8" y="3" width="8" height="5" rx="1"/><path d="M12 8v5M4 16v-3h16v3"/><rect x="1" y="16" width="6" height="5" rx="1"/><rect x="9" y="16" width="6" height="5" rx="1"/><rect x="17" y="16" width="6" height="5" rx="1"/>',
        'changelog' => '<path d="M3 10a9 9 0 1 1 2 8M3 4v6h6M12 7v5l3 2"/>',
        'api' => '<path d="m8 6-6 6 6 6M16 6l6 6-6 6M14 3l-4 18"/>',
        'storage' => '<rect x="3" y="4" width="18" height="16" rx="3"/><path d="M3 14h18M7 17h.01M11 17h.01"/>',
        'faq' => '<circle cx="12" cy="12" r="9"/><path d="M9 9a3 3 0 0 1 6 0c0 2-3 2-3 5M12 17h.01"/>',
        'getting-started', 'user-guide-start' => '<path d="M4 4h5a4 4 0 0 1 3 2 4 4 0 0 1 3-2h5v15h-5a4 4 0 0 0-3 2 4 4 0 0 0-3-2H4zM12 6v15"/>',
        default => '<path d="M6 3h8l4 4v14H6zM14 3v5h4M9 12h6M9 16h6"/>',
    };
    return '<svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'.$paths.'</svg>';
}
