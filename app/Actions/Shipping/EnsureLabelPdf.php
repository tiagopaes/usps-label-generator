<?php

namespace App\Actions\Shipping;

use App\Models\ShippingLabel;
use App\Services\EasyPostClient;
use Illuminate\Support\Facades\Storage;
use UnexpectedValueException;

class EnsureLabelPdf
{
    public function __construct(private readonly EasyPostClient $easyPost) {}

    public function handle(ShippingLabel $label): string
    {
        $disk = Storage::disk('local');

        if ($label->label_path !== null && $disk->exists($label->label_path)) {
            return $label->label_path;
        }

        if (! in_array($label->status, ['purchased', 'ready'], true)) {
            throw new UnexpectedValueException('The shipment has not been purchased.');
        }

        $url = $label->label_url;

        if ($url === null) {
            $shipment = $this->easyPost->getShipment($label->easypost_shipment_id);
            $url = $shipment['postage_label']['label_url'] ?? null;
        }

        if (! is_string($url) || ! filter_var($url, FILTER_VALIDATE_URL) || parse_url($url, PHP_URL_SCHEME) !== 'https') {
            throw new UnexpectedValueException('EasyPost did not provide a secure PDF URL.');
        }

        $bytes = $this->easyPost->downloadPdf($url);

        if (! str_starts_with($bytes, '%PDF-') || strlen($bytes) > EasyPostClient::MAX_PDF_BYTES) {
            throw new UnexpectedValueException('EasyPost returned an invalid PDF.');
        }

        $path = 'shipping-labels/'.$label->id.'.pdf';

        if (! $disk->put($path, $bytes)) {
            throw new UnexpectedValueException('The PDF could not be saved.');
        }

        $label->update(['label_url' => $url, 'label_path' => $path, 'status' => 'ready']);

        return $path;
    }
}
