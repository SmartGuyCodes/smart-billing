<?php

namespace SmartGuyCodes\Billing\Http\Controllers\Api;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use SmartGuyCodes\Billing\Models\BillingTransaction;
use SmartGuyCodes\Billing\Services\PaymentService;

class PaymentController extends Controller
{
    public function __construct(protected PaymentService $paymentService) {}

    /**
     * POST /api/billing/pay
     *
     * Body:
     * {
     *   "amount": 999,                // required unless paying an invoice or subscription
     *   "account_number": "0712345678",
     *   "account_type": "mobile",
     *   "description": "Starter Plan - April 2025",
     *   "driver": "mpesa",            // optional; must be a driver that is set up
     *   "invoice_id": 7,              // optional; the amount becomes the invoice total
     *   "subscription_id": 3          // optional; the amount becomes the plan price
     * }
     *
     * Payments through the API are always recorded as income.
     */
    public function initiate(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'amount'           => 'required_without_all:subscription_id,invoice_id|numeric|min:1',
            'account_number'   => 'required|string',
            'account_type'     => 'required|in:mobile,bank,card',
            'description'      => 'nullable|string|max:255',
            'driver'           => ['nullable', 'string', function (string $attribute, mixed $value, \Closure $fail) {
                try {
                    app('billing')->driver($value);
                } catch (\Throwable) {
                    $fail('This payment method is not available.');
                }
            }],
            'client_no'        => 'nullable|string',
            'subscription_id'  => 'nullable|integer',
            'invoice_id'       => 'nullable|integer',
        ]);

        // A customer paying through the API is always income; an expense
        // is not something the payer gets to record.
        $validated['transaction_type'] = 'income';

        $user = $request->user();

        // A successful payment marks its invoice paid and renews its
        // subscription, so both must belong to this user, and the amount
        // comes from them, never from the client.
        if (! empty($validated['invoice_id'])) {
            $invoice = $user->billingInvoices()->findOrFail($validated['invoice_id']);

            if (! in_array($invoice->status, ['unpaid', 'overdue'], true)) {
                return response()->json(['message' => 'This invoice cannot be paid.'], 422);
            }

            $validated['amount']          = $invoice->total;
            $validated['subscription_id'] = $invoice->subscription_id;
        } elseif (! empty($validated['subscription_id'])) {
            $subscription = $user->billingSubscriptions()->with('plan')->findOrFail($validated['subscription_id']);

            $validated['amount'] = $subscription->plan->price;
        }

        // For M-Pesa, phone = account_number when account_type is mobile
        if ($validated['account_type'] === 'mobile') {
            $validated['phone'] = $validated['account_number'];
        }

        $result = $this->paymentService->initiate($user, $validated);

        return response()->json($result->toArray(), $result->success ? 200 : 422);
    }

    /**
     * GET /api/billing/transactions/{ref}
     */
    public function status(Request $request, string $ref): JsonResponse
    {
        $transaction = $this->findOwnTransaction($request, $ref);

        return response()->json([
            'reference_no'      => $transaction->reference_no,
            'invoice_number'    => $transaction->invoice_number,
            'client_no'         => $transaction->client_no,
            'account_number'    => $transaction->account_number,
            'account_type'      => $transaction->account_type,
            'transaction_type'  => $transaction->transaction_type,
            'amount'            => $transaction->amount,
            'currency'          => $transaction->currency,
            'status'            => $transaction->status,
            'driver'            => $transaction->driver,
            'gateway_ref'       => $transaction->gateway_ref,
            'description'       => $transaction->description,
            'paid_at'           => $transaction->paid_at,
            'created_at'        => $transaction->created_at,
        ]);
    }

    /**
     * POST /api/billing/transactions/{ref}/verify
     * Manually poll the gateway for the transaction status.
     */
    public function verify(Request $request, string $ref): JsonResponse
    {
        $transaction = $this->findOwnTransaction($request, $ref);

        $result = $this->paymentService->verify($transaction);

        return response()->json($result->toArray());
    }

    /**
     * Look up a transaction through the user's own morph relation, which
     * matches billable_type as well as billable_id: a User #5 must not see
     * a Team #5's transactions.
     */
    protected function findOwnTransaction(Request $request, string $ref): BillingTransaction
    {
        return $request->user()
            ->billingTransactions()
            ->where('reference_no', $ref)
            ->firstOrFail();
    }
}