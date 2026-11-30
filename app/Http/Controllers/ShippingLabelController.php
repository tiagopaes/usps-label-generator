<?php

namespace App\Http\Controllers;

use App\Actions\Shipping\CreateShippingLabel;
use App\Http\Requests\StoreShippingLabelRequest;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\RedirectResponse;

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
}
