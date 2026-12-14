<?php

namespace App\Services\OTA\Flights\Presentation\API\V2\Controllers;

use App\Services\OTA\Flights\Application\DTOs\SearchFlightRequest;
use App\Services\OTA\Flights\Application\UseCases\SearchFlightsUseCase;
use App\Services\OTA\Flights\Infrastructure\Adapters\LegacySearchAdapter;
use App\Services\OTA\Flights\Presentation\API\V2\Requests\SearchRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Log;
use Throwable;

class FlightController
{
    public function __construct(
        private readonly SearchFlightsUseCase $searchUseCase,
    ) {}

    public function search(SearchRequest $request): JsonResponse
    {
        $details = $request->boolean('details', false);
        $branch  = $request->input('branch', false);

        $searchRequest = new SearchFlightRequest(
            originIata: $request->input('OriginIataCode'),
            destinationIata: $request->input('DestinationIataCode'),
            departureDate: $request->input('DepartureDate'),
            adultCount: (int) $request->input('AdultCount', 1),
            childCount: (int) $request->input('ChildCount', 0),
            infantCount: (int) $request->input('InfantCount', 0),
            branch: $branch,
            withDetails: $details,
            fetchSupplierWebserviceFlights: $request->boolean('FetchSupplierWebserviceFlights', true),
        );

        try {
            $result = $this->searchUseCase->execute($searchRequest);
            // برای V2 endpoint مستقیم Data رو برمی‌گردونیم
            return response()->json($result->Data);
        } catch (Throwable $e) {
            Log::error('FlightController::search', [
                'message' => $e->getMessage(),
                'trace'   => $e->getTraceAsString(),
            ]);
            return response()->json([
                'Status'  => false,
                'Code'    => 500,
                'Message' => $e->getMessage(),
            ], 500);
        }
    }
}
