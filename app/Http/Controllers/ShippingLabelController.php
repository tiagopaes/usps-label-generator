<?php

namespace App\Http\Controllers;

use App\Actions\Shipping\CreateShippingLabel;
use App\Actions\Shipping\EnsureLabelPdf;
use App\Http\Requests\StoreShippingLabelRequest;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use UnexpectedValueException;

class ShippingLabelController extends Controller
{
    public function store(StoreShippingLabelRequest $request, CreateShippingLabel $create): RedirectResponse
    {
        try {
            $create->handle($request->user(), $request->validated());
        } catch (ConnectionException|RequestException) {
            return back()->withErrors([
                'shipping_label' => 'EasyPost could not complete the request. Please try again later. If the purchase may have started, contact support before resubmitting.',
            ]);
        }

        return to_route('dashboard')->with('success', 'USPS test label purchased.');
    }

    public function pdf(Request $request, int $shippingLabel, EnsureLabelPdf $ensure): BinaryFileResponse|RedirectResponse
    {
        $label = $request->user()->shippingLabels()->findOrFail($shippingLabel);

        try {
            $path = $ensure->handle($label);
        } catch (ConnectionException|RequestException|UnexpectedValueException) {
            return to_route('dashboard')->withErrors([
                'shipping_label' => 'The PDF is temporarily unavailable. Please try again later.',
            ]);
        }

        return response()->file(Storage::disk('local')->path($path), [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="usps-label-'.$label->id.'.pdf"',
        ]);
    }
}
