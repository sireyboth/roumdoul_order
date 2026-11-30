<?php

use Illuminate\Support\Facades\Route;

// Restaurant owners and managers use the Next.js back office at {frontend_url}/office;
// the platform team uses /admin (Filament). Customers never come here: they use the
// Next.js site the table QR codes point to.
$office = fn (?string $path = null) => redirect()->away(config('tok.frontend_url').'/office'.($path ? '/'.$path : ''));

Route::get('/', fn () => $office());

// Old Filament back-office links (/app/{company}/...) still work: they open the same page in /office.
Route::get('/app/{path?}', function (?string $path = null) use ($office) {
    $map = ['dining-tables' => 'tables', 'your-plan' => 'plan'];
    $parts = $path ? explode('/', $path) : [];
    if (isset($parts[1])) {
        $parts[1] = $map[$parts[1]] ?? $parts[1];
    }

    return $office(implode('/', $parts) ?: null);
})->where('path', '.*');
