<?php

namespace App\Support;

use App\Models\Company;

/**
 * The company the current back-office request works in: /api/office/c/{company}/...
 * Set by App\Http\Middleware\OfficeTenant for one request and cleared after it, so the
 * staff screens and the public menu never see it. Everything that limits back-office data
 * (TenantScope, BranchScope, MenuAccess, FeatureGate, BelongsToCompany) reads it here.
 */
final class Tenant
{
    private const KEY = 'office.tenant';

    public static function set(?Company $company): void
    {
        if ($company) {
            app()->instance(self::KEY, $company);
        } else {
            app()->forgetInstance(self::KEY);
        }
    }

    public static function current(): ?Company
    {
        return app()->bound(self::KEY) ? app(self::KEY) : null;
    }

    public static function id(): ?int
    {
        return self::current()?->getKey();
    }

    public static function currency(): string
    {
        return self::current()?->currency ?? 'USD';
    }
}
