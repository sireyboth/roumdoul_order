<?php

namespace App\Support;

use App\Models\AuditLog;
use App\Models\PlanInvoice;
use App\Models\Subscription;
use App\Models\TermsAcceptance;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\Event;

/**
 * When a restaurant's plan payment is overdue (Company::isReadOnly), nothing can be saved or
 * deleted in its back office (/office), except paying: the "Your plan" page still works.
 * Only applies to back-office API requests (a Tenant is set): staff screens, customer orders
 * and /admin keep working, so the shop never stops serving guests. The answer is 423 with
 * code `read_only`, which the back office shows as an alert.
 */
final class ReadOnlyGuard
{
    /** Writes still allowed while read-only: plan changes, invoices, sign-in, the audit trail. */
    private const ALLOWED = [PlanInvoice::class, Subscription::class, TermsAcceptance::class, User::class, AuditLog::class];

    public static function register(): void
    {
        Event::listen(['eloquent.saving: *', 'eloquent.deleting: *'], function (string $event, array $payload) {
            $model = $payload[0] ?? null;

            if (! $model instanceof Model || in_array($model::class, self::ALLOWED, true)) {
                return;
            }

            $company = Tenant::current();

            if (! $company?->isReadOnly()) {
                return;
            }

            throw new HttpResponseException(response()->json([
                'message' => 'Read-only: your plan payment is overdue. Nothing can be changed until it is paid. Orders and staff screens still work. Pay on the "Your plan" page.',
                'code' => 'read_only',
            ], 423));
        });
    }
}
