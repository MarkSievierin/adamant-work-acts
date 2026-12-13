<?php

declare(strict_types=1);

namespace App\Controller;

use App\Application\Act\ChangeActStatus;
use App\Application\Act\ComposeAct;
use App\Http\Id;
use App\Http\Request\ActLineRequest;
use App\Http\Request\ChangeActStatusRequest;
use App\Http\Request\ComposeActRequest;
use App\Number\Decimal;
use App\Repository\EstimateRepository;
use App\View\ActsView;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;

final readonly class ActController
{
    #[Route('/acts', methods: ['GET'])]
    public function list(EstimateRepository $estimates, ActsView $view): JsonResponse
    {
        return new JsonResponse($view->list($estimates->onlyId()));
    }

    #[Route('/acts/{id}', requirements: ['id' => Id::PATTERN], methods: ['GET'])]
    public function show(int $id, ActsView $view): JsonResponse
    {
        return new JsonResponse($view->show($id));
    }

    #[Route('/acts', methods: ['POST'])]
    public function compose(#[MapRequestPayload('json')] ComposeActRequest $request, EstimateRepository $estimates, ComposeAct $composeAct): JsonResponse
    {
        $id = $composeAct(
            $estimates->onlyId(),
            new \DateTimeImmutable($request->dateFrom),
            new \DateTimeImmutable($request->dateTo),
            array_map(
                static fn (ActLineRequest $line) => ['estimateLineId' => $line->lineId, 'qty' => Decimal::parse($line->qty, Decimal::QTY_SCALE)],
                $request->lines,
            ),
        );

        return new JsonResponse(['id' => $id], Response::HTTP_CREATED);
    }

    #[Route('/acts/{id}', requirements: ['id' => Id::PATTERN], methods: ['PATCH'])]
    public function changeStatus(int $id, #[MapRequestPayload('json')] ChangeActStatusRequest $request, ChangeActStatus $changeActStatus): Response
    {
        $changeActStatus($id, $request->status);

        return new Response(status: Response::HTTP_NO_CONTENT);
    }
}
