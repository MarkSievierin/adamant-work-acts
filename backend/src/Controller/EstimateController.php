<?php

declare(strict_types=1);

namespace App\Controller;

use App\Application\Act\ChangeLinePrice;
use App\Http\Id;
use App\Http\Request\ChangePriceRequest;
use App\Number\Decimal;
use App\Repository\EstimateRepository;
use App\View\EstimateView;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;

final readonly class EstimateController
{
    #[Route('/estimate', methods: ['GET'])]
    public function show(EstimateRepository $estimates, EstimateView $view): JsonResponse
    {
        return new JsonResponse($view->show($estimates->onlyId()));
    }

    #[Route('/estimate-lines/{id}', requirements: ['id' => Id::PATTERN], methods: ['PATCH'])]
    public function changePrice(int $id, #[MapRequestPayload('json')] ChangePriceRequest $request, ChangeLinePrice $changeLinePrice): Response
    {
        $changeLinePrice($id, Decimal::parse($request->price, Decimal::MONEY_SCALE));

        return new Response(status: Response::HTTP_NO_CONTENT);
    }
}
