<?php

namespace App\Http\Controllers;

use App\Models\Invoice;
use App\Services\Invoice\InvoiceService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/**
 * Bridge for invoice links from e-mail.
 * Works for experts and admins (expert-only routes return 403 for admins).
 */
class InvoicePortalController extends Controller
{
    public function __construct(private InvoiceService $invoices)
    {
    }

    public function show(Invoice $invoice): View|RedirectResponse
    {
        $user = Auth::user();
        if ($user === null || ! $user->is_active) {
            abort(403);
        }

        $invoice->loadMissing(['expert', 'product', 'promotion.canton', 'linkedPromotion.canton']);

        if ($user->isAdmin()) {
            return redirect()->route('admin.invoices.show', $invoice);
        }

        if ($user->isExpert()) {
            $expert = $user->resolvePortalExpert();
            if ($expert !== null && (int) $invoice->expert_id === (int) $expert->id) {
                return view('expert.invoices.show', [
                    'expert' => $expert,
                    'invoice' => $invoice,
                    'studio' => $this->invoices->toStudioArray($invoice),
                    'sender' => $this->invoices->senderSettings(),
                ]);
            }

            // Billing e-mail may match login even if user_id was not linked yet.
            $billing = mb_strtolower(trim((string) ($invoice->billing_email ?: $invoice->expert?->email)));
            $login = mb_strtolower(trim((string) $user->email));
            if ($billing !== '' && $billing === $login && $invoice->expert) {
                if ($expert === null) {
                    $invoice->expert->forceFill(['user_id' => $user->id])->save();
                    $expert = $invoice->expert->fresh();
                }
                if ($expert && (int) $invoice->expert_id === (int) $expert->id) {
                    return view('expert.invoices.show', [
                        'expert' => $expert,
                        'invoice' => $invoice,
                        'studio' => $this->invoices->toStudioArray($invoice),
                        'sender' => $this->invoices->senderSettings(),
                    ]);
                }
            }
        }

        abort(403, 'Kein Zugriff auf diese Rechnung. Bitte mit dem Experten-Konto anmelden, an das die Rechnung gesendet wurde.');
    }
}
