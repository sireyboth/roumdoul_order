<?php

namespace App\Http\Controllers\Office;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\User;
use App\Support\MenuAccess;
use App\Support\MenuLanguages;
use App\Support\Money;
use App\Support\Tenant;
use App\Support\Uploads;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;

/**
 * Shared helpers for the back office API (/api/office/c/{company}/...). The tenant is set by
 * the `office` middleware; scoping helpers (BranchScope, MenuAccess, TenantScope) read it.
 * Every answer is `{data: ...}`; lists are `{rows, page, pages, total}`.
 */
abstract class OfficeController extends Controller
{
    protected function company(): Company
    {
        return Tenant::current() ?? abort(403);
    }

    protected function user(): User
    {
        /** @var User */
        return Auth::user();
    }

    protected function isOwner(): bool
    {
        return MenuAccess::isOwner();
    }

    protected function ownerOnly(): void
    {
        abort_unless($this->isOwner(), 403, 'Only the restaurant owner can do this.');
    }

    protected function ok(mixed $data = ['ok' => true], int $status = 200): JsonResponse
    {
        return response()->json(['data' => $data], $status);
    }

    /** @return array{rows: array<int, mixed>, page: int, pages: int, total: int} */
    protected function paged(LengthAwarePaginator $page, callable $row): array
    {
        return [
            'rows' => collect($page->items())->map($row)->values()->all(),
            'page' => $page->currentPage(),
            'pages' => max(1, $page->lastPage()),
            'total' => $page->total(),
        ];
    }

    protected function perPage(Request $request, int $default = 15): int
    {
        return max(5, min(100, (int) $request->query('per_page', $default)));
    }

    /** Every supported language, null when missing. */
    protected function names(mixed $value): array
    {
        return MenuLanguages::all(is_array($value) ? $value : []);
    }

    protected function money(int $minor, ?string $currency = null): string
    {
        return Money::format($minor, $currency ?? $this->company()->currency);
    }

    protected function iso(?\DateTimeInterface $at): ?string
    {
        return $at?->format(\DateTimeInterface::ATOM);
    }

    /**
     * A picture field: a new upload is stored on the uploads disk, `remove_<field>` clears it,
     * otherwise the old path stays. A replaced or removed picture is deleted once the save succeeded.
     */
    protected function picture(Request $request, string $field, ?string $current, string $directory): ?string
    {
        $file = $request->file($field);

        if ($file instanceof UploadedFile) {
            $path = Uploads::store($file, $directory, $field);
            Uploads::deleteLater($current);

            return $path;
        }

        if ($request->boolean('remove_'.$field)) {
            Uploads::deleteLater($current);

            return null;
        }

        return $current;
    }

    /** Validation for a picture upload (max size in KB). */
    protected function imageRule(int $maxKb): array
    {
        return ['nullable', 'image', 'max:'.$maxKb];
    }

    /** `{"km": "...", "en": "..."}`: the restaurant's first language is required. */
    protected function nameRules(string $field = 'name', int $max = 120, bool $required = true): array
    {
        $languages = MenuLanguages::of($this->company());
        $rules = [$field => [$required ? 'required' : 'nullable', 'array']];

        foreach (array_keys(MenuLanguages::SUPPORTED) as $code) {
            $rules["{$field}.{$code}"] = ['nullable', 'string', 'max:'.$max];
        }
        if ($required) {
            $rules["{$field}.{$languages[0]}"] = ['required', 'string', 'max:'.$max];
        }

        return $rules;
    }

    /** Readable messages for the per-language name fields. */
    protected function nameMessages(string $field = 'name', string $label = 'Name'): array
    {
        $main = MenuLanguages::LABELS[MenuLanguages::of($this->company())[0]];

        return ["{$field}.*.required" => "{$label} ({$main}) is required.", "{$field}.required" => "{$label} ({$main}) is required."];
    }
}
