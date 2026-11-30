<?php

namespace App\Services;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

class EasyPostClient
{
    private const BASE_URL = 'https://api.easypost.com/v2/shipments';

    public const MAX_PDF_BYTES = 10 * 1024 * 1024;

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function createShipment(array $data): array
    {
        $data['options']['label_format'] = 'PDF';

        return $this->request()->post(self::BASE_URL, ['shipment' => $data])->throw()->json();
    }

    /** @return array<string, mixed> */
    public function buyShipment(string $shipmentId, string $rateId): array
    {
        return $this->request()->post(self::BASE_URL."/{$shipmentId}/buy", [
            'rate' => ['id' => $rateId],
        ])->throw()->json();
    }

    /** @return array<string, mixed> */
    public function getShipment(string $shipmentId): array
    {
        return $this->request()->get(self::BASE_URL."/{$shipmentId}")->throw()->json();
    }

    public function downloadPdf(string $url): string
    {
        $response = Http::connectTimeout(5)->timeout(20)
            ->withOptions(['stream' => true])
            ->get($url)
            ->throw();
        $stream = $response->toPsrResponse()->getBody();
        $bytes = '';

        while (! $stream->eof()) {
            $chunk = $stream->read(8192);

            if ($chunk === '') {
                throw new \UnexpectedValueException('The PDF response ended unexpectedly.');
            }

            $bytes .= $chunk;

            if (strlen($bytes) > self::MAX_PDF_BYTES) {
                throw new \UnexpectedValueException('The PDF is too large.');
            }
        }

        return $bytes;
    }

    private function request(): PendingRequest
    {
        return Http::withBasicAuth((string) config('services.easypost.key'), '')
            ->acceptJson()
            ->connectTimeout(5)
            ->timeout(20);
    }
}
