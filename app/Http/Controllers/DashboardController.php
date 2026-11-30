<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $labels = $request->user()->shippingLabels()
            ->whereIn('status', ['purchased', 'ready'])
            ->latest()
            ->get()
            ->map(fn ($label) => [
                'id' => $label->id,
                'recipient' => $label->to_address['name'],
                'service' => $label->service,
                'amount' => $label->rate_amount,
                'currency' => $label->currency,
                'trackingCode' => $label->tracking_code,
                'status' => $label->status,
                'createdAt' => $label->created_at->toIso8601String(),
                'pdfUrl' => route('shipping-labels.pdf', $label),
            ]);

        return Inertia::render('dashboard', ['labels' => $labels]);
    }
}
