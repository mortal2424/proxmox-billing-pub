<?php

/**
 * These preferences select presentation only. Route permissions always come
 * from the existing account and administrator checks.
 */
function panelInterfaceCookieName(string $role, int $accountId): ?string
{
    if ($accountId < 1 || !in_array($role, ['customer', 'admin'], true)) {
        return null;
    }

    return "homevlad_interface_{$role}_{$accountId}";
}

function panelInterfaceRole(): ?string
{
    if ((int) ($_SESSION['user']['id'] ?? 0) < 1) {
        return null;
    }
    $path = $_SERVER['SCRIPT_NAME'] ?? '';
    if (str_starts_with($path, '/admin/')) {
        return empty($_SESSION['user']['is_admin']) ? null : 'admin';
    }
    if (str_starts_with($path, '/templates/') || str_starts_with($path, '/docs/')) {
        return 'customer';
    }
    return null;
}

function panelInterfacePreference(string $role): string
{
    $cookie = panelInterfaceCookieName($role, (int) ($_SESSION['user']['id'] ?? 0));

    return $cookie !== null && ($_COOKIE[$cookie] ?? null) === 'new' ? 'new' : 'classic';
}

const PANEL_INTERFACE_PALETTES = [
    'mint' => 'Cloud Mint',
    'midnight' => 'Midnight',
    'cloud' => 'Cloud Blue',
];

function panelInterfacePalette(string $role): string
{
    $name = panelInterfaceCookieName($role, (int) ($_SESSION['user']['id'] ?? 0));
    $palette = $_COOKIE[$name . '_palette'] ?? '';

    return is_string($palette) && isset(PANEL_INTERFACE_PALETTES[$palette]) ? $palette : 'mint';
}
